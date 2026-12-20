<?php

declare(strict_types=1);

namespace Leviair\Assets\Domain;

/**
 * Ciclo de vida de un activo.
 *
 *     disponible ──asignar──▶ asignado ──devolver──▶ disponible
 *     disponible | asignado ──▶ en reparación ──reparado──▶ asignado (si conserva responsable) | disponible
 *     disponible | en reparación (sin responsable) ──▶ retirado (definitivo)
 *
 * El responsable se conserva durante la reparación: el equipo vuelve a la misma persona.
 */
enum AssetStatus: string
{
    case Available = 'available';
    case Assigned = 'assigned';
    case InRepair = 'in_repair';
    case Retired = 'retired';

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $status): string => $status->value, self::cases());
    }

    /** Se puede entregar a alguien (o cambiar de responsable, si ya está asignado). */
    public function isAssignable(): bool
    {
        return $this === self::Available || $this === self::Assigned;
    }

    /**
     * Estado resultante de pedir un cambio de estado explícito, o null si no está permitido.
     * «available» desde reparación significa «reparado»: vuelve a su responsable si lo tiene.
     */
    public function after(self $requested, bool $hasAssignee): ?self
    {
        return match (true) {
            $requested === self::InRepair => $this->isAssignable() ? self::InRepair : null,
            $requested === self::Available => $this === self::InRepair ? ($hasAssignee ? self::Assigned : self::Available) : null,
            $requested === self::Retired => ($this === self::Available || $this === self::InRepair) && !$hasAssignee ? self::Retired : null,
            default => null,
        };
    }

    /** Estado tras devolver el equipo: queda disponible, salvo que siga en reparación. */
    public function afterReturn(): self
    {
        return $this === self::InRepair ? self::InRepair : self::Available;
    }

    /**
     * Cambios de estado explícitos que admite ahora (la asignación y la devolución tienen sus propias acciones).
     *
     * @return list<self>
     */
    public function targets(bool $hasAssignee): array
    {
        return array_values(array_filter(
            [self::InRepair, self::Available, self::Retired],
            fn(self $target): bool => $this->after($target, $hasAssignee) !== null,
        ));
    }
}
