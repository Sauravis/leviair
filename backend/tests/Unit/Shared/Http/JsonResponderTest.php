<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Http;

use Leviair\Shared\Http\JsonResponder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;

final class JsonResponderTest extends TestCase
{
    #[Test]
    public function serializa_datos_en_json_utf8_sin_escapar_acentos(): void
    {
        $response = JsonResponder::send((new ResponseFactory())->createResponse(), ['data' => ['título' => 'Incidencia en impresión']], 201);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('{"data":{"título":"Incidencia en impresión"}}', (string) $response->getBody());
    }

    #[Test]
    public function genera_errores_con_formato_estandar(): void
    {
        $response = JsonResponder::error((new ResponseFactory())->createResponse(), 422, 'validation_error', 'Datos no válidos.', ['campo' => 'obligatorio']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            '{"error":{"code":"validation_error","message":"Datos no válidos.","details":{"campo":"obligatorio"}}}',
            (string) $response->getBody(),
        );
    }

    #[Test]
    public function omite_details_cuando_no_hay(): void
    {
        $response = JsonResponder::error((new ResponseFactory())->createResponse(), 404, 'not_found', 'Recurso no encontrado.');

        self::assertSame('{"error":{"code":"not_found","message":"Recurso no encontrado."}}', (string) $response->getBody());
    }
}
