# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto sigue [SemVer](https://semver.org/lang/es/).

## [0.3.0] - Sin publicar · Fase 2 (Tickets y portal)

### Añadido
- Tickets de dos tipos, incidencias (`INC-000042`) y solicitudes (`SOL-000042`), con título, descripción, categoría, prioridad, grupo, responsable y solicitante. El código se calcula a partir del tipo y el id.
- Portal de autoservicio: el usuario abre tickets y consulta solo los suyos. El personal puede abrirlos en nombre de otra persona.
- Visibilidad por ticket (`TicketPolicy`):
  - el solicitante ve los suyos sin notas internas;
  - el técnico, los de sus grupos y los que tiene asignados;
  - la supervisión, todos;
  - un ticket fuera de alcance responde `404`.
- Permisos por campo al editar: el solicitante solo cambia el título y la descripción mientras el ticket es nuevo, y solo la supervisión cambia el grupo.
- Flujo de estados con reglas por rol: nuevo, asignado, en curso, pendiente, resuelto, cerrado y reabierto. Resolver y reabrir exigen comentario. El solicitante cierra o reabre en los 7 días siguientes a la resolución.
- Asignación a miembros activos del grupo del ticket y botón «Asignármelo». Asignar o quitar el responsable actualiza el estado.
- Prioridades P1–P4 (P3 por defecto) y categorías con grupo por defecto (enrutamiento básico).
- Comentarios públicos y notas internas.
- Historial de cambios (`ticket_history`), mostrado junto a los comentarios en una única línea de tiempo.
- Auditoría de `ticket.*` y `category.*`.
- Adjuntos:
  - lista blanca de extensiones y comprobación del contenido con `finfo`;
  - 10 MiB por archivo y 20 por ticket;
  - guardados fuera de la raíz web con nombre aleatorio (`UPLOADS_PATH`);
  - descarga protegida con `Content-Disposition: attachment` y `nosniff`.
- Listado con búsqueda por código o título, filtros por estado, prioridad y tipo, vistas rápidas para el personal («Asignados a mí», «Sin asignar», «Mis solicitudes») y paginación; los filtros se reflejan en la URL. La API admite además filtros por categoría y grupo y orden por actualización, creación o prioridad.
- Administración de categorías (`categories.manage`).
- Nuevos permisos `tickets.create`, `tickets.handle`, `tickets.view_all` y `categories.manage`.
- `app:demo-reset` carga categorías y 4 tickets de ejemplo, y borra los adjuntos anteriores.
- Pruebas: 181 de backend (69 nuevas), 64 de frontend (12 nuevas) y 8 escenarios de Playwright (2 nuevos).
- Documentación: ADR 0006, fase 2 y OpenAPI 0.3.0.

### Cambiado
- `RequestGuardMiddleware` admite `multipart/form-data` únicamente en `POST /api/v1/tickets/{id}/attachments` (el token CSRF sigue siendo obligatorio).
- No se puede eliminar un grupo de soporte con tickets (`409 group_in_use`).
- La navegación muestra «Tickets» a todos los roles y «Categorías» al administrador.

## [0.2.0] - 2026-12-20 · Fase 1 (Autenticación y usuarios)

### Añadido
- Inicio y cierre de sesión con sesión de servidor: cookie `HttpOnly` y `SameSite=Lax` emitida por la aplicación, identificador regenerado y caducidad por inactividad (30 min) y absoluta (10 h).
- Revocación inmediata de sesiones con `users.session_version`, comprobado en cada petición. Se incrementa al cambiar la contraseña o el rol, al desactivar la cuenta y con «cerrar todas sus sesiones».
- Protección CSRF con token sincronizador (`X-CSRF-Token`), cuerpo JSON obligatorio (`415`) y comprobación de `Origin` (`403`).
- Límite de intentos de inicio de sesión: 5 por correo y 20 por IP en 15 minutos (`429` con `Retry-After`).
- Contraseñas con Argon2id y política de longitud (12–128). Cambio de la contraseña propia y recuperación por correo con token de un solo uso (60 min, guardado como hash).
- Cuatro roles (Usuario, Técnico, Supervisor y Administrador) y permisos en base de datos (`users.view`, `users.manage`, `departments.manage`, `groups.manage`), con rutas protegidas por permiso.
- API de usuarios (búsqueda con filtros y paginación, alta, edición parcial, fijar contraseña y cerrar sesiones), roles, departamentos y grupos de soporte. Reglas: último administrador, acciones sobre uno mismo y grupos solo para personal de soporte.
- Registro de auditoría (`audit_logs`) de las acciones sensibles.
- Envío de correo con `symfony/mailer` (Mailpit en desarrollo) y variables `APP_URL`, `MAILER_DSN` y `MAIL_FROM`.
- Comandos de consola `app:create-admin` y `app:demo-reset`.
- SPA:
  - pantallas de inicio de sesión, recuperación y restablecimiento de contraseña, y «Mi cuenta»;
  - navegación filtrada por permisos y guardas de ruta;
  - aviso de sesión caducada;
  - gestión de usuarios, departamentos y grupos de soporte;
  - componentes de formulario accesibles (React Hook Form y Zod).
- Pruebas: 112 de backend (incluida la matriz rol × endpoint), 52 de frontend y 6 escenarios de Playwright contra el entorno Docker. La CI también ejecuta Playwright.
- Documentación: ADR 0005, fase 1, OpenAPI 0.2.0 y guía de desarrollo actualizada.

### Cambiado
- La página de inicio saluda al usuario y muestra accesos directos según sus permisos.
- Las consultas de la SPA no se reintentan ante errores 4xx.
- El build separa las dependencias en un chunk `vendor`.
- `frontend/.vite/` se añade a `.gitignore`.

## [0.1.0] - 2026-12-20 · Fase 0 (Base)

### Añadido
- Entorno Docker Compose con Nginx 1.28 (origen único), PHP 8.4 FPM, MySQL 8.4, Node 22 (Vite) y Mailpit.
- API Slim 4 con PHP-DI, Monolog (JSON a `stderr`) y gestor de errores JSON uniforme (404, 405 con `Allow` y 500 sin detalles internos).
- Endpoint `GET /api/v1/health` con comprobación de la base de datos (200 o 503).
- Configuración tipada y validada al arrancar: entorno, base de datos y cookie de sesión (`__Host-` obligatoria en producción, cookie diferenciada en desarrollo).
- Sesiones PHP persistentes en un volumen Docker dedicado, con modo estricto.
- Phinx configurado para las bases de datos de desarrollo y pruebas.
- SPA React 19 con TypeScript estricto, Tailwind CSS v4, React Router 7 y TanStack Query 5: layout responsive, página de inicio con estado del sistema y página 404.
- Cliente HTTP con formato de error estándar (`ApiError`).
- Pruebas: PHPUnit (unitarias, de integración con MySQL y de API en proceso) y Vitest con Testing Library y MSW.
- Calidad: PHPStan nivel 8, PHP-CS-Fixer (PER-CS 2.0), ESLint (`typescript-eslint` estricto).
- CI en GitHub Actions (backend, frontend y smoke test de Docker) y Dependabot.
- Documentación: README, guía de desarrollo, ADR 0001–0004, OpenAPI 3.1 y plan por fases.
