<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Auth;

use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class PasswordTest extends ApiTestCase
{
    private const string NEW_PASSWORD = 'Otra.Contrasena.Nueva.9';

    #[Test]
    public function cambia_la_propia_contrasena_y_cierra_las_demas_sesiones(): void
    {
        $email = $this->emailOf($this->createUser());

        $this->loginAs($email);
        $otherDevice = $this->browser();
        $this->newBrowser();
        $this->loginAs($email);
        $oldCookie = $this->sessionCookie();

        $response = $this->request('PUT', '/api/v1/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => self::NEW_PASSWORD]);

        self::assertSame(204, $response->getStatusCode());
        // La sesión actual sigue viva, con un identificador nuevo.
        self::assertNotSame($oldCookie, $this->sessionCookie());
        self::assertSame(200, $this->request('GET', '/api/v1/auth/me')->getStatusCode());
        // La del otro dispositivo queda revocada.
        $this->useBrowser($otherDevice);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
        // La contraseña nueva funciona.
        $this->newBrowser();
        $this->loginAs($email, self::NEW_PASSWORD);
        self::assertCount(1, $this->auditEntries('auth.password_changed'));
    }

    #[Test]
    public function exige_la_contrasena_actual_correcta(): void
    {
        $this->actingAs('user');

        $response = $this->request('PUT', '/api/v1/auth/password', ['currentPassword' => 'no-es-la-mia-123', 'newPassword' => self::NEW_PASSWORD]);

        $this->assertFieldError($response, 'currentPassword');
    }

    #[Test]
    public function aplica_la_politica_de_contrasenas(): void
    {
        $this->actingAs('user');

        $this->assertFieldError($this->request('PUT', '/api/v1/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'corta']), 'newPassword');
        $this->assertFieldError($this->request('PUT', '/api/v1/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => self::PASSWORD]), 'newPassword');
    }

    #[Test]
    public function recuperacion_completa_por_correo(): void
    {
        $email = $this->emailOf($this->createUser());
        $this->loginAs($email);
        $openSession = $this->browser();
        $this->newBrowser();

        $response = $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email]);

        self::assertSame(202, $response->getStatusCode());
        self::assertCount(1, $this->mailer->sent);
        self::assertSame($email, $this->mailer->sent[0]['to']);
        $token = $this->tokenFrom($this->mailer->sent[0]['body']);

        // El token no se guarda en claro.
        $statement = $this->pdo->query('SELECT token_hash FROM password_resets');
        self::assertNotFalse($statement);
        $stored = $statement->fetchColumn();
        self::assertSame(hash('sha256', $token), $stored);

        $reset = $this->request('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertSame(204, $reset->getStatusCode());

        $this->loginAs($email, self::NEW_PASSWORD);
        // Las sesiones abiertas antes del cambio quedan revocadas.
        $this->useBrowser($openSession);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
        // El token es de un solo uso.
        $this->newBrowser();
        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'Una.Tercera.Clave.77']), 422, 'invalid_reset_token');
    }

    #[Test]
    public function la_respuesta_es_identica_para_correos_inexistentes(): void
    {
        $existing = $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $this->emailOf($this->createUser())]);
        $unknown = $this->request('POST', '/api/v1/auth/password/forgot', ['email' => 'nadie@leviair.test']);

        self::assertSame(202, $unknown->getStatusCode());
        self::assertSame((string) $existing->getBody(), (string) $unknown->getBody());
        self::assertCount(1, $this->mailer->sent);
    }

    #[Test]
    public function no_envia_correo_a_usuarios_desactivados(): void
    {
        $response = $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $this->emailOf($this->createUser('user', ['active' => false]))]);

        self::assertSame(202, $response->getStatusCode());
        self::assertCount(0, $this->mailer->sent);
    }

    #[Test]
    public function limita_las_solicitudes_de_recuperacion(): void
    {
        $email = $this->emailOf($this->createUser());

        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(202, $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email])->getStatusCode());
        }

        self::assertCount(3, $this->mailer->sent);
    }

    #[Test]
    public function el_enlace_caduca_a_los_60_minutos(): void
    {
        $email = $this->emailOf($this->createUser());
        $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email]);

        $this->clock->advance(3601);

        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => $this->tokenFrom($this->mailer->sent[0]['body']), 'password' => self::NEW_PASSWORD]), 422, 'invalid_reset_token');
    }

    #[Test]
    public function rechaza_tokens_con_formato_incorrecto(): void
    {
        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => 'abc', 'password' => self::NEW_PASSWORD]), 422, 'invalid_reset_token');
    }

    private function tokenFrom(string $body): string
    {
        if (preg_match('#/restablecer-contrasena\?token=([a-f0-9]{64})#', $body, $matches) !== 1) {
            self::fail('El correo no contiene un enlace de recuperación.');
        }

        return $matches[1];
    }
}
