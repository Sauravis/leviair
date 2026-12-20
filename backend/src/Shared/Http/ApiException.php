<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use RuntimeException;

/**
 * Error de negocio o de acceso que se devuelve al cliente con un código estable.
 * Lo traduce a JSON JsonErrorHandler.
 */
final class ApiException extends RuntimeException
{
    /**
     * @param array<string, mixed>|null $details
     * @param array<string, string>     $headers
     */
    private function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $details = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @param array<string, string> $fieldErrors campo => mensaje
     */
    public static function validation(array $fieldErrors): self
    {
        return new self(422, 'validation_error', 'Revisa los datos del formulario.', ['fields' => $fieldErrors]);
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'unauthenticated', 'Debes iniciar sesión para continuar.');
    }

    public static function sessionExpired(): self
    {
        return new self(401, 'session_expired', 'Tu sesión ha caducado. Vuelve a iniciar sesión.');
    }

    public static function invalidCredentials(): self
    {
        return new self(401, 'invalid_credentials', 'El correo o la contraseña no son correctos.');
    }

    public static function forbidden(string $message = 'No tienes permiso para realizar esta acción.'): self
    {
        return new self(403, 'forbidden', $message);
    }

    public static function invalidCsrfToken(): self
    {
        return new self(403, 'csrf_token_invalid', 'La comprobación de seguridad ha fallado. Recarga la página e inténtalo de nuevo.');
    }

    public static function crossOrigin(): self
    {
        return new self(403, 'cross_origin_forbidden', 'Petición de origen no permitido.');
    }

    public static function notFound(string $message = 'Recurso no encontrado.'): self
    {
        return new self(404, 'not_found', $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(409, $code, $message);
    }

    public static function unsupportedMediaType(): self
    {
        return new self(415, 'unsupported_media_type', 'El cuerpo de la petición debe enviarse en formato JSON.');
    }

    public static function payloadTooLarge(string $message): self
    {
        return new self(413, 'payload_too_large', $message);
    }

    public static function tooManyRequests(int $retryAfterSeconds, string $message): self
    {
        $retryAfterSeconds = max(1, $retryAfterSeconds);

        return new self(
            429,
            'too_many_attempts',
            $message,
            ['retryAfter' => $retryAfterSeconds],
            ['Retry-After' => (string) $retryAfterSeconds],
        );
    }

    public static function invalidResetToken(): self
    {
        return new self(422, 'invalid_reset_token', 'El enlace de recuperación no es válido o ha caducado. Solicita uno nuevo.');
    }
}
