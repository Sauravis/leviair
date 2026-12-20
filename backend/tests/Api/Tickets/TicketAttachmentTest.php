<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use Leviair\Tickets\Service\AttachmentService;
use PHPUnit\Framework\Attributes\Test;

final class TicketAttachmentTest extends TicketApiTestCase
{
    /** PNG válido de 1×1 píxel. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    #[Test]
    public function sube_y_descarga_un_adjunto(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $png = (string) base64_decode(self::PNG, true);

        $response = $this->upload("/api/v1/tickets/{$id}/attachments", 'Captura de pantalla ñ.png', $png);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $ticket = $this->data($response);
        self::assertIsArray($ticket['attachments']);
        self::assertCount(1, $ticket['attachments']);
        $attachment = $ticket['attachments'][0];
        self::assertIsArray($attachment);
        self::assertSame('Captura de pantalla ñ.png', $attachment['name']);
        self::assertSame('image/png', $attachment['mime']);
        self::assertSame(strlen($png), $attachment['size']);
        self::assertContains('change:attachment', self::activityKinds($ticket));
        self::assertCount(1, $this->auditEntries('ticket.attachment_added'));

        // En disco, con nombre aleatorio y sin extensión.
        $stored = glob($this->uploadsDirectory . '/*') ?: [];
        self::assertCount(1, $stored);
        self::assertMatchesRegularExpression('#/[a-f0-9]{64}$#', $stored[0]);

        // El técnico del grupo lo descarga como archivo, con el tipo fijado por el servidor.
        $this->as($this->technician);
        $download = $this->request('GET', "/api/v1/tickets/{$id}/attachments/{$attachment['id']}");
        self::assertSame(200, $download->getStatusCode());
        self::assertSame('image/png', $download->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $download->getHeaderLine('X-Content-Type-Options'));
        self::assertSame(
            "attachment; filename=\"Captura de pantalla _.png\"; filename*=UTF-8''Captura%20de%20pantalla%20%C3%B1.png",
            $download->getHeaderLine('Content-Disposition'),
        );
        self::assertSame($png, (string) $download->getBody());
    }

    #[Test]
    public function limpia_el_nombre_original_de_rutas_y_caracteres_invisibles(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        // Ruta relativa, controles ASCII y C1, comillas, U+202E (invierte la dirección del texto) y espacio de ancho cero.
        $name = "..\\..\\tmp/../in\u{202E}forme\x01\u{0085}\"final\u{200B}.txt";
        $ticket = $this->data($this->upload("/api/v1/tickets/{$id}/attachments", $name, "texto\n"));

        self::assertIsArray($ticket['attachments']);
        self::assertIsArray($ticket['attachments'][0]);
        self::assertSame('informefinal.txt', $ticket['attachments'][0]['name']);

        $download = $this->request('GET', "/api/v1/tickets/{$id}/attachments/{$ticket['attachments'][0]['id']}");
        self::assertSame("attachment; filename=\"informefinal.txt\"; filename*=UTF-8''informefinal.txt", $download->getHeaderLine('Content-Disposition'));
    }

    #[Test]
    public function solo_quien_ve_el_ticket_descarga_sus_adjuntos(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $attachmentId = $this->uploadText($id);

        foreach ([$this->otherUser, $this->otherTechnician] as $stranger) {
            $this->as($stranger);
            $this->assertError($this->request('GET', "/api/v1/tickets/{$id}/attachments/{$attachmentId}"), 404, 'not_found');
            $this->assertError($this->upload("/api/v1/tickets/{$id}/attachments", 'otro.txt', 'hola'), 404, 'not_found');
        }

        // Un adjunto no se puede pedir a través de otro ticket.
        $other = $this->ticketOpenedBy($this->otherUser);
        $this->assertError($this->request('GET', "/api/v1/tickets/{$other}/attachments/{$attachmentId}"), 404, 'not_found');
    }

    #[Test]
    public function rechaza_extensiones_no_permitidas(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'instalar.exe', "MZ\x90\x00"), 'file');
        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'dibujo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'file');
        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'sin-extension', 'hola'), 'file');
        self::assertSame([], glob($this->uploadsDirectory . '/*') ?: []);
    }

    #[Test]
    public function rechaza_contenido_que_no_corresponde_a_la_extension(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'foto.png', 'esto es texto'), 'file');
        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'nota.txt', '<html><body><script>alert(1)</script></body></html>'), 'file');
        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'informe.pdf', "MZ\x90\x00\x03\x00\x00\x00"), 'file');
    }

    #[Test]
    public function limita_el_tamano_y_rechaza_archivos_vacios(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $this->assertError($this->upload("/api/v1/tickets/{$id}/attachments", 'grande.txt', str_repeat('a', AttachmentService::MAX_BYTES + 1)), 413, 'payload_too_large');
        $this->assertFieldError($this->upload("/api/v1/tickets/{$id}/attachments", 'vacio.txt', ''), 'file');
    }

    #[Test]
    public function limita_el_numero_de_adjuntos_por_ticket(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        for ($i = 0; $i < AttachmentService::MAX_PER_TICKET; ++$i) {
            $this->pdo->prepare("INSERT INTO ticket_attachments (ticket_id, uploaded_by, original_name, stored_name, mime, size, created_at) VALUES (?, ?, 'a.txt', ?, 'text/plain', 1, NOW())")
                ->execute([$id, $this->user, bin2hex(random_bytes(32))]);
        }

        $this->assertError($this->upload("/api/v1/tickets/{$id}/attachments", 'uno-mas.txt', 'hola'), 409, 'attachment_limit');
        // El archivo rechazado no queda en disco.
        self::assertSame([], glob($this->uploadsDirectory . '/*') ?: []);
    }

    #[Test]
    public function no_se_adjunta_en_tickets_cerrados(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->pdo->prepare("UPDATE tickets SET status = 'closed' WHERE id = ?")->execute([$id]);

        $this->assertError($this->upload("/api/v1/tickets/{$id}/attachments", 'nota.txt', 'hola'), 409, 'ticket_closed');
    }

    #[Test]
    public function multipart_solo_se_admite_en_la_subida_de_adjuntos(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $response = $this->request('POST', "/api/v1/tickets/{$id}/comments", null, ['Content-Type' => 'multipart/form-data; boundary=x']);

        $this->assertError($response, 415, 'unsupported_media_type');
    }

    private function uploadText(int $ticketId): int
    {
        $ticket = $this->data($this->upload("/api/v1/tickets/{$ticketId}/attachments", 'registro.log', "2026-12-21 error de disco\n"));
        self::assertIsArray($ticket['attachments']);
        self::assertIsArray($ticket['attachments'][0]);
        self::assertIsInt($ticket['attachments'][0]['id']);

        return $ticket['attachments'][0]['id'];
    }
}
