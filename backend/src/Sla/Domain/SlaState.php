<?php

declare(strict_types=1);

namespace Leviair\Sla\Domain;

/**
 * Situación de un reloj de SLA (respuesta o resolución).
 */
enum SlaState: string
{
    /** En plazo, con margen. */
    case OnTrack = 'on_track';
    /** En plazo, pero queda menos del 25 % del tiempo objetivo. */
    case AtRisk = 'at_risk';
    /** Plazo superado (en curso o ya terminado fuera de plazo). */
    case Breached = 'breached';
    /** Terminado dentro de plazo. */
    case Met = 'met';
    /** Reloj detenido: el ticket espera al solicitante o a un tercero. */
    case Paused = 'paused';

    /** Gravedad para resumir varios relojes en uno: el peor manda. */
    public function severity(): int
    {
        return match ($this) {
            self::Breached => 4,
            self::AtRisk => 3,
            self::OnTrack => 2,
            self::Paused => 1,
            self::Met => 0,
        };
    }
}
