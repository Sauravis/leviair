# Fase 3 · SLA y automatizaciones

- **Versión:** 0.4.0
- **Estado:** completada. [PR #6](https://github.com/Sauravis/leviair/pull/6) integrada en `main` y etiqueta `v0.4.0`.
- **Decisiones:** [ADR 0007](../adr/0007-cola-worker-y-sla.md).

## Alcance

| Incluido | Excluido (fases posteriores o fuera de alcance) |
|---|---|
| Matriz de prioridad: impacto × urgencia → P1–P4 | Calendarios laborales, festivos y horarios de servicio (el SLA es 24×7) |
| Objetivos SLA de respuesta y resolución por prioridad, editables por la administración | SLA distintos por cliente, categoría o contrato |
| Vencimientos, pausa en pendiente, reapertura, cambios de prioridad y estados del SLA | Escalado jerárquico a varios niveles |
| Bandejas de trabajo con contadores y orden por vencimiento | Preferencias de notificación por usuario |
| Asignación automática al miembro con menos carga | Reparto por habilidades o turnos |
| Notificaciones internas y por correo de los eventos importantes | Notificaciones en tiempo real (WebSockets o push) |
| Cola de trabajos en MySQL y worker en Docker | Redis u otro broker de mensajes |
| Cierre automático de resueltos tras 7 días | Encuestas de satisfacción |
| Reactivación cuando el solicitante responde a un ticket pendiente | Respuesta a tickets por correo entrante |
| Limpieza de intentos de acceso, tokens caducados y trabajos fallidos | Activos (fase 4), visor de auditoría (fase 5), informes (fase 6) |

## Reglas

### Matriz de prioridad

| Impacto \ Urgencia | Alta | Media | Baja |
|---|---|---|---|
| **Alto** | P1 Crítica | P2 Alta | P3 Media |
| **Medio** | P2 Alta | P3 Media | P4 Baja |
| **Bajo** | P3 Media | P4 Baja | P4 Baja |

- La prioridad **no se elige**: la API la calcula. Enviar `priority` devuelve `422`.
- El portal no pide impacto ni urgencia al usuario final; se usa medio × medio (P3) y el soporte los ajusta al clasificar.
- La matriz es fija en el código (`PriorityMatrix`). Los objetivos de tiempo sí se configuran.

### Objetivos SLA (valores iniciales)

| Prioridad | Primera respuesta | Resolución |
|---|---|---|
| P1 Crítica | 15 min | 4 h |
| P2 Alta | 1 h | 8 h |
| P3 Media | 4 h | 24 h |
| P4 Baja | 8 h | 72 h |

La administración los cambia en «Políticas SLA» (`sla.manage`). Los cambios se aplican a los tickets nuevos y a los que cambien de prioridad a partir de ese momento; no se recalculan los vencimientos ya fijados.

### Relojes

- **Vencimientos:** se calculan al abrir el ticket, en tiempo natural (24×7).
- **Primera respuesta:** la cumple el primer comentario público del soporte o el primer paso del soporte a en curso, pendiente o resuelto. Ni las notas internas ni los comentarios del propio solicitante cuentan.
- **Pendiente:** pausa el reloj de resolución. Al salir de pendiente, el vencimiento se aplaza el tiempo que estuvo en pausa.
- **Resuelto:** detiene el reloj. Si se reabre, el plazo de resolución se reinicia desde la reapertura.
- **Cambio de prioridad:** los vencimientos aún abiertos se desplazan la diferencia entre los objetivos antiguo y nuevo, y se rearman los avisos si el nuevo vencimiento es futuro.
- **Estados:**
  - `on_track`: en plazo;
  - `at_risk`: queda el 25 % del objetivo o menos;
  - `breached`: vencido;
  - `met`: cumplido;
  - `paused`: en pausa.

  El estado del ticket es el más grave de sus dos relojes.

### Automatizaciones

| Automatización | Cuándo | Qué hace |
|---|---|---|
| Asignación automática | Ticket nuevo sin responsable, o cambio de grupo sin elegir responsable, en un grupo con «Reparto automático» | Asigna al miembro activo del soporte con menos tickets abiertos; empata el de menor id. El historial lo atribuye al sistema |
| Reactivación | El solicitante comenta un ticket pendiente | Pasa a en curso, reanuda el SLA y avisa al responsable. Historial y auditoría (`reason: requester_reply`) sin usuario |
| Monitor SLA | Worker, cada minuto | Avisa una sola vez de «en riesgo» (resolución) y de cada incumplimiento (respuesta y resolución). Los incumplimientos también avisan a quien tiene `tickets.view_all` y se auditan como `ticket.sla_breached` |
| Cierre automático | Worker, cada 5 minutos | Cierra los tickets resueltos hace más de 7 días (el mismo plazo en que el solicitante puede reabrir), con auditoría `ticket.auto_closed` y aviso al solicitante |
| Limpieza | Worker, cada hora | Borra los intentos de acceso de más de 30 días, los tokens de restablecimiento caducados hace más de 24 h y los trabajos fallidos de más de 30 días |

### Notificaciones

| Evento | Destinatarios |
|---|---|
| Ticket asignado | El responsable |
| Ticket sin asignar en el grupo | Miembros del grupo |
| Respuesta pública del soporte, pendiente, resuelto, cierre automático | El solicitante |
| Respuesta del solicitante, reapertura, SLA en riesgo | El responsable o, sin responsable, el grupo |
| SLA incumplido | El responsable o el grupo, más la supervisión (`tickets.view_all`) |

Cada aviso aparece en la campana y en `/notificaciones`, y se envía por correo a través de la cola. Reglas:

- nadie recibe avisos de sus propias acciones;
- los usuarios inactivos no reciben nada;
- las notas internas nunca avisan al solicitante;
- el solicitante nunca recibe avisos del SLA.

## Roles y permisos

| Acción | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| Ver el SLA, las bandejas y las políticas SLA | | ✓ | ✓ | ✓ |
| Valorar impacto y urgencia | | ✓ | ✓ | ✓ |
| Activar el reparto automático de un grupo (`groups.manage`) | | | | ✓ |
| Cambiar los objetivos SLA (`sla.manage`, nuevo) | | | | ✓ |
| Ver y marcar sus propias notificaciones | ✓ | ✓ | ✓ | ✓ |

## API

| Método y ruta | Permiso |
|---|---|
| `GET /tickets/queues` | `tickets.handle` o `tickets.view_all` |
| `GET /tickets?groups=mine&sla=at_risk\|breached&sort=due` | `tickets.create`. Para quien no atiende tickets, se ignoran `sla` y `sort=due` |
| `GET /sla/policies` | `tickets.handle`, `tickets.view_all` o `sla.manage` |
| `PATCH /sla/policies/{code}` | `sla.manage` |
| `GET /notifications`, `GET /notifications/unread-count`, `POST /notifications/read-all`, `POST /notifications/{id}/read` | Sesión iniciada. Solo las propias: otra persona recibe `404` |

Cambios en recursos existentes:

- los tickets tienen `impact` y `urgency`, y el soporte recibe además `sla`;
- `priority` ya no se acepta en la entrada;
- los grupos tienen `autoAssign`;
- `GET /tickets/catalog` devuelve al soporte los objetivos de cada prioridad y la matriz.

Detalle completo en [openapi.yaml](../api/openapi.yaml) (versión 0.4.0).

## Modelo de datos (migraciones)

- `priorities`: `response_minutes` y `resolution_minutes`.
- `tickets`:
  - `impact` y `urgency`;
  - `first_response_at`, `response_due_at`, `resolution_due_at` y `sla_paused_at`;
  - marcas de aviso `response_breached_at`, `resolution_warned_at` y `resolution_breached_at`;
  - índices por estado y vencimiento.

  Los tickets existentes se completan al migrar: impacto y urgencia según su prioridad, vencimientos desde su fecha de creación, primera respuesta desde comentarios e historial, y pausa si estaban pendientes.
- `support_groups.auto_assign`.
- `jobs`: tipo, carga JSON, estado, intentos, disponibilidad, reserva y último error.
- `notifications`: usuario, ticket, tipo, título, texto y lectura. Se borran en cascada con el usuario o el ticket.
- Permiso `sla.manage` para el rol administrador.

## Worker

```bash
docker compose logs -f worker                               # o make worker-logs
docker compose exec -T worker php bin/console app:worker --once   # o make worker-once
```

- Servicio `worker` en Compose: misma imagen y configuración que la API y `restart: unless-stopped`.
- Comprobación de salud: el archivo de latido debe tener menos de 2 minutos.
- Se reinicia solo cada hora (`--max-runtime`) para liberar memoria.
- Con `docker compose stop` recibe `SIGTERM`, termina la vuelta en curso y sale con código 0.
- Si la base de datos aún no está lista o sin migrar, registra el error y reintenta en la siguiente vuelta.

## Cómo comprobarlo a mano

```bash
docker compose up -d --build --wait
docker compose exec php composer migrate
docker compose exec -T php php bin/console app:demo-reset --force
```

Los datos de demostración incluyen un ticket con el SLA de respuesta en riesgo («La impresora…»), otro con el de resolución incumplido («Acceso a la carpeta…») y el grupo «Redes y Comunicaciones» con reparto automático entre Sergio y Teresa.

1. Entra como `supervisor@leviair.local` → «Tickets» muestra las bandejas con sus contadores. En un minuto, el worker envía el aviso de incumplimiento: la campana lo muestra y el correo aparece en Mailpit (http://localhost:8025).
2. Abre «Acceso a la carpeta…» → el panel SLA muestra la respuesta cumplida y la resolución incumplida.
3. Como `usuario@`, abre un ticket en «Red y conectividad» → llega ya asignado al miembro de Redes con menos carga.
4. Como `tecnico@`, en un ticket propio, cambia impacto y urgencia → la prioridad y los vencimientos se recalculan. Márcalo como pendiente → el SLA queda en pausa.
5. Como `usuario@`, responde a ese ticket → vuelve a «En curso» y la técnica recibe el aviso.
6. Como `admin@` → «Políticas SLA»: cambia un objetivo. En «Grupos de soporte», activa o desactiva el reparto automático.

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 236 pruebas (54 nuevas) | ✅ |
| Cobertura de líneas del backend (`src/`) | 90,0 % (SLA, cola, notificaciones y worker entre 83 y 100 %) | ✅ |
| PHPStan nivel 8 y PHP-CS-Fixer | 0 errores | ✅ |
| Frontend: Vitest + MSW | 74 pruebas (10 nuevas) | ✅ |
| TypeScript estricto, ESLint y build de producción | Correcto | ✅ |
| Extremo a extremo: Playwright (Chromium) contra Docker con el worker | 11 escenarios (3 nuevos) | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Qué cubren las pruebas de backend:
- **unitarias:** matriz de prioridad y `SlaClock` (vencimientos, respuesta, pausa y reanudación, reapertura, cambio de prioridad, umbral de riesgo y estado resumen);
- **cola:**
  - orden, disponibilidad, reintentos con espera y paso a fallido;
  - recuperación de trabajos abandonados y limpieza;
  - worker con manejador ausente o que falla y tareas que fallan sin detener el resto;
- **concurrencia:** dos conexiones MySQL reales reservan trabajos distintos gracias a `SKIP LOCKED`;
- **SLA por API:**
  - vencimientos y visibilidad solo para el soporte;
  - primera respuesta, pausa, cambio de prioridad y reapertura;
  - bandejas, filtros y orden;
  - avisos del monitor una sola vez y escalado a la supervisión;
  - políticas con permisos y validación;
  - un solicitante no puede filtrar por SLA;
- **automatizaciones:**
  - reparto por carga, sin contar tickets cerrados ni miembros inactivos, y al cambiar de grupo;
  - cierre a los 7 días, pero no antes ni si se reabre;
  - reactivación solo por el solicitante en un ticket pendiente;
- **notificaciones:**
  - correo en cola hasta que pasa el worker;
  - notas internas, autoaviso y usuarios inactivos;
  - lectura de las propias, `404` en las ajenas, sesión y CSRF;
- **limpieza:** qué registros se borran y cuáles se conservan.

Escenarios extremo a extremo nuevos:
- reparto automático, notificación en la campana y correo entregado por el worker de Docker (comprobado en Mailpit);
- reactivación de un ticket pendiente cuando el solicitante responde, con el SLA en pausa y reanudado;
- bandeja de SLA incumplido para la supervisión y políticas SLA de solo lectura (`403` desde la API con sesión y token CSRF válidos).

## Revisiones complementarias

### Seguridad (regresión)

Revisión sobre autenticación, permisos, sesiones, CSRF, adjuntos y los endpoints nuevos:

- Las suites de autenticación, sesiones, CSRF, autorización de tickets y adjuntos siguen pasando sin cambios en su lógica.
- **Endpoints nuevos:**
  - protegidos por permiso de ruta;
  - las notificaciones se filtran por usuario y una ajena responde `404`;
  - las mutaciones exigen el token CSRF.
- **Corregido:** un solicitante podía deducir el estado SLA de sus tickets con `?sla=breached` o `?sort=due`. Ahora esos parámetros se ignoran para quien no atiende tickets (con prueba).
- **Correo:**
  - los enlaces usan `APP_URL` y no la cabecera `Host`;
  - el asunto solo contiene el código del ticket y texto fijo;
  - el envío es texto plano.
- **Restablecimiento de contraseña:** sale por la cola. El enlace con el token queda en `jobs` hasta que se envía (o hasta 30 días si falla), pero el token caduca a los 60 minutos.
- **Riesgo residual:** la diferencia de tiempo entre correos existentes e inexistentes se reduce a una inserción en la base de datos.

### Accesibilidad y diseño responsive

Revisión de todas las pantallas a 1366 px y 375 px, con comprobaciones automáticas del DOM:

- etiquetas de los controles;
- nombres accesibles;
- `alt`;
- `id` duplicados;
- un único `h1` y orden de encabezados;
- `<main>`;
- desbordamiento horizontal.

Además se revisaron capturas.

- **Corregido:** en móvil, el listado del soporte desbordaba horizontalmente. El texto oculto de los contadores (`sr-only`, posición absoluta) escapaba del contenedor desplazable de las bandejas.
- **Corregido:** la etiqueta del orden se cortaba en escritorio.
- **Novedades accesibles:**
  - los contadores se anuncian como «Sin asignar: 3 tickets»;
  - la campana indica las no leídas en su nombre accesible;
  - el panel SLA es una región con nombre;
  - la matriz es una tabla con encabezados de fila y columna.
- **Pendiente:** no se ha hecho una auditoría completa con axe-core ni con lectores de pantalla reales. Queda para la fase 7.

### Dependabot

Revisión de las dos PR abiertas, sin fusionarlas ni actualizar dependencias:

| PR | Cambio | Análisis | Recomendación |
|---|---|---|---|
| [#2](https://github.com/Sauravis/leviair/pull/2) | Grupo de dependencias de desarrollo: TypeScript 7, Vite 8, jsdom 31, MSW 3, `@vitejs/plugin-react` 6, `@testing-library/jest-dom` 8 y `@types/node` 26 | Varias versiones mayores a la vez. Su CI falla en `npm ci` por `ERESOLVE`: `typescript-eslint` 8.x exige `typescript < 6`, incompatible con TypeScript 7. MSW 3 y jsdom 31 pueden cambiar el comportamiento de las pruebas | **Riesgo alto.** No fusionar. Dividirla en actualizaciones separadas (Vite, MSW, jsdom…) y esperar a que `typescript-eslint` admita TypeScript 7 |
| [#3](https://github.com/Sauravis/leviair/pull/3) | `react-router` 7 → 8 | Versión mayor; su CI pasa en los tres trabajos. Exige Node ≥ 22.22 (la imagen `node:22-alpine` y la CI ya lo cumplen) | **Riesgo medio.** Fusionarla por separado tras la fase 3, revisando las notas de la versión y probando la navegación a mano |

## Limitaciones conocidas

- **SLA en tiempo natural (24×7):** no hay calendarios laborales, festivos ni horarios de servicio. Un ticket abierto el viernes por la tarde puede vencer el fin de semana.
- **Matriz de prioridad fija en el código:** solo se configuran los tiempos.
- **Cambios de objetivos:** no recalculan los vencimientos ya fijados.
- **Notificaciones:**
  - no hay preferencias por usuario: cada aviso se envía también por correo;
  - la campana se actualiza cada minuto, no en tiempo real.
- **Reactivación:** subir un adjunto (sin comentario) no reactiva un ticket pendiente.
- **Reparto automático:** solo tiene en cuenta el número de tickets abiertos (no la prioridad, las habilidades ni los turnos).
- **Supervisión del worker:** solo se vigila con su latido en Docker. Fuera de Docker hay que usar un supervisor de procesos (systemd, supervisord) y el despliegue de producción se aborda en la fase 7.
- **Escala de la cola:** la cola en MySQL es suficiente para el volumen previsto. Con mucho más volumen convendría revisar la frecuencia de consulta o pasar a un broker dedicado.
