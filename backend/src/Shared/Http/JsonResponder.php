<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Serializa respuestas JSON con el formato estándar de la API:
 *   éxito: { "data": ..., "meta"?: ... }
 *   error: { "error": { "code": ..., "message": ..., "details"?: ... } }
 */
final class JsonResponder
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function send(ResponseInterface $response, array $payload, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * @param array<string, mixed>|null $details
     */
    public static function error(
        ResponseInterface $response,
        int $status,
        string $code,
        string $message,
        ?array $details = null,
    ): ResponseInterface {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return self::send($response, ['error' => $error], $status);
    }
}
