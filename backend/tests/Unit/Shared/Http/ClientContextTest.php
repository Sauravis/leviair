<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Http;

use Leviair\Shared\Http\ClientContext;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ClientContextTest extends TestCase
{
    #[Test]
    public function la_consola_y_el_worker_no_tienen_ip(): void
    {
        $client = ClientContext::system();

        self::assertNull($client->ip);
        self::assertSame('leviair-console', $client->userAgent);
        self::assertSame(ClientContext::UNKNOWN_IP, $client->throttleIp());
    }

    #[Test]
    public function una_peticion_toma_la_ip_de_remote_addr(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/', ['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeader('User-Agent', 'Navegador');

        $client = ClientContext::fromRequest($request);

        self::assertSame(['203.0.113.9', 'Navegador', '203.0.113.9'], [$client->ip, $client->userAgent, $client->throttleIp()]);
    }

    #[Test]
    public function una_peticion_sin_ip_valida_usa_la_ip_desconocida_y_no_127_0_0_1(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/', ['REMOTE_ADDR' => 'no-es-una-ip']);

        $client = ClientContext::fromRequest($request);

        self::assertSame(ClientContext::UNKNOWN_IP, $client->ip);
        self::assertNull($client->userAgent);
    }
}
