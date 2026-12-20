<?php

declare(strict_types=1);

namespace Leviair\Shared\Health;

use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\DatabaseProbe;
use Leviair\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /api/v1/health: estado de la API y de sus dependencias.
 */
final readonly class HealthController
{
    public function __construct(private DatabaseProbe $database) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $databaseOk = $this->database->isAvailable();

        return JsonResponder::send($response, [
            'data' => [
                'status' => $databaseOk ? 'ok' : 'degraded',
                'service' => Settings::APP_NAME,
                'version' => Settings::APP_VERSION,
                'checks' => [
                    'database' => $databaseOk ? 'ok' : 'error',
                ],
                'time' => gmdate(DATE_ATOM),
            ],
        ], $databaseOk ? 200 : 503);
    }
}
