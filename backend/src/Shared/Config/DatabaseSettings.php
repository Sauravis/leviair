<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use SensitiveParameter;

final readonly class DatabaseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public string $username,
        #[SensitiveParameter]
        public string $password,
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
            username: Env::string('DB_USERNAME'),
            password: Env::string('DB_PASSWORD'),
        );
    }

    public function dsn(): string
    {
        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host, $this->port, $this->database);
    }
}
