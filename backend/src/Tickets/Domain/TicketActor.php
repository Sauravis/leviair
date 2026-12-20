<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Permission;

/**
 * Usuario que actúa sobre tickets, con los grupos de soporte a los que pertenece.
 */
final readonly class TicketActor
{
    /**
     * @param list<int> $groupIds
     */
    public function __construct(
        public AuthenticatedUser $user,
        public array $groupIds,
    ) {}

    public function id(): int
    {
        return $this->user->id;
    }

    /** Personal de soporte: atiende tickets de sus grupos. */
    public function isHandler(): bool
    {
        return $this->user->can(Permission::TICKETS_HANDLE) || $this->seesAll();
    }

    /** Supervisión: ve y gestiona todos los tickets y los mueve entre grupos. */
    public function seesAll(): bool
    {
        return $this->user->can(Permission::TICKETS_VIEW_ALL);
    }

    public function belongsTo(?int $groupId): bool
    {
        return $groupId !== null && in_array($groupId, $this->groupIds, true);
    }
}
