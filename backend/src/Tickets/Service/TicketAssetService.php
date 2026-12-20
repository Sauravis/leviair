<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Leviair\Assets\Repository\AssetRepository;
use Leviair\Audit\AuditLogger;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketAccess;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketPolicy;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Repository\TicketRepository;

/**
 * Vincula activos a un ticket y los desvincula (soporte del ticket con acceso al
 * inventario). Bloquea primero el ticket y después el activo, siempre en ese orden.
 *
 * El cambio queda en la línea de tiempo del ticket (la ve quien ve el ticket) y en
 * la auditoría, pero no en la del activo: así la ficha del activo no revela tickets
 * que el lector no puede consultar.
 */
final readonly class TicketAssetService
{
    public function __construct(
        private TicketRepository $tickets,
        private AssetRepository $assets,
        private TicketService $ticketService,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return array<string, mixed> la ficha del ticket
     */
    public function link(TicketActor $actor, int $ticketId, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $ticketId, $input, $client): void {
            $this->lockLinkable($actor, $ticketId);

            $assetId = $input->int('assetId');
            $input->validate();
            assert($assetId !== null);

            $asset = $this->assets->lock($assetId);
            if ($asset === null) {
                throw ApiException::validation(['assetId' => 'El activo no existe.']);
            }
            if ($asset->isRetired()) {
                throw ApiException::conflict('asset_retired', 'No se puede vincular un activo retirado.');
            }
            if ($this->assets->isLinked($ticketId, $assetId)) {
                throw ApiException::conflict('already_linked', 'El activo ya está vinculado a este ticket.');
            }
            if ($this->assets->countLinked($ticketId) >= TicketService::ASSETS_MAX) {
                throw ApiException::conflict('too_many_assets', sprintf('Un ticket admite como máximo %d activos.', TicketService::ASSETS_MAX));
            }

            $at = $this->clock->now()->format('Y-m-d H:i:s');
            $this->assets->link($ticketId, $assetId, $actor->id(), $at);
            $this->tickets->addHistory($ticketId, $actor->id(), 'asset', null, $asset->code, $at);
            $this->tickets->update($ticketId, ['updated_at' => $at]);
            $this->audit->record($actor->id(), 'ticket.asset_linked', 'ticket', $ticketId, $client, null, ['assetId' => $assetId, 'code' => $asset->code]);
        });

        return $this->ticketService->get($actor, $ticketId);
    }

    /**
     * @return array<string, mixed> la ficha del ticket
     */
    public function unlink(TicketActor $actor, int $ticketId, int $assetId, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $ticketId, $assetId, $client): void {
            $this->lockLinkable($actor, $ticketId);

            $asset = $this->assets->find($assetId);
            if ($asset === null || !$this->assets->isLinked($ticketId, $assetId)) {
                throw ApiException::notFound('El activo no está vinculado a este ticket.');
            }

            $at = $this->clock->now()->format('Y-m-d H:i:s');
            $this->assets->unlink($ticketId, $assetId);
            $this->tickets->addHistory($ticketId, $actor->id(), 'asset', $asset->code, null, $at);
            $this->tickets->update($ticketId, ['updated_at' => $at]);
            $this->audit->record($actor->id(), 'ticket.asset_unlinked', 'ticket', $ticketId, $client, ['assetId' => $assetId, 'code' => $asset->code], null);
        });

        return $this->ticketService->get($actor, $ticketId);
    }

    /**
     * Bloquea el ticket y comprueba que el actor puede cambiar sus activos.
     * Un ticket que no puede ver responde 404, como en el resto de la API.
     */
    private function lockLinkable(TicketActor $actor, int $ticketId): Ticket
    {
        $ticket = $this->tickets->lock($ticketId);
        if ($ticket === null || TicketPolicy::access($actor, $ticket) === TicketAccess::None) {
            throw ApiException::notFound('Ticket no encontrado.');
        }
        if ($ticket->status === TicketStatus::Closed) {
            throw ApiException::conflict('ticket_closed', 'El ticket está cerrado y ya no admite cambios.');
        }
        if (!TicketPolicy::canLinkAssets($actor, $ticket)) {
            throw ApiException::forbidden('Solo el personal de soporte con acceso al inventario puede vincular activos.');
        }

        return $ticket;
    }
}
