<?php

declare(strict_types=1);

namespace Leviair\Shared\Session;

use Leviair\Shared\Config\SessionSettings;
use RuntimeException;

/**
 * Sesión del servidor sobre el motor nativo de PHP (archivos en el volumen
 * php_sessions, modo estricto, bloqueo y recolección de basura de PHP).
 *
 * La cookie NO la emite PHP (use_cookies=0): la gestiona la aplicación sobre la
 * respuesta PSR-7, con los atributos de SessionSettings. Así se puede probar en
 * proceso y la configuración de la cookie está en un único sitio.
 *
 * Solo existe sesión para usuarios autenticados: las peticiones anónimas no
 * crean archivos de sesión.
 */
final class SessionManager
{
    private const string ID_PATTERN = '/^[a-zA-Z0-9,-]{22,256}$/';

    private bool $active = false;
    private ?string $incomingId = null;
    private ?string $currentId = null;
    private bool $clearCookie = false;

    public function __construct(private readonly SessionSettings $settings) {}

    /**
     * Retoma la sesión indicada por la cookie, si existe y contiene un usuario.
     */
    public function resume(?string $cookieId): void
    {
        if ($cookieId === null || $cookieId === '') {
            return;
        }

        $this->incomingId = $cookieId;

        if (preg_match(self::ID_PATTERN, $cookieId) !== 1) {
            $this->clearCookie = true;

            return;
        }

        $this->open($cookieId);

        // Con use_strict_mode PHP rechaza identificadores que no existen y genera
        // uno nuevo; una sesión sin usuario tampoco nos sirve. En ambos casos se
        // elimina y se pide al navegador que borre la cookie.
        if ($this->currentId !== $cookieId || !isset($_SESSION['user_id'])) {
            $this->destroy();
        }
    }

    /**
     * Inicia una sesión nueva con un identificador nuevo (inicio de sesión).
     * Descarta cualquier sesión anterior para evitar la fijación de sesión.
     */
    public function startNew(): void
    {
        if ($this->active) {
            $this->destroy();
        }

        $this->open(null);
        $this->clearCookie = false;
    }

    /**
     * Cambia el identificador conservando los datos (p. ej. tras cambiar la contraseña).
     */
    public function regenerate(): void
    {
        $this->assertActive();

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo regenerar el identificador de sesión.');
        }

        $this->currentId = session_id() ?: null;
    }

    public function destroy(): void
    {
        if ($this->active) {
            $_SESSION = [];
            session_destroy();
        }

        $this->active = false;
        $this->currentId = null;
        $this->clearCookie = $this->incomingId !== null;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function get(string $key): mixed
    {
        return $this->active ? ($_SESSION[$key] ?? null) : null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->assertActive();
        $_SESSION[$key] = $value;
    }

    /**
     * Guarda la sesión y devuelve la cabecera Set-Cookie que hay que enviar, si procede.
     */
    public function commit(): ?string
    {
        $header = null;

        if ($this->active) {
            if ($this->currentId !== null && $this->currentId !== $this->incomingId) {
                $header = $this->cookie($this->currentId);
            }

            session_write_close();
            $_SESSION = [];
            $this->active = false;
        } elseif ($this->clearCookie) {
            $header = $this->expiredCookie();
        }

        return $header;
    }

    public function cookieName(): string
    {
        return $this->settings->cookieName;
    }

    private function open(?string $id): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        session_id($id ?? session_create_id() ?: '');

        $started = session_start([
            'name' => $this->settings->cookieName,
            'use_cookies' => 0,
            'use_strict_mode' => 1,
            'cache_limiter' => '',
            'gc_maxlifetime' => $this->settings->absoluteTimeoutSeconds,
        ]);

        if (!$started) {
            throw new RuntimeException('No se pudo iniciar la sesión.');
        }

        $this->active = true;
        $this->currentId = session_id() ?: null;
    }

    private function assertActive(): void
    {
        if (!$this->active) {
            throw new RuntimeException('No hay ninguna sesión activa.');
        }
    }

    private function cookie(string $id): string
    {
        return sprintf('%s=%s; Path=/; HttpOnly; SameSite=%s%s', $this->settings->cookieName, $id, $this->settings->sameSite, $this->settings->secure ? '; Secure' : '');
    }

    private function expiredCookie(): string
    {
        return sprintf(
            '%s=; Path=/; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; HttpOnly; SameSite=%s%s',
            $this->settings->cookieName,
            $this->settings->sameSite,
            $this->settings->secure ? '; Secure' : '',
        );
    }
}
