<?php

declare(strict_types=1);

use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ResponseFactory;

/*
 * Definiciones del contenedor de dependencias (PHP-DI).
 * Las clases sin parámetros escalares se resuelven por autowiring.
 */
return [
    Settings::class => static fn(): Settings => Settings::fromEnv(),

    DatabaseSettings::class => static fn(ContainerInterface $c): DatabaseSettings => $c->get(Settings::class)->database,

    ConnectionFactory::class => static fn(ContainerInterface $c): ConnectionFactory => new ConnectionFactory($c->get(DatabaseSettings::class)),

    PDO::class => static fn(ContainerInterface $c): PDO => $c->get(ConnectionFactory::class)->create(),

    ResponseFactoryInterface::class => static fn(): ResponseFactoryInterface => new ResponseFactory(),

    LoggerInterface::class => static function (ContainerInterface $c): LoggerInterface {
        $settings = $c->get(Settings::class);

        $handler = new StreamHandler('php://stderr', Level::fromName($settings->logLevel));
        $handler->setFormatter(new JsonFormatter());

        return new Logger('leviair', [$handler], [new PsrLogMessageProcessor()]);
    },
];
