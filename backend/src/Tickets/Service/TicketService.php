<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Leviair\Assets\Repository\AssetRepository;
use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Permission;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\Pagination;
use Leviair\Sla\Domain\Level;
use Leviair\Sla\Domain\PriorityMatrix;
use Leviair\Sla\Domain\SlaClock;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketAccess;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketPolicy;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use Leviair\Tickets\Repository\CategoryRepository;
use Leviair\Tickets\Repository\PriorityRepository;
use Leviair\Tickets\Repository\TicketPeopleRepository;
use Leviair\Tickets\Repository\TicketRepository;

/**
 * Casos de uso de los tickets: alta, consulta, edición, asignación, estados y comentarios.
 *
 * Toda modificación se hace en una transacción que bloquea la fila del ticket, y
 * las reglas se evalúan sobre el estado bloqueado (TicketPolicy). Cada cambio deja
 * una entrada en ticket_history (línea de tiempo) y en audit_logs, actualiza los
 * relojes de SLA (SlaClock) y crea las notificaciones (TicketNotifier) en la misma
 * transacción.
 *
 * Un ticket que el actor no puede ver responde 404, no 403: no se revela que existe.
 *
 * @phpstan-import-type TicketFilters from TicketRepository
 */
final readonly class TicketService
{
    public const int TITLE_MAX = 200;
    public const int DESCRIPTION_MAX = 10000;
    public const int COMMENT_MAX = 5000;
    /** Activos que se pueden vincular a un ticket. */
    public const int ASSETS_MAX = 10;

    private const string PRIORITY_IS_DERIVED = 'La prioridad se calcula a partir del impacto y la urgencia.';

    public function __construct(
        private TicketRepository $tickets,
        private CategoryRepository $categories,
        private PriorityRepository $priorities,
        private TicketPeopleRepository $people,
        private AssetRepository $assets,
        private TicketNotifier $notifier,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    public function actor(AuthenticatedUser $user): TicketActor
    {
        return new TicketActor($user, $this->people->groupIdsOf($user->id));
    }

    /**
     * @param TicketFilters $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(TicketActor $actor, array $filters, Pagination $pagination): array
    {
        // El SLA es información interna del soporte: quien no atiende tickets no puede
        // deducirlo filtrando u ordenando por vencimiento.
        if (!$actor->isHandler()) {
            unset($filters['sla']);
            if (($filters['sort'] ?? null) === 'due') {
                unset($filters['sort']);
            }
        }

        return $this->tickets->search($actor, $filters, $pagination, $this->clock->now());
    }

    /**
     * Bandejas de trabajo del personal de soporte: cuántos tickets hay en cada una.
     *
     * @return array{mine: int, unassigned: int, atRisk: int, breached: int}
     */
    public function queues(TicketActor $actor): array
    {
        $now = $this->clock->now();

        return [
            'mine' => $this->tickets->count($actor, ['assignee' => 'me', 'status' => 'open'], $now),
            'unassigned' => $this->tickets->count($actor, self::unassignedQueue($actor), $now),
            'atRisk' => $this->tickets->count($actor, ['sla' => 'at_risk'], $now),
            'breached' => $this->tickets->count($actor, ['sla' => 'breached'], $now),
        ];
    }

    /**
     * Carga de trabajo de la supervisión: tickets abiertos por responsable y los que
     * no tienen ninguno. La ruta exige ver todos los tickets.
     *
     * @return array{unassigned: array{open: int, pending: int, breached: int}, assignees: list<array{user: array{id: int, name: string}, open: int, pending: int, breached: int}>}
     */
    public function workload(TicketActor $actor): array
    {
        $unassigned = ['open' => 0, 'pending' => 0, 'breached' => 0];
        $assignees = [];
        foreach ($this->tickets->workload($actor, $this->clock->now()) as $row) {
            $counts = ['open' => $row['open'], 'pending' => $row['pending'], 'breached' => $row['breached']];
            if ($row['assigneeId'] === null) {
                $unassigned = $counts;
            } else {
                $assignees[] = ['user' => ['id' => $row['assigneeId'], 'name' => (string) $row['name']], ...$counts];
            }
        }

        return ['unassigned' => $unassigned, 'assignees' => $assignees];
    }

    /**
     * Ficha completa: datos, SLA (solo soporte), adjuntos, línea de tiempo y acciones permitidas.
     *
     * @return array<string, mixed>
     */
    public function get(TicketActor $actor, int $id): array
    {
        $ticket = $this->visible($actor, $this->tickets->find($id));
        $staff = TicketPolicy::access($actor, $ticket) === TicketAccess::Staff;
        $detail = $this->tickets->detail($id, $staff ? $this->clock->now() : null) ?? throw self::notFound();

        return $detail + [
            'attachments' => $this->tickets->attachments($id),
            'assets' => $this->assets->forTicket($id, TicketPolicy::canSeeAssetDetails($actor, $ticket)),
            'activity' => $this->tickets->activity($id, TicketPolicy::canSeeInternalNotes($actor, $ticket)),
            'allowed' => [
                'edit' => TicketPolicy::canEditContent($actor, $ticket),
                'classify' => TicketPolicy::canClassify($actor, $ticket),
                'changeGroup' => TicketPolicy::canChangeGroup($actor, $ticket),
                'statuses' => array_map(
                    static fn(TicketStatus $status): string => $status->value,
                    TicketPolicy::statusTargets($actor, $ticket, $this->clock->now()),
                ),
                'comment' => TicketPolicy::canParticipate($actor, $ticket),
                'internalNotes' => TicketPolicy::canWriteInternalNotes($actor, $ticket),
                'upload' => TicketPolicy::canParticipate($actor, $ticket),
                'linkAssets' => TicketPolicy::canLinkAssets($actor, $ticket),
            ],
        ];
    }

    /**
     * Ticket que el actor puede ver (para los adjuntos).
     */
    public function visibleTicket(TicketActor $actor, int $id): Ticket
    {
        return $this->visible($actor, $this->tickets->find($id));
    }

    /**
     * @return array<string, mixed> la ficha del ticket creado
     */
    public function create(TicketActor $actor, Input $input, ClientContext $client): array
    {
        $type = $input->oneOf('type', TicketType::codes());
        $title = $input->string('title', self::TITLE_MAX);
        $description = $input->string('description', self::DESCRIPTION_MAX);
        $categoryId = $input->int('categoryId');

        // Solo el personal de soporte abre tickets en nombre de otros, con impacto, urgencia, grupo o responsable.
        if (!$actor->isHandler()) {
            foreach (['requesterId', 'impact', 'urgency', 'groupId', 'assigneeId'] as $field) {
                if ($input->has($field)) {
                    $input->addError($field, 'No puedes indicar este dato al abrir un ticket.');
                }
            }
        }
        if ($input->has('priority')) {
            $input->addError('priority', self::PRIORITY_IS_DERIVED);
        }

        $requesterId = $input->int('requesterId', required: false) ?? $actor->id();
        $impact = Level::from($input->oneOf('impact', Level::codes(), required: false) ?? Level::Medium->value);
        $urgency = Level::from($input->oneOf('urgency', Level::codes(), required: false) ?? Level::Medium->value);
        $groupId = $input->int('groupId', required: false);
        $assigneeId = $input->int('assigneeId', required: false);
        $assetIds = $this->validateAssetIds($actor, $input);

        $category = $categoryId !== null ? $this->categories->find($categoryId) : null;
        if ($categoryId !== null && ($category === null || !$category['isActive'])) {
            $input->addError('categoryId', 'Elige una categoría válida.');
        }
        if ($requesterId !== $actor->id() && !$this->people->isActiveUser($requesterId)) {
            $input->addError('requesterId', 'El solicitante no existe o está desactivado.');
        }
        if ($groupId !== null && !$this->people->groupExists($groupId)) {
            $input->addError('groupId', 'El grupo no existe.');
        }
        // Sin grupo explícito, el de la categoría.
        $groupId ??= $category['defaultGroup']['id'] ?? null;
        if ($assigneeId !== null) {
            $this->validateAssignee($actor, $input, $assigneeId, $groupId);
        }

        $input->validate();
        assert($type !== null && $title !== null && $description !== null && $categoryId !== null);

        $priority = PriorityMatrix::priorityFor($impact, $urgency);

        $id = $this->transactions->run(function () use ($actor, $client, $type, $title, $description, $categoryId, $requesterId, $impact, $urgency, $priority, $groupId, $assigneeId, $assetIds): int {
            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s');

            $autoAssigned = false;
            if ($assigneeId === null && $groupId !== null) {
                $assigneeId = $this->people->autoAssignee($groupId);
                $autoAssigned = $assigneeId !== null;
            }
            $status = $assigneeId !== null ? TicketStatus::Assigned : TicketStatus::New;

            $id = $this->tickets->insert([
                'type' => $type,
                'title' => $title,
                'description' => $description,
                'status' => $status->value,
                'priority_id' => $this->priorities->idOf($priority),
                'impact' => $impact->value,
                'urgency' => $urgency->value,
                'category_id' => $categoryId,
                'requester_id' => $requesterId,
                'created_by' => $actor->id(),
                'group_id' => $groupId,
                'assignee_id' => $assigneeId,
                'now' => $at,
            ] + SlaClock::initialDueDates($now, $this->priorities->target($priority)));

            $this->tickets->addHistory($id, $actor->id(), 'created', null, $status->value, $at);
            if ($autoAssigned) {
                $this->tickets->addHistory($id, null, 'assignee', null, $this->people->userName($assigneeId), $at);
            }
            foreach ($assetIds as $assetId) {
                // Bloqueado: no se puede retirar ni cambiar de manos mientras se vincula.
                // Sin inventario, se repite la comprobación de que el equipo sigue siendo suyo.
                $asset = $this->assets->lock($assetId);
                if ($asset === null || $asset->isRetired() || (!$actor->user->can(Permission::ASSETS_VIEW) && $asset->assigneeId !== $actor->id())) {
                    throw ApiException::validation(['assetIds' => 'Alguno de los equipos ya no está disponible.']);
                }
                $this->assets->link($id, $assetId, $actor->id(), $at);
                $this->tickets->addHistory($id, $actor->id(), 'asset', null, $asset->code, $at);
            }
            $this->audit->record($actor->id(), 'ticket.created', 'ticket', $id, $client, null, [
                'type' => $type,
                'title' => $title,
                'categoryId' => $categoryId,
                'requesterId' => $requesterId,
                'impact' => $impact->value,
                'urgency' => $urgency->value,
                'priority' => $priority,
                'groupId' => $groupId,
                'assigneeId' => $assigneeId,
                'autoAssigned' => $autoAssigned,
                'status' => $status->value,
                'assetIds' => $assetIds,
            ]);

            $ticket = $this->tickets->find($id) ?? throw self::notFound();
            if ($assigneeId !== null) {
                $this->notifier->assigned($ticket, $assigneeId, $autoAssigned ? null : $actor->id());
            } elseif ($groupId !== null) {
                $this->notifier->arrivedUnassigned($ticket, $groupId, $actor->id());
            }

            return $id;
        });

        return $this->get($actor, $id);
    }

    /**
     * Edición parcial: contenido, clasificación, grupo y responsable. Solo se
     * modifican los campos presentes, y cada uno exige su permiso.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function update(TicketActor $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $ticket = $this->visible($actor, $this->tickets->lock($id));
            self::assertNotClosed($ticket);

            if (($input->has('title') || $input->has('description')) && !TicketPolicy::canEditContent($actor, $ticket)) {
                throw ApiException::forbidden('Solo puedes modificar el ticket mientras nadie lo haya empezado a atender.');
            }
            if (array_filter(['type', 'categoryId', 'impact', 'urgency', 'assigneeId'], $input->has(...)) !== [] && !TicketPolicy::canClassify($actor, $ticket)) {
                throw ApiException::forbidden();
            }
            if ($input->has('groupId') && !TicketPolicy::canChangeGroup($actor, $ticket)) {
                throw ApiException::forbidden('Solo la supervisión puede mover un ticket a otro grupo.');
            }
            if ($input->has('priority')) {
                $input->addError('priority', self::PRIORITY_IS_DERIVED);
            }

            $title = $input->string('title', self::TITLE_MAX, required: false);
            $description = $input->string('description', self::DESCRIPTION_MAX, required: false);
            $type = $input->oneOf('type', TicketType::codes(), required: false);
            $categoryId = $input->int('categoryId', required: false);
            $impactCode = $input->oneOf('impact', Level::codes(), required: false);
            $urgencyCode = $input->oneOf('urgency', Level::codes(), required: false);
            $groupId = $input->has('groupId') ? $input->int('groupId', required: false) : $ticket->groupId;
            $assigneeId = $input->has('assigneeId') ? $input->int('assigneeId', required: false) : $ticket->assigneeId;

            foreach (['title' => $title, 'description' => $description] as $field => $value) {
                if ($input->has($field) && $value === null) {
                    $input->addError($field, 'Este campo es obligatorio.');
                }
            }
            if ($categoryId !== null && $categoryId !== $ticket->categoryId && ($this->categories->find($categoryId)['isActive'] ?? false) !== true) {
                $input->addError('categoryId', 'Elige una categoría válida.');
            }
            if ($groupId !== null && $groupId !== $ticket->groupId && !$this->people->groupExists($groupId)) {
                $input->addError('groupId', 'El grupo no existe.');
            }

            // Si el ticket cambia de grupo y su responsable no es de él, queda sin responsable.
            if ($groupId !== $ticket->groupId && !$input->has('assigneeId') && $assigneeId !== null && !$this->people->isAssignable($assigneeId, $groupId)) {
                $assigneeId = null;
            }
            if ($assigneeId !== null && $assigneeId !== $ticket->assigneeId) {
                $this->validateAssignee($actor, $input, $assigneeId, $groupId);
            }
            if ($assigneeId === null && $ticket->assigneeId !== null && !$ticket->status->isOpen()) {
                $input->addError('assigneeId', 'Un ticket resuelto debe conservar un responsable.');
            }
            $input->validate();

            // Al llegar a un grupo nuevo sin responsable (y sin quitarlo a propósito), asignación automática.
            $autoAssigned = false;
            if ($groupId !== null && $groupId !== $ticket->groupId && $assigneeId === null && !$input->has('assigneeId') && $ticket->status->isOpen()) {
                $assigneeId = $this->people->autoAssignee($groupId);
                $autoAssigned = $assigneeId !== null;
            }

            $impact = $impactCode !== null ? Level::from($impactCode) : $ticket->impact;
            $urgency = $urgencyCode !== null ? Level::from($urgencyCode) : $ticket->urgency;
            $priority = PriorityMatrix::priorityFor($impact, $urgency);
            $status = self::statusAfterAssignment($ticket, $assigneeId);
            $now = $this->clock->now();

            $changes = array_filter([
                'title' => $title !== null && $title !== $ticket->title ? [$ticket->title, $title] : null,
                'description' => $description !== null && $description !== $ticket->description ? [null, null] : null,
                'type' => $type !== null && $type !== $ticket->type->value ? [$ticket->type->value, $type] : null,
                'impact' => $impact !== $ticket->impact ? [$ticket->impact->value, $impact->value] : null,
                'urgency' => $urgency !== $ticket->urgency ? [$ticket->urgency->value, $urgency->value] : null,
                'priority' => $priority !== $ticket->priorityCode ? [$ticket->priorityCode, $priority] : null,
                'category' => $categoryId !== null && $categoryId !== $ticket->categoryId
                    ? [$this->people->categoryName($ticket->categoryId), $this->people->categoryName($categoryId)] : null,
                'group' => $groupId !== $ticket->groupId ? [$this->people->groupName($ticket->groupId), $this->people->groupName($groupId)] : null,
                'assignee' => $assigneeId !== $ticket->assigneeId ? [$this->people->userName($ticket->assigneeId), $this->people->userName($assigneeId)] : null,
                'status' => $status !== $ticket->status ? [$ticket->status->value, $status->value] : null,
            ]);

            if ($changes === []) {
                return;
            }

            $at = $now->format('Y-m-d H:i:s');
            $sla = $priority !== $ticket->priorityCode
                ? SlaClock::afterPriorityChange($ticket, $this->priorities->target($ticket->priorityCode), $this->priorities->target($priority), $now)
                : [];

            $this->tickets->update($id, array_filter([
                'title' => $title,
                'description' => $description,
                'type' => $type,
                'category_id' => $categoryId,
            ], static fn(mixed $value): bool => $value !== null) + $sla + [
                'priority_id' => $this->priorities->idOf($priority),
                'impact' => $impact->value,
                'urgency' => $urgency->value,
                'group_id' => $groupId,
                'assignee_id' => $assigneeId,
                'status' => $status->value,
                'updated_at' => $at,
            ]);

            foreach ($changes as $field => [$old, $new]) {
                // La asignación automática la hace el sistema, no quien cambia el grupo.
                $author = $field === 'assignee' && $autoAssigned ? null : $actor->id();
                $this->tickets->addHistory($id, $author, $field, $old, $new, $at);
            }
            $this->audit->record(
                $actor->id(),
                'ticket.updated',
                'ticket',
                $id,
                $client,
                array_map(static fn(array $change): ?string => $change[0], $changes),
                array_map(static fn(array $change): ?string => $change[1], $changes),
            );

            $updated = $this->tickets->find($id) ?? throw self::notFound();
            if ($assigneeId !== null && $assigneeId !== $ticket->assigneeId) {
                $this->notifier->assigned($updated, $assigneeId, $autoAssigned ? null : $actor->id());
            } elseif ($assigneeId === null && $groupId !== null && $groupId !== $ticket->groupId) {
                $this->notifier->arrivedUnassigned($updated, $groupId, $actor->id());
            }
        });

        return $this->get($actor, $id);
    }

    /**
     * Cambio de estado con las transiciones permitidas al actor. Resolver y reabrir
     * exigen un comentario, que queda como comentario público.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function changeStatus(TicketActor $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $ticket = $this->visible($actor, $this->tickets->lock($id));
            self::assertNotClosed($ticket);

            $code = $input->oneOf('status', TicketStatus::codes());
            $comment = $input->string('comment', self::COMMENT_MAX, required: false);
            $input->validate();
            assert($code !== null);

            $target = TicketStatus::from($code);
            if ($target === $ticket->status) {
                return;
            }

            if (!in_array($target, TicketPolicy::statusTargets($actor, $ticket, $this->clock->now()), true)) {
                throw ApiException::conflict('invalid_transition', self::transitionError($ticket, $target));
            }
            if ($target->requiresComment() && $comment === null) {
                throw ApiException::validation(['comment' => $target === TicketStatus::Resolved
                    ? 'Explica cómo se ha resuelto.'
                    : 'Explica por qué no está resuelto.']);
            }

            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s');
            $this->tickets->update($id, SlaClock::afterStatusChange($ticket, $target, $this->priorities->target($ticket->priorityCode), $this->respondsAsStaff($actor, $ticket), $now) + [
                'status' => $target->value,
                'resolved_at' => $target === TicketStatus::Resolved ? $at : ($target === TicketStatus::Reopened ? null : $this->resolvedAt($ticket)),
                'closed_at' => $target === TicketStatus::Closed ? $at : null,
                'updated_at' => $at,
            ]);
            $this->tickets->addHistory($id, $actor->id(), 'status', $ticket->status->value, $target->value, $at);
            if ($comment !== null) {
                $this->tickets->addComment($id, $actor->id(), $comment, false, $at);
            }
            $this->audit->record($actor->id(), 'ticket.status_changed', 'ticket', $id, $client, ['status' => $ticket->status->value], ['status' => $target->value]);

            $this->notifier->statusChanged($ticket, $target, $actor->id(), $comment);
        });

        return $this->get($actor, $id);
    }

    /**
     * Comentario público o nota interna (solo personal de soporte).
     *
     * - Un comentario público del soporte cuenta como primera respuesta (SLA).
     * - Si el solicitante responde a un ticket Pendiente, vuelve a En curso
     *   automáticamente y el reloj de resolución se reanuda.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function comment(TicketActor $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $ticket = $this->visible($actor, $this->tickets->lock($id));
            self::assertNotClosed($ticket);

            $body = $input->string('body', self::COMMENT_MAX);
            $internal = $input->bool('internal', required: false) ?? false;
            $input->validate();
            assert($body !== null);

            if ($internal && !TicketPolicy::canWriteInternalNotes($actor, $ticket)) {
                throw ApiException::forbidden('Solo el personal de soporte puede escribir notas internas.');
            }

            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s');
            $this->tickets->addComment($id, $actor->id(), $body, $internal, $at);

            if ($internal) {
                $this->tickets->update($id, ['updated_at' => $at]);

                return;
            }

            if ($this->respondsAsStaff($actor, $ticket)) {
                $this->tickets->update($id, SlaClock::afterResponse($ticket, $now) + ['updated_at' => $at]);
                $this->notifier->staffReplied($ticket, $actor->id(), $body);

                return;
            }

            $reactivate = $actor->id() === $ticket->requesterId && $ticket->status === TicketStatus::Pending;
            if (!$reactivate) {
                $this->tickets->update($id, ['updated_at' => $at]);
                $this->notifier->requesterReplied($ticket, $actor->id(), $body, false);

                return;
            }

            // Respuesta del solicitante a un ticket pendiente: vuelve a En curso (lo hace el sistema).
            $target = TicketStatus::InProgress;
            $this->tickets->update($id, SlaClock::afterStatusChange($ticket, $target, $this->priorities->target($ticket->priorityCode), false, $now) + [
                'status' => $target->value,
                'updated_at' => $at,
            ]);
            $this->tickets->addHistory($id, null, 'status', $ticket->status->value, $target->value, $at);
            $this->audit->system('ticket.status_changed', 'ticket', $id, ['status' => $ticket->status->value], [
                'status' => $target->value,
                'reason' => 'requester_reply',
                'triggeredBy' => $actor->id(),
            ], $client);
            $this->notifier->requesterReplied($ticket, $actor->id(), $body, true);
        });

        return $this->get($actor, $id);
    }

    /**
     * Datos para los formularios de tickets. El soporte recibe además los grupos, la
     * matriz de prioridad y los objetivos de SLA.
     *
     * @return array<string, mixed>
     */
    public function catalog(TicketActor $actor): array
    {
        $staff = $actor->isHandler();

        return [
            'categories' => array_map(
                static fn(array $category): array => ['id' => $category['id'], 'name' => $category['name'], 'description' => $category['description']],
                $this->categories->all(activeOnly: true),
            ),
            'priorities' => $staff ? $this->priorities->targets() : $this->priorities->all(),
            'groups' => $staff ? $this->people->groups() : [],
            'matrix' => $staff ? PriorityMatrix::table() : null,
        ];
    }

    /**
     * Posibles responsables: miembros del grupo (o todo el personal, para la supervisión).
     *
     * @return list<array{id: int, name: string}>
     */
    public function assignees(TicketActor $actor, ?int $groupId): array
    {
        if ($groupId === null && !$actor->seesAll()) {
            return array_values(array_filter($this->people->assignees(null), static fn(array $user): bool => $user['id'] === $actor->id()));
        }

        return $this->people->assignees($groupId);
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    public function requesters(string $search): array
    {
        return $this->people->requesters($search);
    }

    /**
     * Bandeja «Sin asignar»: la de los grupos del técnico; la supervisión ve todas.
     *
     * @return TicketFilters
     */
    public static function unassignedQueue(TicketActor $actor): array
    {
        return ['assignee' => 'none', 'status' => 'open'] + ($actor->seesAll() ? [] : ['groups' => 'mine']);
    }

    /**
     * Activos que se vinculan al abrir el ticket. Quien consulta el inventario puede
     * vincular cualquiera que no esté retirado; los demás, solo los equipos que tienen
     * asignados (el solicitante es siempre él mismo).
     *
     * @return list<int>
     */
    private function validateAssetIds(TicketActor $actor, Input $input): array
    {
        $assetIds = $input->intList('assetIds', required: false) ?? [];
        if (count($assetIds) > self::ASSETS_MAX) {
            $input->addError('assetIds', sprintf('Puedes vincular como máximo %d equipos.', self::ASSETS_MAX));

            return [];
        }

        $inventory = $actor->user->can(Permission::ASSETS_VIEW);
        foreach ($assetIds as $assetId) {
            $asset = $this->assets->find($assetId);
            $allowed = $asset !== null && !$asset->isRetired() && ($inventory || $asset->assigneeId === $actor->id());
            if (!$allowed) {
                // Mismo mensaje exista o no: no se revela qué activos hay.
                $input->addError('assetIds', $inventory ? 'Alguno de los activos no existe o está retirado.' : 'Solo puedes indicar equipos que tengas asignados.');

                return [];
            }
        }

        return $assetIds;
    }

    /** El soporte responde (no el propio solicitante): cuenta para el SLA de respuesta. */
    private function respondsAsStaff(TicketActor $actor, Ticket $ticket): bool
    {
        return TicketPolicy::access($actor, $ticket) === TicketAccess::Staff && $actor->id() !== $ticket->requesterId;
    }

    /**
     * El responsable debe ser personal de soporte activo y miembro del grupo del ticket.
     * Un ticket sin grupo solo lo puede asignar la supervisión (o un técnico a sí mismo).
     */
    private function validateAssignee(TicketActor $actor, Input $input, int $assigneeId, ?int $groupId): void
    {
        if ($groupId === null && !$actor->seesAll() && $assigneeId !== $actor->id()) {
            $input->addError('assigneeId', 'Asigna antes el ticket a un grupo de soporte.');

            return;
        }

        if (!$this->people->isAssignable($assigneeId, $groupId)) {
            $input->addError('assigneeId', $groupId === null
                ? 'El responsable debe ser personal de soporte activo.'
                : 'El responsable debe ser un técnico activo del grupo del ticket.');
        }
    }

    /**
     * Asignar a una persona deja el ticket «Asignado» (aún no empezado); quitar el
     * responsable lo devuelve a «Nuevo». Pendiente y los estados finales no cambian.
     */
    private static function statusAfterAssignment(Ticket $ticket, ?int $assigneeId): TicketStatus
    {
        if ($assigneeId === $ticket->assigneeId || !$ticket->status->isOpen()) {
            return $ticket->status;
        }

        if ($assigneeId === null) {
            return TicketStatus::New;
        }

        return $ticket->status === TicketStatus::Pending ? TicketStatus::Pending : TicketStatus::Assigned;
    }

    private function visible(TicketActor $actor, ?Ticket $ticket): Ticket
    {
        if ($ticket === null || TicketPolicy::access($actor, $ticket) === TicketAccess::None) {
            throw self::notFound();
        }

        return $ticket;
    }

    private static function assertNotClosed(Ticket $ticket): void
    {
        if ($ticket->status === TicketStatus::Closed) {
            throw ApiException::conflict('ticket_closed', 'El ticket está cerrado y ya no admite cambios.');
        }
    }

    private static function transitionError(Ticket $ticket, TicketStatus $target): string
    {
        if ($target->requiresAssignee() && $ticket->assigneeId === null) {
            return 'Asigna antes un responsable al ticket.';
        }
        if ($target === TicketStatus::Reopened && $ticket->status === TicketStatus::Resolved) {
            return sprintf('El plazo para reabrir el ticket (%d días desde su resolución) ha terminado.', TicketPolicy::REOPEN_DAYS);
        }

        return 'Este cambio de estado no está permitido.';
    }

    private function resolvedAt(Ticket $ticket): ?string
    {
        return $ticket->resolvedAt?->format('Y-m-d H:i:s');
    }

    private static function notFound(): ApiException
    {
        return ApiException::notFound('Ticket no encontrado.');
    }
}
