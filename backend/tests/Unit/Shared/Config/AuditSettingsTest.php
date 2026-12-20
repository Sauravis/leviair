<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Config;

use Leviair\Shared\Config\AuditSettings;
use Leviair\Shared\Config\InvalidConfiguration;
use Leviair\Tests\Support\TemporaryEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuditSettingsTest extends TestCase
{
    use TemporaryEnvironment;

    protected function tearDown(): void
    {
        $this->restoreEnv();
    }

    #[Test]
    public function conserva_un_anio_por_defecto(): void
    {
        $this->setEnv('AUDIT_RETENTION_DAYS', null);

        self::assertSame(365, AuditSettings::fromEnv()->retentionDays);
    }

    #[Test]
    public function acepta_los_limites(): void
    {
        $this->setEnv('AUDIT_RETENTION_DAYS', '30');
        self::assertSame(30, AuditSettings::fromEnv()->retentionDays);

        $this->setEnv('AUDIT_RETENTION_DAYS', '3650');
        self::assertSame(3650, AuditSettings::fromEnv()->retentionDays);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fueraDeRango(): iterable
    {
        yield 'menos de un mes' => ['29'];
        yield 'cero' => ['0'];
        yield 'negativo' => ['-1'];
        yield 'más de diez años' => ['3651'];
        yield 'no numérico' => ['siempre'];
    }

    #[Test]
    #[DataProvider('fueraDeRango')]
    public function rechaza_un_plazo_fuera_de_rango(string $value): void
    {
        $this->setEnv('AUDIT_RETENTION_DAYS', $value);

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('AUDIT_RETENTION_DAYS');

        AuditSettings::fromEnv();
    }
}
