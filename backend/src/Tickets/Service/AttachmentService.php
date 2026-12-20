<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use finfo;
use Leviair\Audit\AuditLogger;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketPolicy;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Repository\TicketRepository;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Adjuntos de los tickets.
 *
 * - Lista blanca de extensiones y comprobación del contenido real con finfo: el
 *   tipo MIME detectado debe corresponder a la extensión.
 * - Máximo 10 MiB por archivo y 20 archivos por ticket.
 * - Se descargan siempre como archivo (Content-Disposition: attachment), con el
 *   tipo MIME fijado por el servidor, solo si se puede ver el ticket.
 */
final readonly class AttachmentService
{
    public const int MAX_BYTES = 10 * 1024 * 1024;
    public const int MAX_PER_TICKET = 20;

    private const array OOXML_OR_ZIP = ['application/zip', 'application/x-zip-compressed'];

    /**
     * Extensión => tipos MIME aceptados al detectar el contenido. El primero es el
     * que se guarda y se envía al descargar.
     */
    private const array ALLOWED = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'txt' => ['text/plain'],
        'log' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::OOXML_OR_ZIP],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::OOXML_OR_ZIP],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::OOXML_OR_ZIP],
        'odt' => ['application/vnd.oasis.opendocument.text', ...self::OOXML_OR_ZIP],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', ...self::OOXML_OR_ZIP],
        'zip' => self::OOXML_OR_ZIP,
    ];

    public function __construct(
        private TicketService $tickets,
        private TicketRepository $repository,
        private AttachmentStorage $storage,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return array_keys(self::ALLOWED);
    }

    /**
     * @return array<string, mixed> la ficha actualizada del ticket
     */
    public function upload(TicketActor $actor, int $ticketId, mixed $file, ClientContext $client): array
    {
        $ticket = $this->tickets->visibleTicket($actor, $ticketId);
        if ($ticket->status === TicketStatus::Closed) {
            throw ApiException::conflict('ticket_closed', 'El ticket está cerrado y ya no admite cambios.');
        }
        if (!TicketPolicy::canParticipate($actor, $ticket)) {
            throw ApiException::forbidden();
        }

        if (!$file instanceof UploadedFileInterface || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw ApiException::validation(['file' => 'Selecciona un archivo.']);
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file->getSize() ?? 0) > self::MAX_BYTES) {
            throw ApiException::payloadTooLarge('El archivo supera el tamaño máximo de 10 MB.');
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw ApiException::validation(['file' => 'No se ha podido recibir el archivo. Inténtalo de nuevo.']);
        }
        if (($file->getSize() ?? 0) === 0) {
            throw ApiException::validation(['file' => 'El archivo está vacío.']);
        }

        $name = self::cleanName($file->getClientFilename());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $accepted = self::ALLOWED[$extension] ?? null;
        if ($accepted === null) {
            throw ApiException::validation(['file' => 'Tipo de archivo no permitido. Formatos admitidos: ' . implode(', ', self::allowedExtensions()) . '.']);
        }
        if (!in_array(self::detectMime($file), $accepted, true)) {
            throw ApiException::validation(['file' => 'El contenido del archivo no corresponde a su extensión.']);
        }

        $storedName = $this->storage->store($file);

        try {
            $this->transactions->run(function () use ($actor, $ticketId, $client, $name, $storedName, $accepted, $file): void {
                $ticket = $this->repository->lock($ticketId);
                if ($ticket === null || $ticket->status === TicketStatus::Closed) {
                    throw ApiException::conflict('ticket_closed', 'El ticket está cerrado y ya no admite cambios.');
                }
                if ($this->repository->countAttachments($ticketId) >= self::MAX_PER_TICKET) {
                    throw ApiException::conflict('attachment_limit', sprintf('Un ticket admite como máximo %d archivos adjuntos.', self::MAX_PER_TICKET));
                }

                $now = $this->clock->now()->format('Y-m-d H:i:s');
                $id = $this->repository->addAttachment([
                    'ticket_id' => $ticketId,
                    'uploaded_by' => $actor->id(),
                    'original_name' => $name,
                    'stored_name' => $storedName,
                    'mime' => $accepted[0],
                    'size' => (int) $file->getSize(),
                    'now' => $now,
                ]);
                $this->repository->addHistory($ticketId, $actor->id(), 'attachment', null, $name, $now);
                $this->repository->update($ticketId, ['updated_at' => $now]);
                $this->audit->record($actor->id(), 'ticket.attachment_added', 'ticket', $ticketId, $client, null, [
                    'attachmentId' => $id,
                    'name' => $name,
                    'size' => (int) $file->getSize(),
                ]);
            });
        } catch (Throwable $e) {
            $this->storage->delete($storedName);

            throw $e;
        }

        return $this->tickets->get($actor, $ticketId);
    }

    /**
     * @return array{path: string, name: string, mime: string, size: int}
     */
    public function download(TicketActor $actor, int $ticketId, int $attachmentId): array
    {
        $this->tickets->visibleTicket($actor, $ticketId);

        $attachment = $this->repository->findAttachment($ticketId, $attachmentId);
        if ($attachment === null || !$this->storage->exists($attachment['stored_name'])) {
            throw ApiException::notFound('Archivo no encontrado.');
        }

        return [
            'path' => $this->storage->path($attachment['stored_name']),
            'name' => $attachment['name'],
            'mime' => $attachment['mime'],
            'size' => $attachment['size'],
        ];
    }

    /**
     * Nombre original sin rutas, caracteres de control ni de formato Unicode, para
     * mostrarlo y descargarlo. Los de formato incluyen los de dirección (U+202E…),
     * con los que «factura‮fdp.zip» se vería como «facturapiz.pdf».
     */
    private static function cleanName(?string $name): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));
        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}"]/u', '', $name));

        if ($name === '' || $name === '.' || $name === '..') {
            return 'archivo';
        }

        if (mb_strlen($name) > 255) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr($name, 0, 250 - mb_strlen($extension)) . '.' . $extension;
        }

        return $name;
    }

    private static function detectMime(UploadedFileInterface $file): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $uri = $file->getStream()->getMetadata('uri');

        $mime = is_string($uri) && is_file($uri) ? $finfo->file($uri) : $finfo->buffer((string) $file->getStream());

        return is_string($mime) ? $mime : 'application/octet-stream';
    }
}
