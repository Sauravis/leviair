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
        // El correo se encola en la petición y lo envía el worker.
        self::assertCount(0, $this->mailer->sent);
        $this->runWorker();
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
        $this->runWorker();
        self::assertCount(1, $this->mailer->sent);
    }

    #[Test]
    public function no_envia_correo_a_usuarios_desactivados(): void
    {
        $response = $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $this->emailOf($this->createUser('user', ['active' => false]))]);

        self::assertSame(202, $response->getStatusCode());
        $this->runWorker();
        self::assertCount(0, $this->mailer->sent);
    }

    #[Test]
    public function limita_las_solicitudes_de_recuperacion(): void
    {
        $email = $this->emailOf($this->createUser());

        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(202, $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email])->getStatusCode());
        }

        $this->runWorker();
        self::assertCount(3, $this->mailer->sent);
    }

    #[Test]
    public function el_enlace_caduca_a_los_60_minutos(): void
    {
        $email = $this->emailOf($this->createUser());
        $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email]);
        $this->runWorker();

        $this->clock->advance(3601);

        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => $this->tokenFrom($this->mailer->sent[0]['body']), 'password' => self::NEW_PASSWORD]), 422, 'invalid_reset_token');
    }

    #[Test]
    public function limita_los_intentos_de_adivinar_la_contrasena_actual(): void
    {
        $this->actingAs('user');
        // El contador por correo cuenta los fallos posteriores al último inicio correcto.
        $this->clock->advance(1);

        for ($i = 0; $i < 5; ++$i) {
            $this->assertFieldError($this->request('PUT', '/api/v1/auth/password', ['currentPassword' => "no-es-la-mia-{$i}", 'newPassword' => self::NEW_PASSWORD]), 'currentPassword');
        }

        // Bloqueado incluso con la contraseña correcta.
        $this->assertError($this->request('PUT', '/api/v1/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => self::NEW_PASSWORD]), 429, 'too_many_attempts');
    }

    #[Test]
    public function cambiar_la_propia_contrasena_anula_los_enlaces_pendientes(): void
    {
        $email = $this->emailOf($this->createUser());
        $token = $this->requestResetToken($email);

        $this->loginAs($email);
        self::assertSame(204, $this->request('PUT', '/api/v1/auth/password', ['currentPassword' => self::PASSWORD, 'newPassword' => self::NEW_PASSWORD])->getStatusCode());

        $this->newBrowser();
        $this->assertResetTokenRejected($token);
    }

    #[Test]
    public function la_contrasena_fijada_por_un_administrador_anula_los_enlaces_pendientes(): void
    {
        $userId = $this->createUser();
        $token = $this->requestResetToken($this->emailOf($userId));

        $this->actingAs('admin');
        self::assertSame(204, $this->request('PUT', "/api/v1/users/{$userId}/password", ['password' => self::NEW_PASSWORD])->getStatusCode());

        $this->newBrowser();
        $this->assertResetTokenRejected($token);
    }

    #[Test]
    public function cambiar_el_correo_o_desactivar_la_cuenta_anula_los_enlaces_pendientes(): void
    {
        $renamed = $this->createUser();
        $renamedToken = $this->requestResetToken($this->emailOf($renamed));
        $deactivated = $this->createUser();
        $deactivatedToken = $this->requestResetToken($this->emailOf($deactivated));

        $this->actingAs('admin');
        self::assertSame(200, $this->request('PATCH', "/api/v1/users/{$renamed}", ['email' => 'nuevo-correo@leviair.test'])->getStatusCode());
        self::assertSame(200, $this->request('PATCH', "/api/v1/users/{$deactivated}", ['isActive' => false])->getStatusCode());
        // Al reactivarla, el enlace antiguo no revive.
        self::assertSame(200, $this->request('PATCH', "/api/v1/users/{$deactivated}", ['isActive' => true])->getStatusCode());

        $this->newBrowser();
        $this->assertResetTokenRejected($renamedToken);
        $this->assertResetTokenRejected($deactivatedToken);
    }

    #[Test]
    public function editar_otros_datos_no_anula_los_enlaces_pendientes(): void
    {
        $userId = $this->createUser();
        $token = $this->requestResetToken($this->emailOf($userId));

        $this->actingAs('admin');
        self::assertSame(200, $this->request('PATCH', "/api/v1/users/{$userId}", ['name' => 'Nombre Cambiado', 'email' => $this->emailOf($userId)])->getStatusCode());

        $this->newBrowser();
        self::assertSame(204, $this->request('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])->getStatusCode());
    }

    #[Test]
    public function rechaza_tokens_con_formato_incorrecto(): void
    {
        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => 'abc', 'password' => self::NEW_PASSWORD]), 422, 'invalid_reset_token');
    }

    private function requestResetToken(string $email): string
    {
        $sent = count($this->mailer->sent);
        self::assertSame(202, $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $email])->getStatusCode());
        $this->runWorker();
        self::assertCount($sent + 1, $this->mailer->sent);

        return $this->tokenFrom($this->mailer->sent[$sent]['body']);
    }

    private function assertResetTokenRejected(string $token): void
    {
        $this->assertError($this->request('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'Una.Clave.Distinta.42']), 422, 'invalid_reset_token');
    }

    private function tokenFrom(string $body): string
    {
        if (preg_match('#/restablecer-contrasena\?token=([a-f0-9]{64})#', $body, $matches) !== 1) {
            self::fail('El correo no contiene un enlace de recuperación.');
        }

        return $matches[1];
    }
}
