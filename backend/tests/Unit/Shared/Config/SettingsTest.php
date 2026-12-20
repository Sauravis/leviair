<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Config;

use Leviair\Shared\Config\AppEnvironment;
use Leviair\Shared\Config\InvalidConfiguration;
use Leviair\Shared\Config\Settings;
use Leviair\Tests\Support\TemporaryEnvironment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    use TemporaryEnvironment;

    protected function tearDown(): void
    {
        $this->restoreEnv();
    }

    #[Test]
    public function en_pruebas_usa_siempre_la_base_de_datos_de_pruebas(): void
    {
        $this->setEnv('APP_ENV', 'testing');
        $this->setEnv('DB_DATABASE', 'leviair');
        $this->setEnv('DB_TEST_DATABASE', 'leviair_test');

        $settings = Settings::fromEnv();

        self::assertSame(AppEnvironment::Testing, $settings->environment);
        self::assertSame('leviair_test', $settings->database->database);
    }

    #[Test]
    public function rechaza_un_entorno_desconocido(): void
    {
        $this->setEnv('APP_ENV', 'staging');

        $this->expectException(InvalidConfiguration::class);

        Settings::fromEnv();
    }

    #[Test]
    public function no_permite_debug_en_produccion(): void
    {
        $this->setEnv('APP_ENV', 'production');
        $this->setEnv('APP_DEBUG', 'true');

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('APP_DEBUG');

        Settings::fromEnv();
    }
}
