# LEVIAIR

Plataforma ITSM (IT Service Management) para la gestión de incidencias, solicitudes y activos informáticos de una organización: portal de autoservicio para los empleados, bandejas de trabajo con SLA para el equipo de soporte, inventario de equipos y un registro de auditoría protegido.

> **Estado:** proyecto de portfolio, pensado para ejecutarse y enseñarse en local con Docker y datos de demostración. Incluye las fases 0 a 5 del [plan por fases](docs/fases/README.md) (`v0.6.0`) y las mejoras de la demo posteriores ([registro de cambios](CHANGELOG.md)). Los informes y el despliegue en producción (fases 6 y 7) quedan como posibles ampliaciones.

![Bandejas de trabajo del soporte con contadores y estado del SLA](docs/capturas/bandejas-escritorio.png)

## Qué problema resuelve

En muchas empresas medianas el soporte informático vive en el correo, en hojas de cálculo y en la memoria de cada técnico: las peticiones se pierden, nadie sabe cuánto lleva esperando un usuario, los equipos cambian de manos sin registro y es imposible reconstruir quién hizo qué. LEVIAIR centraliza ese trabajo:

- **El empleado** abre incidencias y solicitudes desde un portal, indica el equipo afectado y sigue el estado sin tener que preguntar.
- **El técnico** trabaja desde bandejas ordenadas por vencimiento, con el SLA visible en cada ticket y la asignación automática dentro de su grupo.
- **El supervisor** ve la carga de trabajo del equipo, recibe los avisos de SLA incumplido y gestiona el inventario.
- **La administración** configura usuarios, grupos, categorías y políticas SLA, y consulta una auditoría que la propia aplicación no puede alterar.

## Funcionalidades

| Área | Qué incluye |
|---|---|
| **Acceso y seguridad** | Inicio de sesión con sesiones PHP y token CSRF, límite de intentos, recuperación de contraseña por correo, caducidad por inactividad, cuatro roles (usuario, técnico, supervisor y administrador) y autorización por permisos, nunca por nombre de rol |
| **Inicio por perfil** | Cada rol entra a una página distinta: sus tickets abiertos y los que esperan su confirmación (usuario), su trabajo, el SLA y los próximos vencimientos (técnico), la visión general y la carga de trabajo del equipo (supervisor) y, además, el estado del sistema (administración) |
| **Portal de autoservicio** | El empleado abre incidencias y solicitudes, adjunta archivos, conversa con el soporte y confirma o reabre la solución |
| **Gestión de tickets** | Flujo de estados con reglas por rol, comentarios públicos y notas internas, historial en una línea de tiempo, categorías con grupo por defecto, visibilidad por ticket (`404` fuera de alcance) y adjuntos validados por contenido |
| **Prioridad y SLA** | Matriz impacto × urgencia (ITIL), objetivos de primera respuesta y resolución por prioridad, pausa en «pendiente», estados en plazo, en riesgo e incumplido, y página de políticas editable por la administración |
| **Bandejas de trabajo** | «Asignados a mí», «Sin asignar», «SLA en riesgo» y «SLA incumplido», con contadores, filtros y orden por vencimiento |
| **Automatizaciones** | Asignación automática al miembro con menos carga, reactivación del ticket cuando responde el solicitante, avisos de SLA con escalado a la supervisión, cierre automático de resueltos a los 7 días y limpieza de datos caducados |
| **Notificaciones** | Campana con avisos sin leer y página de notificaciones, más un correo por cada aviso enviado por el worker |
| **Organización** | Usuarios, departamentos y grupos de soporte, con altas, bajas lógicas, revocación de sesiones y auditoría de los cambios |
| **Inventario de activos** | Alta, edición y retirada de equipos con código y número de serie únicos, búsqueda y filtros, entregas, devoluciones y cambios de responsable, reparaciones, ubicaciones y categorías, y una línea de tiempo de solo lectura |
| **Activos y tickets** | El empleado indica su equipo al abrir un ticket, el soporte vincula activos desde la ficha y cada activo muestra sus tickets, siempre dentro de lo que cada usuario puede ver |
| **Auditoría** | Registro protegido en MySQL (la aplicación no puede modificarlo ni borrarlo; solo la retención, con su propia cuenta, elimina lo que supera el plazo), inicios de sesión fallidos y bloqueos, origen de cada acción (usuario, sistema o anónimo) y visor con filtros y detalle |

<table>
  <tr>
    <td width="50%"><img src="docs/capturas/inicio-supervisor-escritorio.png" alt="Inicio del supervisor con los contadores de tickets y la carga de trabajo por técnico"></td>
    <td width="50%"><img src="docs/capturas/ficha-sla-escritorio.png" alt="Ficha de un ticket con el SLA incumplido, la actividad y la clasificación"></td>
  </tr>
  <tr>
    <td>Inicio del supervisor: contadores y carga de trabajo del equipo</td>
    <td>Ficha del ticket: relojes SLA, línea de tiempo y clasificación</td>
  </tr>
  <tr>
    <td><img src="docs/capturas/alta-ticket-escritorio.png" alt="Alta de un ticket por el soporte con impacto, urgencia y prioridad resultante"></td>
    <td><img src="docs/capturas/politicas-sla-escritorio.png" alt="Página de políticas SLA con la matriz de prioridad y los objetivos"></td>
  </tr>
  <tr>
    <td>Alta por el soporte: la prioridad se calcula con la matriz</td>
    <td>Políticas SLA: matriz de prioridad y objetivos editables</td>
  </tr>
  <tr>
    <td><img src="docs/capturas/inventario-escritorio.png" alt="Inventario de activos con estado, responsable, ubicación y garantía"></td>
    <td><img src="docs/capturas/auditoria-escritorio.png" alt="Visor de auditoría filtrado por el módulo de tickets"></td>
  </tr>
  <tr>
    <td>Inventario: estado, responsable, ubicación y garantía</td>
    <td>Auditoría: acciones de usuarios y del sistema, con filtros</td>
  </tr>
  <tr>
    <td><img src="docs/capturas/notificaciones-escritorio.png" alt="Página de notificaciones con avisos de asignación y de SLA incumplido"></td>
    <td><img src="docs/capturas/login.png" alt="Pantalla de inicio de sesión"></td>
  </tr>
  <tr>
    <td>Notificaciones internas (también se envían por correo)</td>
    <td>Inicio de sesión</td>
  </tr>
</table>

<p>
  <img src="docs/capturas/bandejas-movil.png" alt="Bandejas del soporte en un móvil" width="240">
  <img src="docs/capturas/ficha-usuario-movil.png" alt="Ticket resuelto visto por el solicitante en un móvil, con los botones para cerrarlo o reabrirlo" width="240">
</p>

La interfaz está en español, es responsive y se ha revisado su accesibilidad básica: etiquetas, nombres accesibles, orden de encabezados, foco visible y ausencia de desbordamiento en móvil.

## Demostración en local

### Requisitos

- Docker Desktop (Windows o macOS) o Docker Engine con Compose v2 (Linux).
- Git.
- Libres en `127.0.0.1` los puertos 8080 (aplicación), 8025 (Mailpit) y 3307 (MySQL). Se pueden cambiar en `.env` (`HTTP_PORT`, `MAILPIT_UI_PORT` y `DB_FORWARD_PORT`).

No hace falta tener PHP, Composer ni Node instalados: todo se ejecuta en contenedores.

### 1. Clonar y configurar

```bash
git clone https://github.com/Sauravis/leviair.git
cd leviair
cp .env.example .env
```

Para una demo en tu equipo sirven los valores de ejemplo de `.env.example`: los servicios solo escuchan en `127.0.0.1`. Si el entorno va a ser accesible por otras personas, cambia antes las contraseñas (`DB_PASSWORD`, `DB_ROOT_PASSWORD`, `DB_APP_PASSWORD` y `DB_RETENTION_PASSWORD`). El archivo `.env` está en `.gitignore`.

### 2. Levantar los servicios

```bash
docker compose up -d --build --wait
```

La primera vez tarda unos minutos: construye la imagen de PHP e instala las dependencias de Composer y npm dentro de los contenedores. El comando termina cuando los seis servicios están sanos.

### 3. Cargar los datos de demostración

Aplica las migraciones, crea las cuentas de MySQL de la aplicación, protege la auditoría y carga los datos de ejemplo. Elige la variante de tu terminal.

**Con `make`** (Linux, macOS o WSL):

```bash
make demo
```

**PowerShell** (Windows, sin `make`):

```powershell
$env:DB_PASSWORD = (Select-String -Path .env -Pattern '^DB_PASSWORD=(.*)$').Matches[0].Groups[1].Value
docker compose exec -T -e DB_PASSWORD php composer migrate
docker compose exec -T mysql sh /usr/local/bin/leviair-provision
docker compose exec -T -e DB_PASSWORD php php bin/console app:demo-reset --force
```

**bash** (sin `make`, por ejemplo Git Bash):

```bash
export MSYS_NO_PATHCONV=1   # Git Bash: no convierte las rutas de los contenedores en rutas de Windows (en Linux y macOS no influye)
export DB_PASSWORD="$(sed -n 's/^DB_PASSWORD=//p' .env | tr -d '\r')"
docker compose exec -T -e DB_PASSWORD php composer migrate
docker compose exec -T mysql sh /usr/local/bin/leviair-provision
docker compose exec -T -e DB_PASSWORD php php bin/console app:demo-reset --force
```

La contraseña de la cuenta propietaria de MySQL se pasa solo a esos comandos: los contenedores de la API y del worker no la reciben ([ADR 0009](docs/adr/0009-auditoria-protegida.md)). El aviso `leviair_test: audit_logs aún no existe` del aprovisionamiento es normal: se refiere a la base de datos de pruebas, que la demo no usa.

### 4. Abrir la aplicación

| Servicio | URL |
|---|---|
| Aplicación web | http://localhost:8080 |
| Correo enviado (Mailpit) | http://localhost:8025 |
| Estado de la API | http://localhost:8080/api/v1/health |

### Cuentas de demostración

Todas comparten la contraseña `Leviair.Demo.2026`. Es una contraseña pública que solo existe en los datos de demostración; `app:demo-reset` se niega a ejecutarse con `APP_ENV=production`.

| Cuenta | Rol | Qué enseñar |
|---|---|---|
| `usuario@leviair.local` | Usuario | El portal de autoservicio: abrir un ticket indicando su equipo, conversar con el soporte, confirmar o reabrir una solución y consultar «Mis equipos» |
| `tecnico@leviair.local` | Técnico | Las bandejas de Soporte N1 y Redes, «Asignármelo», notas internas, cambios de estado con el SLA y las reparaciones del inventario |
| `supervisor@leviair.local` | Supervisor | La carga de trabajo del equipo, todos los tickets, los avisos de SLA incumplido y la gestión completa del inventario |
| `admin@leviair.local` | Administrador | Usuarios, departamentos, grupos, categorías, políticas SLA, ubicaciones, categorías de activos y el visor de auditoría |

Los datos simulan unas seis semanas de actividad que terminan en el momento de cargarlos: 13 cuentas en 5 departamentos, 39 tickets (cerrados, resueltos, escalados, pendientes, reabiertos, sin asignar, uno con el SLA en riesgo y otro con el SLA incumplido), 25 activos en 6 ubicaciones, notificaciones y la auditoría correspondiente. Detalle en la [guía de desarrollo](docs/desarrollo.md#usuarios-y-datos-de-demostración).

### Detener, reiniciar y restablecer

| Acción | Comando | Datos |
|---|---|---|
| Detener | `docker compose down` (o `make down`) | Se conservan |
| Volver a arrancar | `docker compose up -d --wait` (o `make up`) | Se conservan |
| Estado de los servicios | `docker compose ps` | — |
| Restablecer la demo | Repite el paso 3 | **Se borran** los usuarios, tickets, adjuntos, activos y auditoría, y se cargan de nuevo |
| Eliminar todo | `docker compose down -v` | **Se borran** la base de datos y los volúmenes |

Los vencimientos del SLA se calculan desde el momento de la carga: si han pasado días desde la última, restablece la demo antes de enseñarla para que las bandejas y los contadores vuelvan a reflejar «ahora».

Si algo falla al arrancar (un `502` mientras se instalan las dependencias, un puerto ocupado o «Demasiados intentos» al iniciar sesión), consulta los [problemas frecuentes](docs/desarrollo.md#9-problemas-frecuentes).

## Arquitectura

```mermaid
flowchart LR
  B[Navegador<br/>SPA React] -->|"/" y "/api" en el mismo origen| N[Nginx]
  N -->|"/"| V[Vite · desarrollo]
  N -->|"/api/v1"| P[PHP-FPM<br/>API Slim 4]
  P --> M[(MySQL 8.4)]
  W[Worker<br/>app:worker] --> M
  W -->|SMTP| E[Mailpit · desarrollo]
```

- **Backend por capas** (Controller → Service → Repository → Domain) sobre Slim 4, con inyección de dependencias (PHP-DI) y SQL explícito con PDO, sin ORM.
- **Mismo origen:** Nginx sirve la SPA y la API. La sesión viaja en una cookie `HttpOnly` y las peticiones que modifican datos llevan un token CSRF.
- **Reglas de negocio en el dominio:** `TicketPolicy` (quién ve y cambia cada ticket), `SlaClock` (vencimientos y estados) y `PriorityMatrix`, sin dependencias de base de datos y con pruebas unitarias.
- **Cola de trabajos en MySQL**, sin Redis:
  - reserva con `FOR UPDATE SKIP LOCKED`;
  - reintentos con espera creciente;
  - encolado en la misma transacción que el cambio de negocio.

  Un único **worker** procesa los correos y ejecuta las tareas periódicas.
- **Una cuenta de MySQL por responsabilidad:** la API y el worker solo pueden leer y escribir datos; las migraciones usan la cuenta propietaria, y la auditoría solo la purga una cuenta de retención.
- **Decisiones documentadas** en [ADR](docs/adr/README.md): capas, sesiones frente a JWT, pruebas y CI, Docker, seguridad, modelo de tickets, cola y SLA, inventario de activos y auditoría protegida.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Frontend | React 19, TypeScript estricto, Vite, Tailwind CSS v4, React Router, TanStack Query, React Hook Form, Zod |
| Backend | PHP 8.4, Slim 4, PHP-DI, Monolog, Phinx (migraciones), Symfony Mailer y Console |
| Base de datos | MySQL 8.4 |
| Infraestructura | Docker Compose: Nginx, PHP-FPM, worker, MySQL, Node (Vite) y Mailpit |
| Calidad | PHPUnit, PHPStan (nivel 8), PHP-CS-Fixer, Vitest, Testing Library, MSW, Playwright y ESLint |
| CI | GitHub Actions (backend, frontend, entorno Docker con pruebas extremo a extremo) y Dependabot |

## Calidad y pruebas

La CI de GitHub Actions ejecuta en cada PR los controles de backend y frontend y levanta el entorno Docker completo:

| Comprobación | Cobertura |
|---|---|
| PHPUnit | 384 pruebas: unitarias, de integración (incluida la concurrencia de la cola y del inventario con dos conexiones MySQL, la protección de la auditoría con cada cuenta de MySQL y la carga de los datos de demostración) y de API contra MySQL real |
| Análisis estático y estilo | PHPStan nivel 8 y PHP-CS-Fixer |
| Vitest + MSW | 104 pruebas de componentes y flujos |
| Frontend | TypeScript estricto, ESLint y build de producción |
| Playwright | 16 escenarios extremo a extremo contra Docker, entre ellos el ciclo completo de un ticket, la reactivación, el reparto automático, el correo entregado por el worker, la entrega de un equipo con su vínculo a un ticket y la consulta de la auditoría |
| Dependencias | `composer audit` y `npm audit` |

```bash
make qa             # control de calidad completo (igual que la CI)
make test           # pruebas de backend y frontend
make e2e            # pruebas extremo a extremo (Playwright); restablece antes los datos de demostración
make worker-logs    # actividad del worker
make logs           # logs en tiempo real
```

Sin `make`, los equivalentes están en la [guía de desarrollo](docs/desarrollo.md#4-comandos). Las pruebas del backend necesitan además la base de datos de pruebas migrada (`make migrate-test`).

## Documentación

- [Guía de desarrollo](docs/desarrollo.md)
- [Plan y estado por fases](docs/fases/README.md), con el alcance, las pruebas y las limitaciones conocidas de cada fase
- [Decisiones de arquitectura (ADR)](docs/adr/README.md)
- [Especificación de la API (OpenAPI 3.1)](docs/api/openapi.yaml)
- [Registro de cambios](CHANGELOG.md)

## Estructura

```
leviair/
├── backend/     API REST (Slim 4): config/, src/ (Auth, Users, Tickets, Sla, Queue, Worker, Notifications, Assets, Audit, Console), tests/, database/
├── frontend/    SPA (React): src/app, src/features, src/components, src/api y e2e/ (Playwright)
├── docker/      Configuración de Nginx, PHP, MySQL (con el aprovisionamiento de cuentas) y Node
├── docs/        ADR, OpenAPI, fases, guía de desarrollo y capturas
└── .github/     CI y Dependabot
```
