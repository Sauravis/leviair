<?php

declare(strict_types=1);

namespace Leviair\Sla\Domain;

/**
 * Objetivos de SLA de una prioridad, en minutos de tiempo natural (24×7).
 */
final readonly class SlaTarget
{
    public function __construct(
        public string $priorityCode,
        public int $responseMinutes,
        public int $resolutionMinutes,
    ) {}
}
