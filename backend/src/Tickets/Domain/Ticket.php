<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

use DateTimeImmutable;
use Leviair\Sla\Domain\Level;

/**
 * Estado de un ticket necesario para decidir permisos y reglas de negocio.
 */
final readonly class Ticket
{
    public function __construct(
        public int $id,
        public TicketType $type,
        public string $title,
        public string $description,
        public TicketStatus $status,
        public string $priorityCode,
        public int $categoryId,
        public int $requesterId,
        public int $createdBy,
        public ?int $groupId,
        public ?int $assigneeId,
        public ?DateTimeImmutable $resolvedAt,
        public Level $impact = Level::Medium,
        public Level $urgency = Level::Medium,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $firstResponseAt = null,
        public ?DateTimeImmutable $responseDueAt = null,
        public ?DateTimeImmutable $resolutionDueAt = null,
        public ?DateTimeImmutable $slaPausedAt = null,
    ) {}

    public function code(): string
    {
        return $this->type->codeFor($this->id);
    }
}
