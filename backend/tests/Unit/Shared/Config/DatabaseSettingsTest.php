<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Config;

use Leviair\Shared\Config\AppEnvironment;
use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Config\InvalidConfiguration;
use Leviair\Shared\Database\DatabaseAccount;
use Leviair\Tests\Support\TemporaryEnvironment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DatabaseSettingsTest extends TestCase
{
    use TemporaryEnvironment;

    protected function tearDown(): void
    {
        $this->restoreEnv();
    }

    #[Test]
    public function la_propietaria_y_la_de_retencion_solo_existen_con_su_contrasena(): void
    {
        // Así arranca la API: solo con la cuenta de la aplicación.
        $this->setEnv('DB_PASSWORD', '');
        $this->setEnv('DB_RETENTION_PASSWORD', null);
        $api = DatabaseSettings::fromEnv(AppEnvironment::Testing);

        self::assertNull($api->credentials(DatabaseAccount::Owner));
        self::assertNull($api->credentials(DatabaseAccount::Retention));
        self::assertNotNull($api->credentials(DatabaseAccount::Application));

        $this->setEnv('DB_USERNAME', 'propietaria');
        $this->setEnv('DB_PASSWORD', 'clave-propietaria');
        $this->setEnv('DB_RETENTION_USERNAME', 'retencion');
        $this->setEnv('DB_RETENTION_PASSWORD', 'clave-retencion');
        $all = DatabaseSettings::fromEnv(AppEnvironment::Testing);

        self::assertSame('propietaria', $all->credentials(DatabaseAccount::Owner)?->username);
        self::assertSame('retencion', $all->credentials(DatabaseAccount::Retention)?->username);
    }

    #[Test]
    public function la_cuenta_de_la_aplicacion_es_obligatoria(): void
    {
        $this->setEnv('DB_APP_PASSWORD', '');

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('DB_APP_PASSWORD');

        DatabaseSettings::fromEnv(AppEnvironment::Testing);
    }
}
