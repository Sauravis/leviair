<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use JsonException;
use Leviair\Kernel;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Ejecuta la aplicación Slim en proceso con peticiones PSR-7 (sin servidor HTTP).
 */
abstract class ApiTestCase extends TestCase
{
    /**
     * @param array<string, mixed> $containerOverrides
     */
    protected function request(string $method, string $path, array $containerOverrides = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest($method, $path)
            ->withHeader('Accept', 'application/json');

        return Kernel::create($containerOverrides)->handle($request);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function json(ResponseInterface $response): array
    {
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));

        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
