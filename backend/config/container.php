<?php

declare(strict_types=1);

use Leviair\Auth\Service\PasswordHasher;
use Leviair\Queue\JobQueue;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Clock\SystemClock;
use Leviair\Shared\Config\AppEnvironment;
use Leviair\Shared\Config\AuditSettings;
use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Config\SessionSettings;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Mail\InMemoryMailer;
use Leviair\Shared\Mail\Mailer;
use Leviair\Shared\Mail\SendMailHandler;
use Leviair\Shared\Mail\SymfonyMailer;
use Leviair\Sla\Service\SlaMonitor;
use Leviair\Tickets\Service\AttachmentStorage;
use Leviair\Tickets\Service\AutoCloseResolvedTickets;
use Leviair\Worker\Housekeeping;
use Leviair\Worker\Worker;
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

    SessionSettings::class => static fn(ContainerInterface $c): SessionSettings => $c->get(Settings::class)->session,

    AuditSettings::class => static fn(ContainerInterface $c): AuditSettings => $c->get(Settings::class)->audit,

    ConnectionFactory::class => static fn(ContainerInterface $c): ConnectionFactory => new ConnectionFactory($c->get(DatabaseSettings::class)),

    PDO::class => static fn(ContainerInterface $c): PDO => $c->get(ConnectionFactory::class)->create(),

    Clock::class => static fn(): Clock => new SystemClock(),

    // En pruebas se usan parámetros de Argon2id mínimos para que la batería sea rápida.
    PasswordHasher::class => static fn(ContainerInterface $c): PasswordHasher => $c->get(Settings::class)->environment === AppEnvironment::Testing
        ? new PasswordHasher(memoryCost: 1024, timeCost: 1)
        : new PasswordHasher(),

    Mailer::class => static function (ContainerInterface $c): Mailer {
        $settings = $c->get(Settings::class);

        return $settings->environment === AppEnvironment::Testing
            ? new InMemoryMailer()
            : new SymfonyMailer($settings->mail->dsn, $settings->mail->from);
    },

    AttachmentStorage::class => static fn(ContainerInterface $c): AttachmentStorage => new AttachmentStorage($c->get(Settings::class)->uploadsPath),

    // Trabajos que sabe procesar el worker y tareas periódicas que ejecuta.
    Worker::class => static fn(ContainerInterface $c): Worker => new Worker(
        $c->get(JobQueue::class),
        [$c->get(SendMailHandler::class)],
        [$c->get(SlaMonitor::class), $c->get(AutoCloseResolvedTickets::class), $c->get(Housekeeping::class)],
        $c->get(Clock::class),
        $c->get(LoggerInterface::class),
    ),

    ResponseFactoryInterface::class => static fn(): ResponseFactoryInterface => new ResponseFactory(),

    LoggerInterface::class => static function (ContainerInterface $c): LoggerInterface {
        $settings = $c->get(Settings::class);

        $handler = new StreamHandler('php://stderr', Level::fromName($settings->logLevel));
        $handler->setFormatter(new JsonFormatter());

        return new Logger('leviair', [$handler], [new PsrLogMessageProcessor()]);
    },
];
