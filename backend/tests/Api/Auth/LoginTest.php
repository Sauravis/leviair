<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Auth;

use Leviair\Auth\Service\LoginThrottle;
use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class LoginTest extends ApiTestCase
{
    #[Test]
    public function inicia_sesion_con_credenciales_validas(): void
    {
        $id = $this->createUser('technician', ['name' => 'Teresa', 'email' => 'teresa@leviair.test']);

        $response = $this->request('POST', '/api/v1/auth/login', ['email' => 'TERESA@leviair.test', 'password' => self::PASSWORD]);

        self::assertSame(200, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame(['id' => $id, 'name' => 'Teresa', 'email' => 'teresa@leviair.test', 'role' => ['code' => 'technician', 'name' => 'Técnico'], 'permissions' => ['assets.repair', 'assets.view', 'tickets.create', 'tickets.handle']], $data['user']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $data['csrfToken']);
        self::assertNotNull($this->userRow($id)['last_login_at']);
        self::assertCount(1, $this->auditEntries('auth.login'));
    }

    #[Test]
    public function la_cookie_de_sesion_es_httponly_y_samesite(): void
    {
        $id = $this->createUser();

        $response = $this->request('POST', '/api/v1/auth/login', ['email' => $this->emailOf($id), 'password' => self::PASSWORD]);

        $cookie = $response->getHeaderLine('Set-Cookie');
        self::assertMatchesRegularExpression('/^leviair_test_sid=[a-zA-Z0-9,-]{22,}; Path=\/; HttpOnly; SameSite=Lax$/', $cookie);
    }

    #[Test]
    public function rechaza_una_contrasena_incorrecta_sin_revelar_el_motivo(): void
    {
        $id = $this->createUser();

        $wrongPassword = $this->request('POST', '/api/v1/auth/login', ['email' => $this->emailOf($id), 'password' => 'incorrecta-123456']);
        $unknownEmail = $this->request('POST', '/api/v1/auth/login', ['email' => 'nadie@leviair.test', 'password' => 'incorrecta-123456']);

        $this->assertError($wrongPassword, 401, 'invalid_credentials');
        $this->assertError($unknownEmail, 401, 'invalid_credentials');
        self::assertSame((string) $wrongPassword->getBody(), (string) $unknownEmail->getBody());
        self::assertSame('', $wrongPassword->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function un_usuario_desactivado_no_puede_iniciar_sesion(): void
    {
        $id = $this->createUser('admin', ['active' => false]);

        $response = $this->request('POST', '/api/v1/auth/login', ['email' => $this->emailOf($id), 'password' => self::PASSWORD]);

        $this->assertError($response, 401, 'invalid_credentials');
    }

    #[Test]
    public function valida_el_formato_de_los_campos(): void
    {
        $response = $this->request('POST', '/api/v1/auth/login', ['email' => 'no-es-un-correo', 'password' => '']);

        $this->assertFieldError($response, 'email');
        $this->assertFieldError($response, 'password');
    }

    #[Test]
    public function exige_cuerpo_json(): void
    {
        $response = $this->request('POST', '/api/v1/auth/login', null, ['Content-Type' => 'application/x-www-form-urlencoded']);

        $this->assertError($response, 415, 'unsupported_media_type');
    }

    #[Test]
    public function rechaza_peticiones_de_otro_origen(): void
    {
        $id = $this->createUser();

        $response = $this->request(
            'POST',
            '/api/v1/auth/login',
            ['email' => $this->emailOf($id), 'password' => self::PASSWORD],
            ['Origin' => 'https://atacante.example', 'Host' => 'localhost:8080'],
        );

        $this->assertError($response, 403, 'cross_origin_forbidden');
    }

    /**
     * La URL completa reproduce la petición real: slim/psr7 reescribe entonces la cabecera Host con el
     * host de la URI sin el puerto, que es lo que rompía el inicio de sesión en http://localhost:8080.
     */
    #[Test]
    #[DataProvider('mismoOrigen')]
    public function acepta_peticiones_del_mismo_origen(string $url, string $origin): void
    {
        $id = $this->createUser();

        $response = $this->request('POST', $url, ['email' => $this->emailOf($id), 'password' => self::PASSWORD], ['Origin' => $origin]);

        self::assertSame(200, $response->getStatusCode());
    }

    /** @return iterable<string, array{string, string}> */
    public static function mismoOrigen(): iterable
    {
        yield 'puerto explícito' => ['http://localhost:8080/api/v1/auth/login', 'http://localhost:8080'];
        yield 'mayúsculas en el origen' => ['http://localhost:8080/api/v1/auth/login', 'HTTP://LocalHost:8080'];
        yield 'http con el puerto por defecto implícito' => ['http://localhost/api/v1/auth/login', 'http://localhost'];
        yield 'http con el puerto por defecto explícito' => ['http://localhost/api/v1/auth/login', 'http://localhost:80'];
        yield 'https con el puerto por defecto implícito' => ['https://leviair.example/api/v1/auth/login', 'https://leviair.example'];
        yield 'https con el puerto por defecto explícito' => ['https://leviair.example/api/v1/auth/login', 'https://leviair.example:443'];
    }

    #[Test]
    #[DataProvider('otroOrigen')]
    public function rechaza_origenes_distintos_o_mal_formados(string $url, string $origin): void
    {
        $id = $this->createUser();

        $response = $this->request('POST', $url, ['email' => $this->emailOf($id), 'password' => self::PASSWORD], ['Origin' => $origin]);

        $this->assertError($response, 403, 'cross_origin_forbidden');
        self::assertCount(0, $this->auditEntries('auth.login'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function otroOrigen(): iterable
    {
        $url = 'http://localhost:8080/api/v1/auth/login';

        yield 'otro puerto' => [$url, 'http://localhost:8081'];
        yield 'sin puerto (sería el 80)' => [$url, 'http://localhost'];
        yield 'otro esquema' => [$url, 'https://localhost:8080'];
        yield 'otro host' => [$url, 'http://127.0.0.1:8080'];
        yield 'subdominio' => [$url, 'http://evil.localhost:8080'];
        yield 'http frente al 443 de https' => ['https://leviair.example/api/v1/auth/login', 'http://leviair.example:443'];
        yield 'https frente al 80 de http' => ['http://localhost/api/v1/auth/login', 'https://localhost:80'];
        yield 'origen opaco' => [$url, 'null'];
        yield 'sin esquema' => [$url, 'localhost:8080'];
        yield 'esquema no web' => [$url, 'ftp://localhost:8080'];
        yield 'con ruta' => [$url, 'http://localhost:8080/ruta'];
        yield 'con barra final' => [$url, 'http://localhost:8080/'];
        yield 'con credenciales' => [$url, 'http://usuario@localhost:8080'];
        yield 'con consulta' => [$url, 'http://localhost:8080?x=1'];
        yield 'sin host' => [$url, 'http://'];
        yield 'puerto no numérico' => [$url, 'http://localhost:abc'];
        yield 'dos orígenes' => [$url, 'http://localhost:8080, http://localhost:8080'];
    }

    #[Test]
    public function sin_origin_no_se_aplica_la_comprobacion_pero_se_sigue_exigiendo_json(): void
    {
        $response = $this->request('POST', 'http://localhost:8080/api/v1/auth/login', null, ['Content-Type' => 'text/plain']);

        $this->assertError($response, 415, 'unsupported_media_type');
    }

    #[Test]
    public function el_origen_se_comprueba_antes_que_el_tipo_de_contenido(): void
    {
        $response = $this->request(
            'POST',
            'http://localhost:8080/api/v1/auth/login',
            null,
            ['Content-Type' => 'text/plain', 'Origin' => 'http://localhost'],
        );

        $this->assertError($response, 403, 'cross_origin_forbidden');
    }

    #[Test]
    public function bloquea_el_correo_tras_cinco_fallos_y_se_desbloquea_con_el_tiempo(): void
    {
        $email = $this->emailOf($this->createUser());

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES_PER_EMAIL; ++$i) {
            $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'incorrecta-123456']), 401, 'invalid_credentials');
            $this->clock->advance(10);
        }

        // Bloqueado incluso con la contraseña correcta.
        $locked = $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertError($locked, 429, 'too_many_attempts');
        self::assertSame((string) (LoginThrottle::WINDOW_SECONDS - 50), $locked->getHeaderLine('Retry-After'));

        $this->clock->advance(LoginThrottle::WINDOW_SECONDS);

        self::assertSame(200, $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD])->getStatusCode());
    }

    #[Test]
    public function un_inicio_correcto_reinicia_el_contador_del_correo(): void
    {
        $email = $this->emailOf($this->createUser());

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES_PER_EMAIL - 1; ++$i) {
            $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'incorrecta-123456']);
        }
        $this->clock->advance(1);
        $this->loginAs($email);
        $this->clock->advance(1);
        $this->newBrowser();

        $response = $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'incorrecta-123456']);

        $this->assertError($response, 401, 'invalid_credentials');
    }

    #[Test]
    public function bloquea_la_ip_tras_demasiados_fallos_con_distintos_correos(): void
    {
        for ($i = 0; $i < LoginThrottle::MAX_FAILURES_PER_IP; ++$i) {
            $this->request('POST', '/api/v1/auth/login', ['email' => "rociado{$i}@leviair.test", 'password' => 'incorrecta-123456']);
        }

        $email = $this->emailOf($this->createUser());
        $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]), 429, 'too_many_attempts');

        // Desde otra IP sí se puede.
        $this->clientIp = '198.51.100.7';
        self::assertSame(200, $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD])->getStatusCode());
    }
}
