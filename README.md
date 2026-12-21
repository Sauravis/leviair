# LEVIAIR

Plataforma ITSM (IT Service Management) para la gestión de incidencias, activos informáticos y soporte técnico: portal de autoservicio para los empleados, bandejas de trabajo con SLA para el equipo de soporte y automatizaciones que se ejecutan en segundo plano.

> **Estado del proyecto:**
> - Fases 0 a 4 publicadas (`v0.5.0`), la última con el inventario de activos.
> - Fase 5 (auditoría y trazabilidad, `0.6.0`) en revisión.
> - Los informes y el despliegue de producción llegarán en las fases siguientes.
>
> Consulta el [plan por fases](docs/fases/README.md).

![Bandejas de trabajo del soporte con contadores y estado del SLA](docs/capturas/bandejas-escritorio.png)

## Funcionalidades

Lo que ya funciona de principio a fin con Docker y datos de demostración:

| Área | Qué incluye |
|---|---|
| **Acceso y seguridad** | Inicio de sesión con sesiones PHP y token CSRF, límite de intentos, recuperación de contraseña por correo, caducidad por inactividad, cuatro roles (usuario, técnico, supervisor y administrador) y autorización por permisos, nunca por nombre de rol |
| **Organización** | Usuarios, departamentos y grupos de soporte, con altas, bajas lógicas, revocación de sesiones y auditoría de los cambios |
| **Portal de autoservicio** | El empleado abre incidencias y solicitudes, adjunta archivos, conversa con el soporte y confirma o reabre la solución |
| **Gestión de tickets** | Flujo de estados con reglas por rol, comentarios públicos y notas internas, historial en una línea de tiempo, categorías con grupo por defecto, visibilidad por ticket (`404` fuera de alcance) y adjuntos validados por contenido |
| **Prioridad y SLA** | Matriz impacto × urgencia (ITIL), objetivos de primera respuesta y resolución por prioridad, pausa en «pendiente», estados en plazo, en riesgo e incumplido, y página de políticas editable por la administración |
| **Bandejas de trabajo** | «Asignados a mí», «Sin asignar», «SLA en riesgo» y «SLA incumplido», con contadores y orden por vencimiento |
| **Automatizaciones** | Asignación automática al miembro con menos carga, reactivación del ticket cuando responde el solicitante, avisos de SLA con escalado a la supervisión, cierre automático de resueltos a los 7 días y limpieza de datos caducados |
| **Notificaciones** | Campana con avisos sin leer y página de notificaciones, más un correo por cada aviso enviado por el worker |
| **Inventario de activos** | Alta, edición y retirada de equipos con código y número de serie únicos, búsqueda y filtros, entregas, devoluciones y cambios de responsable, reparaciones, ubicaciones y categorías, y una línea de tiempo de solo lectura |
| **Auditoría** | Registro protegido en MySQL (la aplicación no puede modificarlo ni borrarlo; solo la retención, con su propia cuenta, elimina lo que supera el plazo), inicios de sesión fallidos y bloqueos, origen de cada acción (usuario, sistema o anónimo) y visor para la administración con filtros y detalle |
| **Activos y tickets** | El empleado indica su equipo al abrir un ticket, el soporte vincula activos desde la ficha y cada activo muestra sus tickets, siempre dentro de lo que cada usuario puede ver. Cada persona consulta sus equipos en «Mis equipos» |

<table>
  <tr>
    <td width="50%"><img src="docs/capturas/ficha-sla-escritorio.png" alt="Ficha de un ticket con el panel SLA, la actividad y la clasificación"></td>
    <td width="50%"><img src="docs/capturas/alta-ticket-escritorio.png" alt="Alta de un ticket por el soporte con impacto, urgencia y prioridad resultante"></td>
  </tr>
  <tr>
    <td>Ficha del ticket: relojes SLA, línea de tiempo y clasificación</td>
    <td>Alta por el soporte: la prioridad se calcula con la matriz</td>
  </tr>
  <tr>
    <td><img src="docs/capturas/politicas-sla-escritorio.png" alt="Página de políticas SLA con la matriz de prioridad y los objetivos"></td>
    <td><img src="docs/capturas/notificaciones-escritorio.png" alt="Página de notificaciones con avisos de asignación y de SLA incumplido"></td>
  </tr>
  <tr>
    <td>Políticas SLA: matriz de prioridad y objetivos editables</td>
    <td>Notificaciones internas (también se envían por correo)</td>
  </tr>
</table>

<p>
  <img src="docs/capturas/bandejas-movil.png" alt="Bandejas del soporte en un móvil" width="240">
  <img src="docs/capturas/ficha-usuario-movil.png" alt="Ficha de un ticket resuelto vista por el solicitante en un móvil" width="240">
  <img src="docs/capturas/login.png" alt="Pantalla de inicio de sesión" width="420">
</p>

La interfaz está en español, es responsive y se ha revisado su accesibilidad básica: etiquetas, nombres accesibles, orden de encabezados, foco visible y ausencia de desbordamiento en móvil.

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
- **Decisiones documentadas** en [ADR](docs/adr/README.md): capas, sesiones frente a JWT, pruebas y CI, Docker, seguridad, modelo de tickets, cola y SLA, e inventario de activos.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Frontend | React 19, TypeScript estricto, Vite, Tailwind CSS v4, React Router, TanStack Query, React Hook Form, Zod |
| Backend | PHP 8.4, Slim 4, PHP-DI, Monolog, Phinx (migraciones), Symfony Mailer y Console |
| Base de datos | MySQL 8.4 |
| Infraestructura | Docker Compose: Nginx, PHP-FPM, worker, MySQL, Node (Vite) y Mailpit |
| Calidad | PHPUnit, PHPStan (nivel 8), PHP-CS-Fixer, Vitest, Testing Library, MSW, Playwright y ESLint |
| CI | GitHub Actions (backend, frontend, entorno Docker con pruebas extremo a extremo) y Dependabot |

## Instalación con Docker

Requisitos: Docker Desktop (o Docker Engine con Compose v2) y Git.

```bash
git clone https://github.com/Sauravis/leviair.git
cd leviair
cp .env.example .env        # y cambia las contraseñas
docker compose up -d --build --wait
make demo                   # migra, crea las cuentas de MySQL, protege la auditoría y carga los datos de demostración
```

| Servicio | URL |
|---|---|
| Aplicación web | http://localhost:8080 |
| API (salud) | http://localhost:8080/api/v1/health |
| Mailpit (correo de desarrollo) | http://localhost:8025 |
| MySQL (clientes locales) | `127.0.0.1:3307` |

Los contenedores de la API y del worker no reciben la contraseña de `root` ni la de la cuenta propietaria, así que las migraciones la reciben solo durante el comando: sin `make` (por ejemplo, en Windows), sigue los pasos de la [guía de desarrollo](docs/desarrollo.md#cuentas-de-mysql). Lo mismo si tu volumen de MySQL es anterior a la fase 5.

La primera vez tarda unos minutos, porque se instalan las dependencias de Composer y npm dentro de los contenedores. El servicio `worker` arranca solo y envía los correos a Mailpit.

**Cuentas de demostración** (contraseña `Leviair.Demo.2026`):

| Cuenta | Qué permite ver |
|---|---|
| `usuario@leviair.local` | El portal de autoservicio y sus equipos asignados |
| `tecnico@leviair.local` | Las bandejas de Soporte N1 y Redes, y el inventario (consulta y reparaciones) |
| `supervisor@leviair.local` | Todos los tickets, los avisos de SLA incumplido y la gestión del inventario |
| `admin@leviair.local` | Usuarios, grupos, categorías, políticas SLA, ubicaciones, categorías de activos y auditoría |

Los datos incluyen tickets con el SLA en riesgo e incumplido, un grupo con reparto automático y un inventario de ocho equipos (asignados, en reparación y retirado). Más detalles en la [guía de desarrollo](docs/desarrollo.md#usuarios-y-datos-de-demostración).

## Calidad y pruebas

La CI de GitHub Actions ejecuta en cada PR los controles de backend y frontend y levanta el entorno Docker completo:

| Comprobación | Cobertura |
|---|---|
| PHPUnit | 351 pruebas: unitarias, de integración (incluida la concurrencia de la cola y del inventario con dos conexiones MySQL, y la protección de la auditoría con cada cuenta de MySQL) y de API contra MySQL real. 91 % de líneas del backend |
| Análisis estático y estilo | PHPStan nivel 8 y PHP-CS-Fixer |
| Vitest + MSW | 97 pruebas de componentes y flujos |
| Frontend | TypeScript estricto, ESLint y build de producción |
| Playwright | 16 escenarios extremo a extremo contra Docker, entre ellos el ciclo completo de un ticket, la reactivación, el reparto automático, el correo entregado por el worker, la entrega de un equipo con su vínculo a un ticket y la consulta de la auditoría |
| Dependencias | `composer audit` y `npm audit` |

```bash
make qa             # control de calidad completo (igual que la CI)
make test           # pruebas de backend y frontend
make e2e            # pruebas extremo a extremo (Playwright) con datos de demostración
make worker-logs    # actividad del worker
make logs           # logs en tiempo real
```

Sin `make` (por ejemplo, en Windows), consulta los equivalentes en [docs/desarrollo.md](docs/desarrollo.md).

## Documentación

- [Guía de desarrollo](docs/desarrollo.md)
- [Plan y estado por fases](docs/fases/README.md), con el alcance, las pruebas y las limitaciones conocidas de cada fase
- [Decisiones de arquitectura (ADR)](docs/adr/README.md)
- [Especificación de la API (OpenAPI 3.1)](docs/api/openapi.yaml)
- [Registro de cambios](CHANGELOG.md)

## Estructura

```
leviair/
├── backend/     API REST (Slim 4): config/, src/ (Auth, Users, Tickets, Sla, Queue, Worker, Notifications, Assets, Audit), tests/, database/
├── frontend/    SPA (React): src/app, src/features, src/components, src/api y e2e/ (Playwright)
├── docker/      Configuración de Nginx, PHP, MySQL (con el aprovisionamiento de cuentas) y Node
├── docs/        ADR, OpenAPI, fases, guía de desarrollo y capturas
└── .github/     CI y Dependabot
```
