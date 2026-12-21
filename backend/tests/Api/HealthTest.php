<?php

declare(strict_types=1);

namespace Leviair\Tests\Api;

use Leviair\Shared\Config\DatabaseCredentials;
use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class HealthTest extends ApiTestCase
{
    #[Test]
    public function devuelve_ok_cuando_la_base_de_datos_responde(): void
    {
        $response = $this->request('GET', '/api/v1/health');
        $body = $this->json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertIsArray($body['data']);
        self::assertSame('ok', $body['data']['status']);
        self::assertSame('LEVIAIR', $body['data']['service']);
        self::assertSame(['database' => 'ok'], $body['data']['checks']);
    }

    #[Test]
    public function devuelve_503_cuando_la_base_de_datos_no_responde(): void
    {
        $response = $this->request('GET', '/api/v1/health', containerOverrides: [
            ConnectionFactory::class => new ConnectionFactory(new DatabaseSettings('127.0.0.1', 1, 'nada', new DatabaseCredentials('nadie', 'x'), new DatabaseCredentials('nadie', 'x'), null)),
        ]);
        $body = $this->json($response);

        self::assertSame(503, $response->getStatusCode());
        self::assertIsArray($body['data']);
        self::assertSame('degraded', $body['data']['status']);
        self::assertSame(['database' => 'error'], $body['data']['checks']);
    }

    #[Test]
    public function una_ruta_inexistente_devuelve_404_en_json(): void
    {
        $response = $this->request('GET', '/api/v1/no-existe');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['error' => ['code' => 'not_found', 'message' => 'Recurso no encontrado.']], $this->json($response));
    }

    #[Test]
    public function un_metodo_no_permitido_devuelve_405_con_cabecera_allow(): void
    {
        $response = $this->request('POST', '/api/v1/health', []);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
        self::assertSame('method_not_allowed', $this->json($response)['error']['code'] ?? null);
    }

    #[Test]
    public function los_errores_no_exponen_detalles_internos_sin_debug(): void
    {
        $body = $this->json($this->request('GET', '/api/v1/no-existe'));

        self::assertIsArray($body['error']);
        self::assertArrayNotHasKey('details', $body['error']);
    }
}
