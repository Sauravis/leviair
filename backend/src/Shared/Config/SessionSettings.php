<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

/**
 * Parámetros de la cookie de sesión, validados al arrancar.
 *
 * - Producción: cookie obligatoriamente "__Host-…" con Secure (HTTPS).
 * - Desarrollo y pruebas: cookie diferenciada sin prefijo, porque el entorno
 *   local se sirve por HTTP y los navegadores rechazan "__Host-" sin Secure.
 *
 * La gestión de la sesión en sí (inicio, regeneración, session_version)
 * se implementa en la fase 1. Ver docs/adr/0002-autenticacion-con-sesiones-php.md.
 */
final readonly class SessionSettings
{
    public const string HOST_PREFIX = '__Host-';
    public const string PRODUCTION_COOKIE_NAME = '__Host-leviair_sid';
    public const string DEVELOPMENT_COOKIE_NAME = 'leviair_dev_sid';

    public function __construct(
        public AppEnvironment $environment,
        public string $cookieName,
        public bool $secure,
        public string $sameSite,
        public int $idleTimeoutSeconds,
        public int $absoluteTimeoutSeconds,
    ) {
        $this->validate();
    }

    public static function fromEnv(AppEnvironment $environment): self
    {
        $isProduction = $environment->isProduction();

        return new self(
            environment: $environment,
            cookieName: Env::string(
                'SESSION_COOKIE_NAME',
                $isProduction ? self::PRODUCTION_COOKIE_NAME : self::DEVELOPMENT_COOKIE_NAME,
            ),
            secure: Env::bool('SESSION_COOKIE_SECURE', $isProduction),
            sameSite: Env::string('SESSION_COOKIE_SAMESITE', 'Lax'),
            idleTimeoutSeconds: Env::int('SESSION_IDLE_TIMEOUT', 1800),
            absoluteTimeoutSeconds: Env::int('SESSION_ABSOLUTE_TIMEOUT', 36000),
        );
    }

    public function usesHostPrefix(): bool
    {
        return str_starts_with($this->cookieName, self::HOST_PREFIX);
    }

    private function validate(): void
    {
        if (preg_match('/^(__Host-)?[A-Za-z0-9_]{3,64}$/', $this->cookieName) !== 1) {
            throw InvalidConfiguration::invalid('SESSION_COOKIE_NAME', 'solo letras, números y guion bajo (3-64)');
        }

        if (!in_array($this->sameSite, ['Lax', 'Strict'], true)) {
            throw InvalidConfiguration::invalid('SESSION_COOKIE_SAMESITE', 'valores permitidos: Lax, Strict');
        }

        if ($this->usesHostPrefix() && !$this->secure) {
            throw InvalidConfiguration::invalid('SESSION_COOKIE_SECURE', 'el prefijo __Host- exige Secure=true (HTTPS)');
        }

        if ($this->environment->isProduction()) {
            if (!$this->usesHostPrefix()) {
                throw InvalidConfiguration::invalid('SESSION_COOKIE_NAME', 'en producción debe usar el prefijo __Host-');
            }

            if (!$this->secure) {
                throw InvalidConfiguration::invalid('SESSION_COOKIE_SECURE', 'en producción debe ser true');
            }
        }

        if ($this->idleTimeoutSeconds < 60) {
            throw InvalidConfiguration::invalid('SESSION_IDLE_TIMEOUT', 'mínimo 60 segundos');
        }

        if ($this->absoluteTimeoutSeconds < $this->idleTimeoutSeconds) {
            throw InvalidConfiguration::invalid('SESSION_ABSOLUTE_TIMEOUT', 'no puede ser menor que SESSION_IDLE_TIMEOUT');
        }
    }
}
