<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Leviair\Shared\Clock\Clock;

/**
 * Reloj fijo que solo avanza cuando la prueba lo pide.
 */
final class FrozenClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $now = '2026-12-20 10:00:00')
    {
        $this->now = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify(sprintf('+%d seconds', $seconds));
    }
}
