<?php

declare(strict_types=1);

namespace Leviair\Sla\Domain;

/**
 * Matriz impacto × urgencia (ITIL) que da la prioridad de un ticket:
 *
 *                 Urgencia alta   media   baja
 *   Impacto alto       P1          P2      P3
 *   Impacto medio      P2          P3      P4
 *   Impacto bajo       P3          P4      P4
 *
 * Es fija a propósito: la configuración está en los objetivos de cada prioridad.
 */
final class PriorityMatrix
{
    private const array MATRIX = [
        'high' => ['high' => 'P1', 'medium' => 'P2', 'low' => 'P3'],
        'medium' => ['high' => 'P2', 'medium' => 'P3', 'low' => 'P4'],
        'low' => ['high' => 'P3', 'medium' => 'P4', 'low' => 'P4'],
    ];

    public static function priorityFor(Level $impact, Level $urgency): string
    {
        return self::MATRIX[$impact->value][$urgency->value];
    }

    /**
     * @return array<string, array<string, string>> impacto => urgencia => prioridad
     */
    public static function table(): array
    {
        return self::MATRIX;
    }
}
