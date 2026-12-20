<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Tickets;

use DateTimeImmutable;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Permission;
use Leviair\Auth\Domain\Role;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketAccess;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketPolicy;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TicketPolicyTest extends TestCase
{
    private const int REQUESTER = 1;
    private const int TECHNICIAN = 2;
    private const int OTHER_TECHNICIAN = 3;
    private const int SUPERVISOR = 4;
    private const int STRANGER = 5;
    private const int GROUP = 10;
    private const int OTHER_GROUP = 20;

    #[Test]
    public function decide_el_acceso_segun_la_relacion_con_el_ticket(): void
    {
        $ticket = self::ticket();

        self::assertSame(TicketAccess::Requester, TicketPolicy::access(self::user(self::REQUESTER), $ticket));
        self::assertSame(TicketAccess::None, TicketPolicy::access(self::user(self::STRANGER), $ticket));
        self::assertSame(TicketAccess::Staff, TicketPolicy::access(self::technician(self::TECHNICIAN, self::GROUP), $ticket));
        self::assertSame(TicketAccess::None, TicketPolicy::access(self::technician(self::OTHER_TECHNICIAN, self::OTHER_GROUP), $ticket));
        self::assertSame(TicketAccess::Staff, TicketPolicy::access(self::supervisor(), $ticket));
    }

    #[Test]
    public function el_responsable_lo_atiende_aunque_no_sea_de_su_grupo(): void
    {
        $ticket = self::ticket(assigneeId: self::OTHER_TECHNICIAN);

        self::assertSame(TicketAccess::Staff, TicketPolicy::access(self::technician(self::OTHER_TECHNICIAN, self::OTHER_GROUP), $ticket));
    }

    #[Test]
    public function quien_lo_abrio_en_nombre_de_otro_puede_seguirlo(): void
    {
        $ticket = self::ticket(createdBy: self::OTHER_TECHNICIAN);

        self::assertSame(TicketAccess::Requester, TicketPolicy::access(self::technician(self::OTHER_TECHNICIAN, self::OTHER_GROUP), $ticket));
    }

    #[Test]
    public function un_tecnico_que_abre_su_propio_ticket_no_lo_atiende_si_no_es_de_su_grupo(): void
    {
        $ticket = self::ticket(requesterId: self::OTHER_TECHNICIAN);
        $actor = self::technician(self::OTHER_TECHNICIAN, self::OTHER_GROUP);

        self::assertSame(TicketAccess::Requester, TicketPolicy::access($actor, $ticket));
        self::assertFalse(TicketPolicy::canSeeInternalNotes($actor, $ticket));
        self::assertFalse(TicketPolicy::canClassify($actor, $ticket));
    }

    #[Test]
    public function los_estados_que_exigen_responsable_no_se_ofrecen_sin_el(): void
    {
        $actor = self::technician(self::TECHNICIAN, self::GROUP);

        self::assertSame([], TicketPolicy::statusTargets($actor, self::ticket(), self::now()));
        self::assertSame(
            [TicketStatus::InProgress, TicketStatus::Pending, TicketStatus::Resolved],
            TicketPolicy::statusTargets($actor, self::ticket(status: TicketStatus::Assigned, assigneeId: self::TECHNICIAN), self::now()),
        );
    }

    #[Test]
    public function el_solicitante_solo_cierra_o_reabre_un_ticket_resuelto(): void
    {
        $actor = self::user(self::REQUESTER);

        self::assertSame([], TicketPolicy::statusTargets($actor, self::ticket(status: TicketStatus::InProgress, assigneeId: self::TECHNICIAN), self::now()));
        self::assertSame(
            [TicketStatus::Closed, TicketStatus::Reopened],
            TicketPolicy::statusTargets($actor, self::resolved(self::now()->modify('-1 day')), self::now()),
        );
    }

    #[Test]
    public function el_plazo_para_reabrir_es_de_siete_dias(): void
    {
        $actor = self::user(self::REQUESTER);

        self::assertContains(TicketStatus::Reopened, TicketPolicy::statusTargets($actor, self::resolved(self::now()->modify('-7 days')), self::now()));
        self::assertSame([TicketStatus::Closed], TicketPolicy::statusTargets($actor, self::resolved(self::now()->modify('-7 days -1 second')), self::now()));
        // El soporte puede reabrirlo mientras no esté cerrado.
        self::assertContains(TicketStatus::Reopened, TicketPolicy::statusTargets(self::supervisor(), self::resolved(self::now()->modify('-30 days')), self::now()));
    }

    #[Test]
    public function un_ticket_cerrado_no_admite_nada(): void
    {
        $ticket = self::ticket(status: TicketStatus::Closed, assigneeId: self::TECHNICIAN);

        foreach ([self::user(self::REQUESTER), self::technician(self::TECHNICIAN, self::GROUP), self::supervisor()] as $actor) {
            self::assertSame([], TicketPolicy::statusTargets($actor, $ticket, self::now()));
            self::assertFalse(TicketPolicy::canEditContent($actor, $ticket));
            self::assertFalse(TicketPolicy::canClassify($actor, $ticket));
            self::assertFalse(TicketPolicy::canParticipate($actor, $ticket));
        }
    }

    #[Test]
    public function el_solicitante_edita_el_contenido_solo_mientras_es_nuevo(): void
    {
        $actor = self::user(self::REQUESTER);

        self::assertTrue(TicketPolicy::canEditContent($actor, self::ticket()));
        self::assertFalse(TicketPolicy::canEditContent($actor, self::ticket(status: TicketStatus::Assigned, assigneeId: self::TECHNICIAN)));
        self::assertFalse(TicketPolicy::canClassify($actor, self::ticket()));
        self::assertFalse(TicketPolicy::canWriteInternalNotes($actor, self::ticket()));
        self::assertTrue(TicketPolicy::canParticipate($actor, self::ticket()));
    }

    #[Test]
    public function solo_la_supervision_cambia_el_grupo(): void
    {
        $ticket = self::ticket();

        self::assertFalse(TicketPolicy::canChangeGroup(self::technician(self::TECHNICIAN, self::GROUP), $ticket));
        self::assertTrue(TicketPolicy::canChangeGroup(self::supervisor(), $ticket));
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-21 10:00:00');
    }

    #[Test]
    public function vincula_activos_el_soporte_del_ticket_con_acceso_al_inventario(): void
    {
        $ticket = self::ticket();
        $withInventory = self::actor(self::TECHNICIAN, Role::Technician, [Permission::TICKETS_HANDLE, Permission::ASSETS_VIEW], [self::GROUP]);
        $otherGroup = self::actor(self::OTHER_TECHNICIAN, Role::Technician, [Permission::TICKETS_HANDLE, Permission::ASSETS_VIEW], [self::OTHER_GROUP]);
        // Un permiso sin el otro no basta.
        $withoutInventory = self::technician(self::TECHNICIAN, self::GROUP);
        $requesterWithInventory = self::actor(self::REQUESTER, Role::User, [Permission::TICKETS_CREATE, Permission::ASSETS_VIEW], []);

        self::assertTrue(TicketPolicy::canLinkAssets($withInventory, $ticket));
        self::assertTrue(TicketPolicy::canSeeAssetDetails($withInventory, $ticket));
        self::assertFalse(TicketPolicy::canLinkAssets($otherGroup, $ticket));
        self::assertFalse(TicketPolicy::canLinkAssets($withoutInventory, $ticket));
        self::assertFalse(TicketPolicy::canSeeAssetDetails($withoutInventory, $ticket));
        self::assertFalse(TicketPolicy::canLinkAssets($requesterWithInventory, $ticket));
        self::assertFalse(TicketPolicy::canSeeAssetDetails($requesterWithInventory, $ticket));
        self::assertFalse(TicketPolicy::canLinkAssets($withInventory, self::ticket(TicketStatus::Closed, assigneeId: self::TECHNICIAN)));
    }

    private static function ticket(
        TicketStatus $status = TicketStatus::New,
        ?int $assigneeId = null,
        int $requesterId = self::REQUESTER,
        ?int $createdBy = null,
        ?DateTimeImmutable $resolvedAt = null,
    ): Ticket {
        return new Ticket(
            id: 42,
            type: TicketType::Incident,
            title: 'No arranca el portátil',
            description: 'Pantalla en negro',
            status: $status,
            priorityCode: 'P3',
            categoryId: 1,
            requesterId: $requesterId,
            createdBy: $createdBy ?? $requesterId,
            groupId: self::GROUP,
            assigneeId: $assigneeId,
            resolvedAt: $resolvedAt,
        );
    }

    private static function resolved(DateTimeImmutable $resolvedAt): Ticket
    {
        return self::ticket(status: TicketStatus::Resolved, assigneeId: self::TECHNICIAN, resolvedAt: $resolvedAt);
    }

    private static function user(int $id): TicketActor
    {
        return self::actor($id, Role::User, [Permission::TICKETS_CREATE], []);
    }

    private static function technician(int $id, int $groupId): TicketActor
    {
        return self::actor($id, Role::Technician, [Permission::TICKETS_CREATE, Permission::TICKETS_HANDLE], [$groupId]);
    }

    private static function supervisor(): TicketActor
    {
        return self::actor(self::SUPERVISOR, Role::Supervisor, [Permission::TICKETS_CREATE, Permission::TICKETS_HANDLE, Permission::TICKETS_VIEW_ALL], []);
    }

    /**
     * @param list<string> $permissions
     * @param list<int>    $groupIds
     */
    private static function actor(int $id, Role $role, array $permissions, array $groupIds): TicketActor
    {
        return new TicketActor(
            new AuthenticatedUser($id, 'Persona ' . $id, "persona{$id}@leviair.test", $role, $role->name, true, 1, $permissions),
            $groupIds,
        );
    }
}
