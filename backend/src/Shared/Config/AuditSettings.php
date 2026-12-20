<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

final readonly class AuditSettings
{
    /** Por debajo de un mes no quedaría margen para investigar un incidente. */
    public const int MIN_RETENTION_DAYS = 30;
    public const int MAX_RETENTION_DAYS = 3650;
    public const int DEFAULT_RETENTION_DAYS = 365;

    public function __construct(public int $retentionDays) {}

    public static function fromEnv(): self
    {
        $days = Env::int('AUDIT_RETENTION_DAYS', self::DEFAULT_RETENTION_DAYS);
        if ($days < self::MIN_RETENTION_DAYS || $days > self::MAX_RETENTION_DAYS) {
            throw InvalidConfiguration::invalid('AUDIT_RETENTION_DAYS', sprintf('debe estar entre %d y %d días', self::MIN_RETENTION_DAYS, self::MAX_RETENTION_DAYS));
        }

        return new self($days);
    }
}
