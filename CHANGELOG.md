# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto sigue [SemVer](https://semver.org/lang/es/).

## [Sin publicar]

### Añadido
- **Inicio según el perfil:** tickets abiertos y por confirmar (usuario); asignados, pendientes, SLA y próximos vencimientos (soporte); visión general y carga de trabajo por responsable (supervisión); y estado del sistema (administración). Cada contador enlaza al listado filtrado.
- `GET /tickets/workload` (permiso `tickets.view_all`): tickets abiertos por responsable, con los pendientes y los incumplidos.
- **Datos de demostración con seis semanas de actividad:** `app:demo-reset` usa los casos de uso reales con un reloj simulado. Incluye 13 cuentas, 39 tickets y 25 activos con historial, SLA, notificaciones y auditoría coherentes.
- README preparado para la demostración en local: qué problema resuelve, pasos con y sin `make` (PowerShell y bash), qué enseñar con cada rol y cómo detener, reiniciar y restablecer el entorno. Capturas actualizadas con los datos de demostración nuevos.

### Cambiado
- Ficha de ticket: en móvil las acciones van bajo la cabecera, y «Asignármelo» aparece también en el panel de acciones.
- Filtros plegables en móvil (tickets, inventario y auditoría), título de pestaña por página, ancho y alineación comunes y paginación compacta en móvil.
- Adjuntos: el selector limita las extensiones admitidas y comprueba tipo y tamaño en el navegador. El servidor sigue validando el contenido.

### Corregido
- El inicio de sesión en `http://localhost:8080` se rechazaba como si viniera de otro origen.
- Las acciones de la consola y del worker se auditaban con la IP `127.0.0.1`: ahora van sin IP.

### Seguridad
- `slim/slim` 4.16.3 (GHSA-h797-3cr3-pc3x) y `jsdom` 30.1.3, que trae `parse5` 8.1.1 (GHSA-wp8c-jm64-5g84).

## [0.6.0] - 2026-12-21 · Fase 5 (Auditoría y trazabilidad)

### Añadido
- **Visor de auditoría** (`/auditoria`) para la administración: filtros por módulo, acción, origen, entidad, autor, IP y fechas en la URL, paginación y detalle con los valores anteriores y nuevos, la IP y el navegador. Enlaces «Ver auditoría» en las fichas de usuarios, tickets y activos.
- **API de consulta:** `GET /audit`, `GET /audit/catalog` y `GET /audit/{id}`, con filtros cerrados (`422` ante cualquier valor fuera del catálogo, IP no válida, fechas mal formadas o intervalos de más de un año) y claves sensibles mostradas como `[oculto]`.
- Permiso `audit.view`, solo para la administración.
- **Registro protegido en MySQL:** cuentas separadas para la aplicación (solo DML), la retención (solo `SELECT` y `DELETE` en `audit_logs`) y las migraciones. Dos triggers impiden modificar entradas y borrarlas con cualquier cuenta que no sea la de retención; se comprueba la cuenta autenticada (`USER()`), no una variable de sesión.
- **Retención configurable** (`AUDIT_RETENTION_DAYS`, 365 días por defecto, de 30 a 3650) en el mantenimiento horario del worker, por lotes y sin bloquear las inserciones.
- **Inicios de sesión fallidos** (`auth.login_failed`, con el motivo y sin guardar el correo escrito) y **bloqueos** (`auth.locked`, una vez por bloqueo, por correo o por IP).
- **Origen de cada entrada** (`actor_type`): usuario, sistema o anónimo.
- Script `docker/mysql/provision-accounts.sh` y objetivo `make db-provision`; `make migrate` y `make migrate-test` aprovisionan al terminar.
- [ADR 0009](docs/adr/0009-auditoria-protegida.md) y [documentación de la fase 5](docs/fases/fase-5.md).

### Cambiado
- **Catálogo único de acciones:** el registro rechaza acciones desconocidas o con otro tipo de entidad. Los grupos se auditan como `support_group.*`, las categorías de tickets como `ticket_category.*` y las políticas SLA como `sla_policy.updated` sobre la prioridad. Las entradas antiguas no se reescriben: se traducen al leer y al filtrar.
- El cierre automático, los incumplimientos de SLA y la reactivación por respuesta del solicitante se registran como acciones del sistema; la solicitud de recuperación de contraseña, como anónima.
- La actualización de una política SLA se hace en una transacción con bloqueo de la prioridad.
- La clave `audit_logs.user_id` pasa de `SET NULL` a `RESTRICT`.
- La API y el worker se conectan con `DB_APP_USERNAME`; `DB_USERNAME` queda para las migraciones y `app:demo-reset`. **Variables nuevas obligatorias:** `DB_APP_PASSWORD` y, para la retención, `DB_RETENTION_PASSWORD`.
- **Credenciales por contenedor:** la API solo recibe la contraseña de la aplicación, y el worker, además, la de retención. Ninguno recibe ya la de `root` ni la propietaria. Las migraciones, `app:demo-reset` y las pruebas las reciben solo durante el comando (`make` lo hace solo; sin `make`, `docker compose exec -e DB_PASSWORD …`).
- El aprovisionamiento deja los permisos exactos de cada cuenta (revoca antes los que hubiera) y se para si hay cuentas anónimas o permisos PROXY en MySQL.

### Seguridad
- Corregido: la API y el worker recibían todas las contraseñas de `.env`, también la de `root` de MySQL, accesible por la red de Docker.
- Corregido: un permiso de más concedido a mano a las cuentas de la aplicación o de retención sobrevivía al aprovisionamiento.

### Corregido
- Visor de auditoría: si dos filtros cambiaban antes de volver a renderizar, se perdía el primero.
- OpenAPI 0.6.0: etiqueta Auditoría y permiso `audit.view`.

## [0.5.0] - 2026-12-20 · Fase 4 (Inventario de activos)

### Añadido
- **Inventario de activos** (`/activos`): alta, edición y retirada de equipos con código de inventario y número de serie únicos (sin distinguir mayúsculas ni acentos), tipo, categoría, fabricante, modelo, ubicación, compra (fecha, proveedor, coste), fin de garantía y notas. Búsqueda, filtros por estado, tipo, categoría, ubicación y responsable, orden por código, actividad o garantía, y paginación.
- **Ciclo de vida:** disponible, asignado, en reparación y retirado (definitivo). El estado y el responsable solo cambian con sus acciones; las transiciones no válidas responden `409`.
- **Asignaciones:** entrega, cambio de responsable y devolución, con notas y cambio de ubicación opcional; historial completo de entregas por activo. Página **Mis equipos** (`/mis-equipos`) para cualquier usuario y tarjeta de equipos en la ficha de cada usuario.
- **Reparaciones:** el soporte técnico envía equipos a reparación y los da por reparados (vuelven a su responsable, si lo tienen).
- **Ubicaciones y categorías de activos** (`/ubicaciones`, `/categorias-activos`) para la administración. No se pueden borrar si tienen activos (`409 catalog_in_use`); se desactivan.
- El coste y el proveedor solo los ve quien gestiona el inventario (`assets.manage`).
- **Línea de tiempo** de cada activo, de solo lectura, con autor y fecha de cada cambio; también en la auditoría.
- **Activos en los tickets:** el solicitante indica sus equipos al abrir un ticket y el soporte vincula o desvincula activos (hasta 10) desde la ficha. El activo muestra solo los tickets que el usuario puede ver, y el solicitante ve solo los datos básicos de sus equipos vinculados. Los vínculos quedan en el historial del ticket.
- Permisos `assets.view` y `assets.repair` (técnico, supervisor y administrador), `assets.manage` (supervisor y administrador) y `asset_catalogs.manage` (administrador).
- Datos de demostración: 8 activos en 4 ubicaciones, con entregas, una reparación, un retirado y vínculos con tickets.
- [ADR 0008](docs/adr/0008-inventario-de-activos.md) y [documentación de la fase 4](docs/fases/fase-4.md).

### Cambiado
- OpenAPI 0.5.0: etiquetas Activos, Ubicaciones y Categorías de activos; los tickets incluyen `assets` y `allowed.linkAssets`, y el alta admite `assetIds`.

## [0.4.0] - 2026-12-20 · Fase 3 (SLA y automatizaciones)

### Añadido
- **Matriz de prioridad** (ITIL): la prioridad se calcula a partir del impacto y la urgencia (alto/medio/bajo). Los tickets guardan `impact` y `urgency`; el soporte los valora y el portal usa medio × medio (P3).
- **SLA** por prioridad, con objetivos de primera respuesta y de resolución en tiempo natural (24×7):

  | Prioridad | Respuesta | Resolución |
  |---|---|---|
  | P1 Crítica | 15 min | 4 h |
  | P2 Alta | 1 h | 8 h |
  | P3 Media | 4 h | 24 h |
  | P4 Baja | 8 h | 72 h |

  - vencimientos calculados al abrir el ticket;
  - la primera respuesta es un comentario público del soporte o su paso a en curso, pendiente o resuelto;
  - el estado pendiente pausa el plazo de resolución y lo aplaza al reanudarse;
  - reabrir reinicia el plazo de resolución;
  - un cambio de prioridad desplaza los vencimientos abiertos;
  - estados en plazo, en riesgo (queda ≤ 25 % del objetivo), incumplido, cumplido y en pausa;
  - el SLA solo lo ve el soporte (ficha, listado y filtros).
- Página **Políticas SLA** (`/sla`): matriz de prioridad y objetivos. La administración los cambia con el nuevo permiso `sla.manage`; el resto del soporte los consulta.
- **Bandejas de trabajo** con contadores (`GET /tickets/queues`): asignados a mí, sin asignar en mis grupos, SLA en riesgo y SLA incumplido. Nuevos filtros `groups=mine` y `sla=at_risk|breached` y orden `sort=due`.
- **Asignación automática** por grupo (`autoAssign`): el ticket nuevo, o el que llega al grupo sin responsable, se asigna al miembro activo con menos tickets abiertos. La elección bloquea la fila del grupo (`FOR UPDATE`) para que dos altas simultáneas vean la misma carga.
- **Notificaciones** internas (campana con contador y página `/notificaciones`) y por correo para: asignación, ticket sin asignar en el grupo, respuesta del soporte, respuesta del solicitante, pendiente, resuelto, reabierto, cierre automático, SLA en riesgo e SLA incumplido (este último también a la supervisión). Nadie recibe avisos de sus propias acciones, las notas internas nunca avisan al solicitante y los usuarios inactivos no reciben nada.
- **Cola de trabajos en MySQL** (tabla `jobs`, sin Redis): reserva con `FOR UPDATE SKIP LOCKED`, reintentos con espera creciente (1, 5, 15 y 60 min), estado `failed` tras 5 intentos y recuperación de trabajos abandonados. Los correos se encolan dentro de la misma transacción que el cambio que los provoca.
- **Worker** `php bin/console app:worker` y servicio `worker` en Docker Compose:
  - procesa la cola y ejecuta las tareas periódicas;
  - parada limpia con `SIGTERM` (extensión `pcntl`);
  - comprobación de salud por latido;
  - `--once` ejecuta todo una vez (`make worker-once`).
- Tareas periódicas:
  - **monitor SLA** (cada minuto): avisa una sola vez del riesgo y del incumplimiento, y audita `ticket.sla_breached`;
  - **cierre automático** de los tickets resueltos hace más de 7 días (`ticket.auto_closed`);
  - **limpieza** de intentos de acceso de más de 30 días, tokens de restablecimiento caducados hace más de 24 h y trabajos fallidos de más de 30 días.
- **Reactivación automática**: cuando el solicitante responde a un ticket pendiente, el ticket vuelve a en curso, se reanuda el SLA y se avisa al responsable.
- Datos de demostración: grupo «Redes y Comunicaciones» con reparto automático, un ticket con el SLA en riesgo y otro incumplido.
- Pruebas:
  - 236 de backend (54 nuevas): reglas SLA, matriz, cola, concurrencia con dos conexiones, worker, limpieza, automatizaciones y notificaciones;
  - 74 de frontend (10 nuevas);
  - 11 escenarios de Playwright (3 nuevos).
- Documentación:
  - ADR 0007;
  - fase 3;
  - OpenAPI 0.4.0;
  - README orientado a portfolio, con capturas.

### Cambiado
- La prioridad ya no se envía: se deriva del impacto y la urgencia. Enviar `priority` al crear o editar devuelve `422`.
- El correo de restablecimiento de contraseña se envía a través de la cola. La petición ya no espera al servidor SMTP, lo que reduce la diferencia de tiempo entre correos existentes e inexistentes.
- `app:demo-reset` vacía también las notificaciones y la cola.

### Corregido
- Un solicitante ya no puede deducir el estado SLA de sus tickets filtrando u ordenando por SLA: esos parámetros se ignoran para quien no atiende tickets.

## [0.3.0] - 2026-12-20 · Fase 2 (Tickets y portal)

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
- Pruebas: 182 de backend (70 nuevas), 64 de frontend (12 nuevas) y 8 escenarios de Playwright (2 nuevos).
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
