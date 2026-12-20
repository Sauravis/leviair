<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Throwable;

/**
 * Convierte cualquier excepción en una respuesta JSON uniforme.
 * Nunca expone trazas al cliente salvo con APP_DEBUG activo (no permitido en producción).
 */
final readonly class JsonErrorHandler
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        if ($exception instanceof ApiException) {
            $response = JsonResponder::error(
                $this->responseFactory->createResponse(),
                $exception->status,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details,
            );
            foreach ($exception->headers as $name => $value) {
                $response = $response->withHeader($name, $value);
            }

            return $response;
        }

        [$status, $code, $message] = match (true) {
            $exception instanceof HttpNotFoundException => [404, 'not_found', 'Recurso no encontrado.'],
            $exception instanceof HttpMethodNotAllowedException => [405, 'method_not_allowed', 'Método no permitido.'],
            $exception instanceof HttpException => [$exception->getCode(), 'http_error', $exception->getMessage()],
            default => [500, 'internal_error', 'Error interno del servidor.'],
        };

        if ($status >= 500 && $logErrors) {
            $this->logger->error($exception->getMessage(), [
                'exception' => $logErrorDetails ? $exception : $exception::class,
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
            ]);
        }

        $details = $displayErrorDetails
            ? ['exception' => $exception::class, 'message' => $exception->getMessage()]
            : null;

        $response = JsonResponder::error($this->responseFactory->createResponse(), $status, $code, $message, $details);

        if ($exception instanceof HttpMethodNotAllowedException) {
            $response = $response->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
        }

        return $response;
    }
}
