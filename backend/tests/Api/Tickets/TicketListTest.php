<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TicketListTest extends TicketApiTestCase
{
    #[Test]
    public function el_usuario_ve_solo_sus_tickets_y_paginados(): void
    {
        $this->ticketOpenedBy($this->otherUser);
        $this->as($this->user);
        $ids = [];
        for ($i = 1; $i <= 3; ++$i) {
            $this->clock->advance(60);
            $ids[] = $this->openTicket(['title' => "Ticket {$i}"])['id'];
        }

        $page = $this->json($this->request('GET', '/api/v1/tickets?perPage=2'));

        self::assertSame(['page' => 1, 'perPage' => 2, 'total' => 3, 'totalPages' => 2], $page['meta']);
        // Por defecto, los actualizados más recientemente primero.
        self::assertIsArray($page['data']);
        self::assertSame([$ids[2], $ids[1]], array_column($page['data'], 'id'));
    }

    #[Test]
    public function el_tecnico_ve_los_de_sus_grupos_los_asignados_y_los_suyos(): void
    {
        $inN1 = $this->ticketOpenedBy($this->user);
        $otherCategory = $this->createCategory('Software', $this->groupN2);
        $inN2 = $this->ticketOpenedBy($this->user, ['categoryId' => $otherCategory]);
        $assignedToHer = $this->ticketOpenedBy($this->user, ['categoryId' => $otherCategory]);
        $this->pdo->prepare('UPDATE tickets SET assignee_id = ? WHERE id = ?')->execute([$this->technician, $assignedToHer]);
        $herOwn = $this->ticketOpenedBy($this->technician, ['categoryId' => $otherCategory]);

        $this->as($this->technician);
        $ids = array_column($this->data($this->request('GET', '/api/v1/tickets')), 'id');

        sort($ids);
        self::assertSame([$inN1, $assignedToHer, $herOwn], $ids);
        self::assertNotContains($inN2, $ids);
    }

    #[Test]
    public function filtra_por_estado_responsable_prioridad_y_tipo(): void
    {
        $mine = $this->ticketOpenedBy($this->user);
        $unassigned = $this->ticketOpenedBy($this->user, ['type' => 'request']);
        $this->as($this->technician);
        $this->patchTicket($mine, ['assigneeId' => $this->technician, 'impact' => 'high', 'urgency' => 'high']);
        $resolved = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($resolved, ['assigneeId' => $this->technician]);
        $this->changeStatus($resolved, 'resolved', 'Hecho');

        $ids = fn(string $query): array => array_column($this->data($this->request('GET', "/api/v1/tickets?{$query}")), 'id');

        self::assertEqualsCanonicalizing([$mine, $unassigned], $ids('status=open'));
        self::assertSame([$resolved], $ids('status=resolved'));
        self::assertEqualsCanonicalizing([$mine, $resolved], $ids('assignee=me'));
        self::assertSame([$unassigned], $ids('assignee=none'));
        self::assertSame([$mine], $ids('priority=P1'));
        self::assertSame([$unassigned], $ids('type=request'));
        self::assertSame([$mine], $ids('sort=priority&perPage=1'));
        self::assertEqualsCanonicalizing([$mine, $unassigned, $resolved], $ids("groupId={$this->groupN1}&status=bogus"));
    }

    #[Test]
    public function busca_por_codigo_o_por_titulo(): void
    {
        $printer = $this->ticketOpenedBy($this->user, ['title' => 'La impresora atasca el papel']);
        $laptop = $this->ticketOpenedBy($this->user, ['title' => 'Portátil lento']);
        $this->as($this->supervisor);

        $search = fn(string $text): array => array_column($this->data($this->request('GET', '/api/v1/tickets?search=' . rawurlencode($text))), 'id');

        self::assertSame([$printer], $search('impresora'));
        self::assertSame([$laptop], $search(sprintf('INC-%06d', $laptop)));
        self::assertSame([$laptop], $search((string) $laptop));
        self::assertSame([], $search('100%_'));
    }

    #[Test]
    public function mis_solicitudes_para_el_personal(): void
    {
        $this->ticketOpenedBy($this->user);
        $own = $this->ticketOpenedBy($this->technician);
        $this->as($this->technician);

        self::assertSame([$own], array_column($this->data($this->request('GET', '/api/v1/tickets?requester=me')), 'id'));
    }
}
