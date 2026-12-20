# Fase 1 · Autenticación y usuarios

- **Versión:** 0.2.0
- **Estado:** completada. [PR #4](https://github.com/Sauravis/leviair/pull/4) integrada en `main` y etiqueta `v0.2.0`.
- **Decisiones:** [ADR 0005](../adr/0005-seguridad-de-autenticacion-y-autorizacion.md) (y [ADR 0002](../adr/0002-autenticacion-con-sesiones-php.md)).

## Alcance

| Incluido | Excluido (fases posteriores) |
|---|---|
| Inicio y cierre de sesión con sesión de servidor y cookie `HttpOnly` | Tickets y portal de autoservicio (fase 2) |
| Caducidad por inactividad (30 min) y absoluta (10 h); revocación con `session_version` | Asignación, SLA, worker y notificaciones (fase 3) |
| CSRF (token sincronizador), JSON obligatorio y comprobación de `Origin` | Inventario de activos (fase 4) |
| Límite de intentos: 5 por correo y 20 por IP en 15 minutos | Visor de auditoría (fase 5; el registro ya se guarda) |
| Cambio de contraseña propia y recuperación por correo (Mailpit en desarrollo) | Dashboard, informes y búsqueda global (fase 6) |
| Cuatro roles (Usuario, Técnico, Supervisor y Administrador) con permisos en base de datos | Limpieza periódica de `login_attempts` y `password_resets` (con el worker, fase 3) |
| Rutas de la API y de la SPA protegidas por permisos | Autenticación de doble factor o SSO |
| Gestión de usuarios: búsqueda con filtros, alta, edición, fijar contraseña y cerrar sesiones | |
| Departamentos y grupos de soporte (CRUD) | |
| Auditoría de acciones sensibles en `audit_logs` | |
| Comandos `app:create-admin` y `app:demo-reset` | |
| Pruebas de backend, frontend y extremo a extremo (Playwright) | |

## Roles y permisos

| Permiso | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| Iniciar sesión, «Mi cuenta» y cambiar la contraseña propia | ✓ | ✓ | ✓ | ✓ |
| `users.view`: consultar usuarios, departamentos y grupos | | | ✓ | ✓ |
| `users.manage`: crear y editar usuarios, fijar contraseñas y cerrar sesiones | | | | ✓ |
| `departments.manage`: gestionar departamentos | | | | ✓ |
| `groups.manage`: gestionar grupos de soporte | | | | ✓ |

Usuario y Técnico tienen hoy el mismo acceso. Se diferenciarán en la fase 2, cuando aparezcan los tickets: el usuario los abre desde el portal y el técnico los atiende. Solo el personal de soporte (Técnico, Supervisor y Administrador) puede pertenecer a grupos.

## API

| Método y ruta | Permiso |
|---|---|
| `POST /auth/login`, `POST /auth/password/forgot`, `POST /auth/password/reset` | Público |
| `GET /auth/me`, `POST /auth/logout`, `PUT /auth/password` | Sesión |
| `GET /roles`, `GET /users`, `GET /users/{id}` | `users.view` |
| `POST /users`, `PATCH /users/{id}`, `PUT /users/{id}/password`, `POST /users/{id}/sessions/revoke` | `users.manage` |
| `GET /departments` · `POST`, `PATCH` y `DELETE` | `users.view` o `departments.manage` · `departments.manage` |
| `GET /support-groups` · `POST`, `PATCH` y `DELETE` | `users.view` o `groups.manage` · `groups.manage` |

Detalle completo en [openapi.yaml](../api/openapi.yaml).

## Modelo de datos (migraciones)

- `roles`, `permissions`, `role_permission`: roles y permisos con sus datos iniciales.
- `departments`, `support_groups`, `users`, `support_group_user`.
- `login_attempts`, `password_resets` (solo el hash del token), `audit_logs`.

## Cómo comprobarlo a mano

```bash
docker compose up -d --build --wait
docker compose exec php composer migrate
docker compose exec -T php php bin/console app:demo-reset --force
```

Cuentas de demostración (contraseña `Leviair.Demo.2026`): `admin@`, `supervisor@`, `tecnico@` y `usuario@leviair.local`.

1. http://localhost:8080 → redirige a «Inicia sesión».
2. Entra como `usuario@leviair.local` → solo ve «Inicio» y «Mi cuenta». Si abre http://localhost:8080/usuarios, ve «Acceso denegado».
3. Entra como `supervisor@` → ve «Usuarios» en modo lectura, sin «Nuevo usuario».
4. Entra como `admin@` → crea un técnico con grupos, edítalo y desactívalo. Prueba también «Departamentos» y «Grupos de soporte», y eliminar un grupo con miembros (no se permite).
5. En otra ventana privada, entra con el técnico creado y, desde el administrador, pulsa «Cerrar todas sus sesiones». En la siguiente acción, el técnico vuelve al login.
6. Cierra la sesión, pulsa «¿Has olvidado tu contraseña?» y abre el enlace del correo en http://localhost:8025.
7. Falla la contraseña 5 veces con la misma cuenta → mensaje de demasiados intentos (`429`).

Para crear el primer administrador en un entorno sin datos de demostración:

```bash
docker compose exec php php bin/console app:create-admin --name="Nombre" --email=admin@empresa.com
```

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 112 pruebas, 1303 aserciones | ✅ |
| Cobertura de líneas del backend (`src/`) | 88,9 % (servicios, dominio y middleware de seguridad ≈ 95–100 %) | ✅ |
| PHPStan nivel 8 y PHP-CS-Fixer | 0 errores | ✅ |
| Frontend: Vitest 5 + MSW | 52 pruebas | ✅ |
| TypeScript estricto, ESLint y build de producción | Correcto | ✅ |
| Extremo a extremo: Playwright (Chromium) contra Docker | 6 escenarios | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Qué cubren las pruebas de API:
- inicio de sesión: correcto, incorrecto, cuenta inactiva, límite por correo e IP y reinicio del contador;
- sesión: cookie con sus atributos, regeneración del identificador, caducidad por inactividad y absoluta, revocación por `session_version`, CSRF y `Origin`;
- contraseñas: política, cambio propio que conserva la sesión actual y cierra las demás, y recuperación (token de un solo uso, caducidad y límite);
- la matriz completa rol × endpoint;
- reglas de usuarios (último administrador, acciones sobre uno mismo, grupos y rol Usuario), departamentos y grupos, y auditoría.

Escenarios extremo a extremo:
- inicio de sesión, persistencia tras recargar, atributos de la cookie y cierre de sesión;
- credenciales incorrectas;
- vuelta a la página pedida tras el login;
- un usuario final sin acceso a usuarios (interfaz y API);
- un supervisor en modo lectura;
- un administrador da de alta un técnico, el técnico entra y, al desactivarlo, su sesión deja de ser válida.

## Limitaciones conocidas

- La IP del límite de intentos es `REMOTE_ADDR`. Detrás de un balanceador habrá que configurar las IP de confianza (fase 7).
- `login_attempts` y `password_resets` no se purgan todavía; se hará con el worker (fase 3).
- El correo se envía de forma síncrona. Si el servidor SMTP falla, la solicitud de recuperación sigue respondiendo `202` y el error queda en el log. Además, el tiempo de respuesta de `/auth/password/forgot` es algo mayor cuando el correo existe (se envía el mensaje), lo que permitiría a alguien medir tiempos para averiguar qué correos están dados de alta. El cuerpo y el código de la respuesta son idénticos. **Actualización (fase 3):** el envío pasa por la cola del worker; la petición ya no espera al SMTP y la diferencia de tiempo se reduce a una inserción en la base de datos.
- Si una sesión caduca mientras la SPA está abierta, el aviso aparece en la siguiente petición a la API, no en el momento exacto en que caduca.
