<?php

declare(strict_types=1);

use Leviair\Shared\Config\Env;

require __DIR__ . '/vendor/autoload.php';

$connection = static fn(string $database): array => [
    'adapter' => 'mysql',
    'host' => Env::string('DB_HOST', 'mysql'),
    'port' => Env::int('DB_PORT', 3306),
    'name' => $database,
    'user' => Env::string('DB_USERNAME'),
    'pass' => Env::string('DB_PASSWORD'),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_0900_ai_ci',
];

return [
    'paths' => [
        'migrations' => __DIR__ . '/database/migrations',
        'seeds' => __DIR__ . '/database/seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinx_migrations',
        'default_environment' => 'development',
        'development' => $connection(Env::string('DB_DATABASE', 'leviair')),
        'testing' => $connection(Env::string('DB_TEST_DATABASE', 'leviair_test')),
    ],
    'version_order' => 'creation',
];
