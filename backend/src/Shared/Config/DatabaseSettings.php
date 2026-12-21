<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use Leviair\Shared\Database\DatabaseAccount;

final readonly class DatabaseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public DatabaseCredentials $application,
        /** Solo para migraciones y tareas de administración: la API y el worker no la reciben. */
        public ?DatabaseCredentials $owner,
        /** Solo en el worker. Sin configurar, no se purga la auditoría (y se avisa en el log). */
        public ?DatabaseCredentials $retention,
    ) {}

    public static function fromEnv(AppEnvironment $environment): self
    {
        // En pruebas se usa siempre la base de datos dedicada, nunca la de desarrollo.
        $database = $environment === AppEnvironment::Testing
            ? Env::string('DB_TEST_DATABASE', 'leviair_test')
            : Env::string('DB_DATABASE');

        return new self(
            host: Env::string('DB_HOST', 'mysql'),
            port: Env::int('DB_PORT', 3306),
            database: $database,
            application: new DatabaseCredentials(Env::string('DB_APP_USERNAME', 'leviair_app'), Env::string('DB_APP_PASSWORD')),
            owner: self::optional('DB_USERNAME', 'leviair', 'DB_PASSWORD'),
            retention: self::optional('DB_RETENTION_USERNAME', 'leviair_retention', 'DB_RETENTION_PASSWORD'),
        );
    }

    /** Cuenta que solo existe si su contraseña está en el entorno de este proceso. */
    private static function optional(string $usernameKey, string $defaultUsername, string $passwordKey): ?DatabaseCredentials
    {
        $password = Env::get($passwordKey);

        return $password !== null && $password !== '' ? new DatabaseCredentials(Env::string($usernameKey, $defaultUsername), $password) : null;
    }

    public function credentials(DatabaseAccount $account): ?DatabaseCredentials
    {
        return match ($account) {
            DatabaseAccount::Application => $this->application,
            DatabaseAccount::Owner => $this->owner,
            DatabaseAccount::Retention => $this->retention,
        };
    }

    public function dsn(): string
    {
        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host, $this->port, $this->database);
    }
}
