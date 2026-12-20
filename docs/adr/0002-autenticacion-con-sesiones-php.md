# ADR 0002 · Autenticación con sesiones PHP en lugar de JWT

- **Estado:** aceptada e implementada en la fase 1 (detalles en [ADR 0005](0005-seguridad-de-autenticacion-y-autorizacion.md))
- **Fecha:** 2026-12-20

## Contexto

La SPA y la API comparten origen gracias a Nginx. Solo hay un cliente (la SPA), sin aplicaciones móviles ni integraciones de terceros. JWT obligaría a gestionar el almacenamiento seguro en el navegador, la rotación de tokens de refresco y la revocación, sin ofrecer ninguna ventaja real en este escenario.

## Decisión

Sesiones PHP de servidor con una cookie `HttpOnly`, `Secure` (en producción) y `SameSite=Lax`, más un token CSRF.

### Cookie: producción frente a desarrollo

| Entorno | Nombre | Secure | Transporte |
|---|---|---|---|
| Producción | `__Host-leviair_sid` | Obligatorio | HTTPS |
| Desarrollo | `leviair_dev_sid` | No | HTTP en `localhost:8080` |
| Pruebas | `leviair_test_sid` | No | En proceso (PSR-7) |

- El prefijo `__Host-` exige `Secure`, `Path=/` y que no haya atributo `Domain`. Los navegadores lo rechazan sin HTTPS, así que en desarrollo se usa una **cookie diferenciada sin prefijo**. Se ha preferido esto a montar HTTPS local (mkcert o certificados autofirmados) porque es más simple, no requiere instalar una CA en cada equipo y mantiene estable Playwright.
- `SessionSettings` valida al arrancar, y la aplicación **no arranca** si:
  - en producción el nombre no empieza por `__Host-` o `Secure` es `false`;
  - en cualquier entorno se usa `__Host-` sin `Secure`;
  - `SameSite` no es `Lax` o `Strict`, o los tiempos de caducidad son incoherentes.
- Estas reglas tienen pruebas unitarias (`tests/Unit/Shared/Config/SessionSettingsTest.php`).

### Persistencia de las sesiones

- `session.save_handler=files` en `/var/lib/php/sessions`, montado sobre el **volumen Docker `php_sessions`**. Las sesiones sobreviven a reinicios y a recreaciones del contenedor; se ha verificado en la fase 0.
- El directorio pertenece a `www-data` con permisos `0700`.
- `session.use_strict_mode=1`, `use_only_cookies=1`, `use_trans_sid=0` y `cookie_httponly=1` en `php.ini`.
- `session.gc_maxlifetime=36000` (10 h, la caducidad absoluta).
- No se configuran `session.sid_length` ni `sid_bits_per_character`, porque están obsoletos en PHP 8.4. Los valores por defecto dan 128 bits de entropía.
- Cuando se incorpore Redis bastará con cambiar `session.save_handler` y `save_path`, sin tocar el código.

### Comprobación de `session_version` en cada petición

1. La tabla `users` tiene la columna `session_version INT UNSIGNED NOT NULL DEFAULT 1`.
2. En el login se crea una sesión con identificador nuevo y se guardan en la sesión `user_id`, `session_version`, `created_at`, `last_activity_at` y `csrf_token`.
3. **En cada petición autenticada**, el middleware `AuthenticateMiddleware`:
   - comprueba la caducidad absoluta (`created_at`) y la de inactividad (`last_activity_at`);
   - lee `users.session_version` y `is_active` de la base de datos (una consulta por clave primaria, sin caché);
   - si la versión no coincide o el usuario está inactivo, destruye la sesión y responde `401`;
   - actualiza `last_activity_at`.
4. Se incrementa `session_version` al cambiar o restablecer la contraseña, al cambiar el rol, al desactivar el usuario, cuando un administrador fija la contraseña y al usar «cerrar todas las sesiones». Así se invalidan todas sus sesiones abiertas sin necesidad de Redis.
5. Hay pruebas de API para estos casos: sesión revocada tras cambiar la contraseña, usuario desactivado y caducidad por inactividad.

### CSRF

Token sincronizador guardado en la sesión, que se entrega en `GET /api/v1/auth/me` y se exige en la cabecera `X-CSRF-Token` para POST, PUT, PATCH y DELETE (comparado con `hash_equals`).

## Alternativas descartadas

- **JWT con token de refresco:** más complejo, la revocación es difícil y no aporta nada con un único cliente en el mismo origen.
- **HTTPS local con mkcert:** obliga a instalar una CA en cada equipo y en la CI, y complica Playwright.

## Consecuencias

- La API tiene estado, con sesión de servidor. Para escalar horizontalmente habrá que pasar las sesiones a Redis (está previsto).
- Hay una consulta ligera a la base de datos por petición autenticada para validar `session_version`. Se acepta a cambio de una revocación inmediata.
