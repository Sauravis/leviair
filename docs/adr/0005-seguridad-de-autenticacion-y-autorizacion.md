# ADR 0005 · Implementación de la autenticación y la autorización

- **Estado:** aceptada
- **Fecha:** 2026-12-20
- **Relacionada con:** [ADR 0002](0002-autenticacion-con-sesiones-php.md) (sesiones PHP en lugar de JWT)

## Contexto

En la fase 1 se implementan el inicio de sesión, la gestión de usuarios y los cuatro roles. El ADR 0002 fijó el modelo: sesión de servidor, cookie `HttpOnly` y token CSRF. Faltaba decidir cómo encajarlo en una aplicación PSR-7 (Slim 4), cómo proteger los formularios públicos frente a fuerza bruta y cómo validar la entrada sin añadir dependencias innecesarias.

## Decisiones

### 1. La cookie de sesión la emite la aplicación, no PHP

- `session_start()` se llama con `use_cookies=0` y `use_strict_mode=1`. PHP guarda los datos en el volumen `php_sessions`, pero **no envía cabeceras**.
- `SessionMiddleware` (la capa más externa) lee el identificador de la cookie, reanuda la sesión y, al terminar, añade `Set-Cookie` a la respuesta PSR-7 con `Path=/; HttpOnly; SameSite=Lax` (y `Secure` en producción). Para eliminarla usa `Max-Age=0`.
- Así las pruebas de API pueden ejecutar Slim en proceso con un «navegador» simulado (tarro de cookies), y no se mezclan las cabeceras globales de PHP con las de PSR-7.
- El identificador se regenera al iniciar sesión y al cambiar la contraseña, lo que evita la fijación de sesión.

### 2. Sesión válida en cada petición

`AuthenticateMiddleware` comprueba en cada petición autenticada:

1. la caducidad absoluta (`SESSION_ABSOLUTE_TIMEOUT`, 10 h) y la de inactividad (`SESSION_IDLE_TIMEOUT`, 30 min);
2. que el usuario existe, está activo y que `users.session_version` coincide con el de la sesión.

Si algo falla, destruye la sesión y responde `401 session_expired`. Se incrementa `session_version` al cambiar o restablecer la contraseña, al cambiar el rol, al desactivar la cuenta, cuando un administrador fija la contraseña y con «cerrar todas sus sesiones». La revocación es inmediata y no necesita Redis.

### 3. CSRF y origen

- **Token sincronizador** de 256 bits guardado en la sesión. Se entrega en `/auth/login` y `/auth/me`, la SPA lo guarda solo en memoria y lo envía en `X-CSRF-Token`. `CsrfMiddleware` lo exige en `POST`, `PUT`, `PATCH` y `DELETE` autenticados y lo compara con `hash_equals`.
- **Defensa en profundidad** con `RequestGuardMiddleware`, que actúa en todas las rutas, también en las públicas:
  - en `POST`, `PUT` y `PATCH` exige `Content-Type: application/json` (si no, `415`). Un formulario HTML de otro sitio no puede enviar JSON sin una petición *preflight* CORS, que la API no autoriza;
  - si llega la cabecera `Origin`, debe coincidir con el host de la petición (si no, `403 cross_origin_forbidden`).
- El `SameSite=Lax` de la cookie completa la protección.

### 4. Contraseñas

- Hash **Argon2id** con los parámetros por defecto de PHP, con rehash transparente al iniciar sesión si cambian. En las pruebas se usan parámetros mínimos por velocidad.
- Política: entre 12 y 128 caracteres, distinta del correo y con al menos 4 caracteres diferentes. Se sigue NIST SP 800-63B: longitud en lugar de reglas de composición. La misma longitud se valida en el cliente.
- Si la cuenta no existe, se ejecuta una verificación ficticia para que el tiempo de respuesta no revele qué correos están registrados. Los mensajes de error son idénticos para «no existe», «contraseña incorrecta» e «inactiva».

### 5. Límite de intentos (tabla `login_attempts`)

- Máximo **5 fallos por correo** y **20 por IP** en una ventana de 15 minutos. Al superarlo, `429 too_many_attempts` con `Retry-After`. Un inicio correcto reinicia el contador del correo. Los fallos al introducir la contraseña actual en «Mi cuenta» cuentan igual que los del login, para que una sesión robada no permita adivinarla sin límite.
- Se guarda en MySQL, sin Redis: el volumen es pequeño y basta con un índice por `(email, created_at)` y `(ip, created_at)`. Si se incorpora Redis, solo cambia `LoginThrottle`.
- La IP es `REMOTE_ADDR`. Nginx es el único punto de entrada, así que no se confía en `X-Forwarded-For`. En producción, detrás de un balanceador, habrá que configurar las IP de confianza (fase 7).

### 6. Recuperación de contraseña

- El token tiene 256 bits aleatorios. En la base de datos solo se guarda su **SHA-256**. Es válido 60 minutos, se usa una sola vez y se admiten como máximo 3 solicitudes por cuenta cada 15 minutos.
- `POST /auth/password/forgot` responde siempre `202` con el mismo mensaje, para no revelar si el correo existe.
- El token se reclama con un `UPDATE … WHERE used_at IS NULL` atómico: dos peticiones simultáneas con el mismo token no pueden usarlo ambas.
- Al restablecerla se invalidan el token, los demás tokens pendientes y todas las sesiones del usuario.
- Los tokens pendientes también se anulan cuando la contraseña cambia por otra vía (cambio propio o fijada por un administrador), cuando cambia el correo de la cuenta y cuando se desactiva.
- El correo se envía con `symfony/mailer` a través de la interfaz `Mailer`: Mailpit en desarrollo e `InMemoryMailer` en las pruebas. En la fase 3 el envío pasará al worker.

### 7. Autorización por permisos

- Tablas `roles`, `permissions` y `role_permission`. El código **solo comprueba permisos** (`RequirePermission::anyOf(...)` en las rutas y `can()` en la SPA), nunca nombres de rol. Así, añadir un rol o cambiar sus permisos no exige tocar código.
- La SPA oculta lo que no se puede usar, pero eso es solo comodidad: la API vuelve a comprobarlo en cada petición, y las pruebas de API recorren la matriz rol × endpoint.
- Hay reglas de negocio que protegen la administración: debe quedar al menos un administrador activo (se comprueba dentro de la transacción con `SELECT … FOR UPDATE`, sin carreras entre peticiones simultáneas); nadie puede cambiar su propio rol ni desactivarse; y las acciones de seguridad sobre la propia cuenta van por «Mi cuenta».

### 8. Validación de entrada con un componente propio (`Shared\Http\Input`)

Es una clase pequeña con métodos tipados (`string`, `email`, `int`, `bool`, `oneOf`, `intList`) que acumula errores por campo y lanza `422` con `details.fields`. Se ha preferido a `respect/validation` o `symfony/validator` porque cubre todo lo necesario en unas 150 líneas probadas, devuelve directamente tipos que PHPStan entiende y no añade una dependencia con su propia curva de aprendizaje. Si las necesidades crecen (por ejemplo, adjuntos en la fase 2), se revisará esta decisión.

### 9. Auditoría

Las acciones sensibles (inicio y cierre de sesión, cambios de usuarios, contraseñas, sesiones revocadas, departamentos y grupos; los intentos fallidos quedan en `login_attempts`) se registran en `audit_logs` con el autor, la IP, el agente de usuario y los valores anterior y nuevo, **sin hashes ni tokens**. El visor llegará en la fase 5.

> **Actualización (fase 5):** los inicios de sesión fallidos y los bloqueos también se auditan, el registro está protegido frente a la cuenta de la aplicación y tiene visor para la administración. Ver [ADR 0009](0009-auditoria-protegida.md).

## Alternativas descartadas

- **Dejar que PHP envíe la cookie** (`session_start()` estándar): mezcla cabeceras globales con PSR-7 y complica las pruebas en proceso.
- **Doble envío de cookie CSRF** (cookie legible por JS): obliga a una cookie no `HttpOnly`. El token sincronizador es más simple con sesiones de servidor.
- **Límite de intentos en Redis o con bloqueo de cuenta permanente:** Redis aún no está, y el bloqueo permanente permitiría a un atacante bloquear cuentas ajenas.
- **Librerías de validación:** ver el punto 8.

## Consecuencias

- Cada petición autenticada hace una consulta por clave primaria a `users` (se acepta a cambio de la revocación inmediata) y cada inicio de sesión unas pocas consultas a `login_attempts`.
- `login_attempts` y `password_resets` crecen con el tiempo. La limpieza periódica la hace el worker desde la fase 3 ([ADR 0007](0007-cola-worker-y-sla.md)).
- La SPA debe pedir `/auth/me` al cargar para recuperar el token CSRF, porque no persiste en el almacenamiento del navegador.
