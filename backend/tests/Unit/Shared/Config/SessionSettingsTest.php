<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Config;

use Leviair\Shared\Config\AppEnvironment;
use Leviair\Shared\Config\InvalidConfiguration;
use Leviair\Shared\Config\SessionSettings;
use Leviair\Tests\Support\TemporaryEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SessionSettingsTest extends TestCase
{
    use TemporaryEnvironment;

    protected function tearDown(): void
    {
        $this->restoreEnv();
    }

    #[Test]
    public function acepta_cookie_diferenciada_sin_secure_en_desarrollo(): void
    {
        $settings = $this->make(AppEnvironment::Development, 'leviair_dev_sid', secure: false);

        self::assertFalse($settings->usesHostPrefix());
        self::assertFalse($settings->secure);
    }

    #[Test]
    public function acepta_cookie_host_con_secure_en_produccion(): void
    {
        $settings = $this->make(AppEnvironment::Production, '__Host-leviair_sid', secure: true);

        self::assertTrue($settings->usesHostPrefix());
    }

    #[Test]
    public function produccion_exige_prefijo_host(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('__Host-');

        $this->make(AppEnvironment::Production, 'leviair_sid', secure: true);
    }

    #[Test]
    public function el_prefijo_host_exige_secure_en_cualquier_entorno(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('Secure=true');

        $this->make(AppEnvironment::Development, '__Host-leviair_sid', secure: false);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nombresNoValidos(): iterable
    {
        yield 'vacío' => [''];
        yield 'demasiado corto' => ['ab'];
        yield 'con espacios' => ['leviair sid'];
        yield 'con punto y coma' => ['sid;Path=/'];
        yield 'prefijo mal escrito' => ['__host-sid'];
    }

    #[Test]
    #[DataProvider('nombresNoValidos')]
    public function rechaza_nombres_de_cookie_no_validos(string $name): void
    {
        $this->expectException(InvalidConfiguration::class);

        $this->make(AppEnvironment::Development, $name, secure: false);
    }

    #[Test]
    public function rechaza_samesite_none(): void
    {
        $this->expectException(InvalidConfiguration::class);

        new SessionSettings(AppEnvironment::Development, 'leviair_dev_sid', false, 'None', 1800, 36000);
    }

    #[Test]
    public function la_caducidad_absoluta_no_puede_ser_menor_que_la_de_inactividad(): void
    {
        $this->expectException(InvalidConfiguration::class);

        new SessionSettings(AppEnvironment::Development, 'leviair_dev_sid', false, 'Lax', 3600, 1800);
    }

    #[Test]
    public function en_produccion_los_valores_por_defecto_son_seguros(): void
    {
        foreach (['SESSION_COOKIE_NAME', 'SESSION_COOKIE_SECURE', 'SESSION_COOKIE_SAMESITE', 'SESSION_IDLE_TIMEOUT', 'SESSION_ABSOLUTE_TIMEOUT'] as $key) {
            $this->setEnv($key, null);
        }

        $settings = SessionSettings::fromEnv(AppEnvironment::Production);

        self::assertSame(SessionSettings::PRODUCTION_COOKIE_NAME, $settings->cookieName);
        self::assertTrue($settings->secure);
        self::assertSame('Lax', $settings->sameSite);
        self::assertSame(1800, $settings->idleTimeoutSeconds);
        self::assertSame(36000, $settings->absoluteTimeoutSeconds);
    }

    #[Test]
    public function en_desarrollo_los_valores_por_defecto_usan_cookie_diferenciada(): void
    {
        $this->setEnv('SESSION_COOKIE_NAME', null);
        $this->setEnv('SESSION_COOKIE_SECURE', null);

        $settings = SessionSettings::fromEnv(AppEnvironment::Development);

        self::assertSame(SessionSettings::DEVELOPMENT_COOKIE_NAME, $settings->cookieName);
        self::assertFalse($settings->secure);
    }

    #[Test]
    public function produccion_no_arranca_si_el_entorno_desactiva_secure(): void
    {
        $this->setEnv('SESSION_COOKIE_NAME', '__Host-leviair_sid');
        $this->setEnv('SESSION_COOKIE_SECURE', 'false');

        $this->expectException(InvalidConfiguration::class);

        SessionSettings::fromEnv(AppEnvironment::Production);
    }

    private function make(AppEnvironment $env, string $name, bool $secure): SessionSettings
    {
        return new SessionSettings($env, $name, $secure, 'Lax', 1800, 36000);
    }
}
