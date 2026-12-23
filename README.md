<p align="center">
  <img src="docs/presentacion/cabecera.png" alt="LEVIAIR · IT Service Management: incidencias, SLA, inventario y auditoría en una sola plataforma web" width="100%">
</p>

<p align="center">
  <a href="https://github.com/Sauravis/leviair/actions/workflows/ci.yml"><img src="https://github.com/Sauravis/leviair/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <a href="CHANGELOG.md"><img src="https://img.shields.io/badge/versi%C3%B3n-0.6.0-1d4ed8" alt="Versión 0.6.0"></a>
  <a href="#demostración-en-local"><img src="https://img.shields.io/badge/demo-local%20con%20Docker-2496ED?logo=docker&logoColor=white" alt="Demo local con Docker"></a>
  <img src="https://img.shields.io/badge/proyecto-portfolio-0f172a" alt="Proyecto de portfolio">
</p>

<p align="center">
  <b>Plataforma web de gestión de servicios TI</b> para el soporte informático de una organización:<br>
  portal de autoservicio, tickets con SLA, automatizaciones, inventario de equipos y auditoría protegida.
</p>

<p align="center">
  <a href="#demostración-en-local"><b>Demostración en local</b></a> ·
  <a href="#capturas">Capturas</a> ·
  <a href="#funcionalidades">Funcionalidades</a> ·
  <a href="#arquitectura">Arquitectura</a> ·
  <a href="#documentación">Documentación</a> ·
  <a href="#proyecto-y-autor">Autor</a>
</p>

<p align="center">
  <img src="docs/presentacion/portada.png" alt="Inicio del supervisor en el navegador y bandejas de tickets en un móvil, con datos de demostración" width="100%">
</p>

## Qué es LEVIAIR

En muchas empresas medianas el soporte informático vive en el correo, en hojas de cálculo y en la memoria de cada técnico: las peticiones se pierden, nadie sabe cuánto lleva esperando un usuario, los equipos cambian de manos sin registro y es imposible reconstruir quién hizo qué.

**LEVIAIR centraliza ese trabajo en una sola aplicación web**, con una vista pensada para cada perfil:

<table>
  <tr>
    <td width="50%" valign="top">
      <b>👤 Empleado</b><br>
      Abre incidencias y solicitudes desde un portal, indica el equipo afectado y sigue el estado sin tener que preguntar.
    </td>
    <td width="50%" valign="top">
      <b>🛠️ Técnico</b><br>
      Trabaja desde bandejas ordenadas por vencimiento, con el SLA visible en cada ticket y la asignación automática dentro de su grupo.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <b>📊 Supervisor</b><br>
      Ve la carga de trabajo del equipo, recibe los avisos de SLA incumplido y gestiona el inventario.
    </td>
    <td width="50%" valign="top">
      <b>🔐 Administración</b><br>
      Configura usuarios, grupos, categorías y políticas SLA, y consulta una auditoría que la propia aplicación no puede alterar.
    </td>
  </tr>
</table>

> [!TIP]
> **Pruébalo en tu equipo en unos minutos.** Solo necesitas Docker y Git:
>
> ```bash
> git clone https://github.com/Sauravis/leviair.git && cd leviair
> cp .env.example .env
> docker compose up -d --build --wait
> make demo
> ```
>
> Sin `make` (por ejemplo, en Windows), el paso 3 de la [demostración en local](#demostración-en-local) tiene los comandos para PowerShell y bash. Después, abre http://localhost:8080 y entra con `supervisor@leviair.local` y la contraseña `Leviair.Demo.2026`. Las cuatro cuentas de demostración están más abajo.

## Capturas

Capturas reales de LEVIAIR con los datos de demostración.

### Soporte y supervisión

<table>
  <tr>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-inicio-supervisor-escritorio.png" alt="Inicio del supervisor con los contadores de tickets y la carga de trabajo por técnico"><br>
      <b>Inicio del supervisor</b><br>
      <sub>Contadores que enlazan al listado filtrado y carga de trabajo por responsable</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-bandejas-escritorio.png" alt="Bandejas de tickets con contadores, filtros y estado del SLA"><br>
      <b>Bandejas de trabajo</b><br>
      <sub>«Asignados a mí», «Sin asignar» y SLA en riesgo o incumplido, ordenadas por vencimiento</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-ficha-sla-escritorio.png" alt="Ficha de un ticket con el SLA incumplido, la actividad y las acciones"><br>
      <b>Ficha del ticket</b><br>
      <sub>Relojes SLA, línea de tiempo, notas internas y acciones según el rol</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-alta-ticket-escritorio.png" alt="Alta de un ticket por el soporte con impacto, urgencia y prioridad resultante"><br>
      <b>Alta por el soporte</b><br>
      <sub>La prioridad se calcula con la matriz impacto × urgencia</sub>
    </td>
  </tr>
</table>

### Inventario, auditoría y administración

<table>
  <tr>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-inventario-escritorio.png" alt="Inventario de activos con estado, responsable, ubicación y garantía"><br>
      <b>Inventario de activos</b><br>
      <sub>Estado, responsable, ubicación y fin de garantía de cada equipo</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-auditoria-escritorio.png" alt="Visor de auditoría filtrado por el módulo de tickets"><br>
      <b>Auditoría</b><br>
      <sub>Acciones de usuarios y del sistema, con filtros enlazables</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-politicas-sla-escritorio.png" alt="Políticas SLA con la matriz de prioridad y los objetivos por prioridad"><br>
      <b>Políticas SLA</b><br>
      <sub>Matriz de prioridad y objetivos de respuesta y resolución editables</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-notificaciones-escritorio.png" alt="Notificaciones de asignación, tickets sin asignar y SLA incumplido"><br>
      <b>Notificaciones</b><br>
      <sub>Avisos internos que el worker también envía por correo</sub>
    </td>
  </tr>
</table>

### En el móvil

<table>
  <tr>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-bandejas-movil.png" alt="Bandejas del técnico en un móvil con los filtros plegados" width="300"><br>
      <b>Bandejas del técnico</b><br>
      <sub>Pestañas desplazables y filtros plegables</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <img src="docs/presentacion/galeria-ficha-usuario-movil.png" alt="Ticket resuelto visto por el solicitante, con los botones para cerrarlo o reabrirlo" width="300"><br>
      <b>Ticket del empleado</b><br>
      <sub>Confirmar la solución o reabrir el ticket</sub>
    </td>
  </tr>
</table>

La interfaz está en español, es responsive y se ha revisado su accesibilidad básica: etiquetas, nombres accesibles, orden de encabezados, foco visible y ausencia de desbordamiento en móvil.

## Funcionalidades

### 🎫 Tickets y autoservicio

- **Portal de autoservicio:** el empleado abre incidencias y solicitudes, indica su equipo, adjunta archivos, conversa con el soporte y confirma o reabre la solución.
- **Gestión de tickets:** flujo de estados con reglas por rol, comentarios públicos y notas internas, historial en una línea de tiempo, categorías con grupo por defecto, visibilidad por ticket (`404` fuera de alcance) y adjuntos validados por contenido.
- **Inicio por perfil:** tickets abiertos y por confirmar (usuario); trabajo, SLA y próximos vencimientos (técnico); visión general y carga del equipo (supervisor); y estado del sistema (administración).
- **Notificaciones:** campana con avisos sin leer, página de notificaciones y un correo por cada aviso, enviado por el worker.

### ⏱️ SLA y automatizaciones

- **Prioridad y SLA:** matriz impacto × urgencia (ITIL), objetivos de primera respuesta y resolución por prioridad, pausa en «pendiente», estados en plazo, en riesgo e incumplido, y políticas editables por la administración.
- **Bandejas de trabajo:** «Asignados a mí», «Sin asignar», «SLA en riesgo» y «SLA incumplido», con contadores, filtros y orden por vencimiento.
- **Automatizaciones:** asignación al miembro del grupo con menos carga, reactivación del ticket cuando responde el solicitante, avisos de SLA con escalado a la supervisión, cierre automático de resueltos a los 7 días y limpieza de datos caducados.

### 💻 Inventario de activos

- **Ciclo de vida de los equipos:** alta, edición y retirada con código y número de serie únicos, búsqueda y filtros, entregas, devoluciones, cambios de responsable, reparaciones, ubicaciones y categorías, con una línea de tiempo de solo lectura.
- **Activos y tickets:** el empleado indica su equipo al abrir un ticket, el soporte vincula activos desde la ficha y cada activo muestra sus tickets, siempre dentro de lo que cada usuario puede ver. Cada persona consulta los suyos en «Mis equipos».

### 🛡️ Seguridad, organización y auditoría

- **Acceso:** sesiones PHP con token CSRF, límite de intentos, recuperación de contraseña por correo, caducidad por inactividad y cuatro roles con autorización por permisos, nunca por nombre de rol.
- **Organización:** usuarios, departamentos y grupos de soporte, con altas, bajas lógicas, revocación de sesiones y auditoría de los cambios.
- **Auditoría protegida:** registro en MySQL que la aplicación no puede modificar ni borrar (solo la retención, con su propia cuenta, elimina lo que supera el plazo), inicios de sesión fallidos y bloqueos, origen de cada acción (usuario, sistema o anónimo) y visor con filtros y detalle.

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

<p align="center">
  <img src="docs/presentacion/arquitectura.png" alt="Arquitectura: el navegador habla con Nginx en el mismo origen; Nginx sirve la SPA y pasa /api/v1 a la API Slim 4 por capas; la API y el worker usan MySQL 8.4 con una cuenta por responsabilidad; el worker envía el correo a Mailpit" width="100%">
</p>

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

<p align="center">
  <img src="https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black" alt="React 19">
  <img src="https://img.shields.io/badge/TypeScript-estricto-3178C6?logo=typescript&logoColor=white" alt="TypeScript estricto">
  <img src="https://img.shields.io/badge/Vite-646CFF?logo=vite&logoColor=white" alt="Vite">
  <img src="https://img.shields.io/badge/Tailwind%20CSS-4-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4">
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Slim-4-719E40" alt="Slim 4">
  <img src="https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white" alt="MySQL 8.4">
  <img src="https://img.shields.io/badge/Docker%20Compose-2496ED?logo=docker&logoColor=white" alt="Docker Compose">
  <img src="https://img.shields.io/badge/Nginx-009639?logo=nginx&logoColor=white" alt="Nginx">
  <img src="https://img.shields.io/badge/Playwright-2EAD33?logo=playwright&logoColor=white" alt="Playwright">
  <img src="https://img.shields.io/badge/GitHub%20Actions-2088FF?logo=githubactions&logoColor=white" alt="GitHub Actions">
</p>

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
├── docs/        ADR, OpenAPI, fases, guía de desarrollo, capturas e imágenes del README (presentacion/)
└── .github/     CI y Dependabot
```

## Proyecto y autor

- **Tipo:** proyecto de portfolio. No está desplegado en ningún servidor público: se ejecuta en local con Docker y datos de demostración.
- **Versión:** `v0.6.0`, más las mejoras posteriores recogidas en el [registro de cambios](CHANGELOG.md).
- **Método:** desarrollo por fases (0 a 5), cada una con PR revisada, CI en verde, ADR y documentación ([plan por fases](docs/fases/README.md)).
- **Posibles ampliaciones:** informes y búsqueda (fase 6) y despliegue en producción (fase 7), no incluidas.

**José Diego Ramos Manzanares**<br>
[LinkedIn](https://www.linkedin.com/in/josediegoramos) · [GitHub](https://github.com/Sauravis)
