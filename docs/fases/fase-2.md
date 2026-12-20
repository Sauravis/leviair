# Fase 2 · Tickets y portal

- **Versión:** 0.3.0
- **Estado:** completada. [PR #5](https://github.com/Sauravis/leviair/pull/5) integrada en `main` y etiqueta `v0.3.0`.
- **Decisiones:** [ADR 0006](../adr/0006-modelo-y-autorizacion-de-tickets.md).

## Alcance

| Incluido | Excluido (fases posteriores) |
|---|---|
| Incidencias (`INC-`) y solicitudes (`SOL-`) con título, descripción, categoría y prioridad | Bandejas por grupo, asignación automática y escalado (fase 3) |
| Portal de autoservicio: el usuario abre tickets y consulta solo los suyos | Matriz impacto × urgencia y SLA (fase 3) |
| El personal abre tickets en nombre de otra persona | Notificaciones por correo y worker (fase 3) |
| Asignación a grupo y responsable, con «Asignármelo» | Cierre automático de tickets resueltos (fase 3) |
| Prioridades P1–P4 y categorías con grupo por defecto (enrutamiento básico) | Vínculo con activos (fase 4) |
| Flujo de estados con reglas por rol | Visor de auditoría (fase 5; el registro ya se guarda) |
| Comentarios públicos y notas internas | Dashboard, informes y búsqueda global (fase 6) |
| Adjuntos con lista blanca, comprobación del contenido y descarga protegida | Valoración del servicio por el solicitante |
| Historial de cambios en la misma línea de tiempo que los comentarios | |
| Listado con búsqueda, filtros, vistas rápidas y paginación (la API también ordena y filtra por categoría y grupo) | |
| Administración de categorías | |

## Roles y permisos

| Acción | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| Abrir tickets y ver los propios (`tickets.create`) | ✓ | ✓ | ✓ | ✓ |
| Ver y atender los tickets de sus grupos o asignados a él (`tickets.handle`) | | ✓ | ✓ | ✓ |
| Ver todos los tickets y cambiarlos de grupo (`tickets.view_all`) | | | ✓ | ✓ |
| Notas internas, prioridad, categoría, tipo y responsable | | ✓ | ✓ | ✓ |
| Abrir un ticket en nombre de otra persona | | ✓ | ✓ | ✓ |
| Gestionar categorías (`categories.manage`) | | | | ✓ |

Además de estos permisos, cada ticket tiene sus reglas:

- Un ticket fuera del alcance del usuario responde **`404`**, tanto en la API como en la SPA.
- El solicitante edita el título y la descripción solo mientras el ticket está en `new`, y nunca ve las notas internas.
- Un técnico solo asigna a miembros activos del grupo del ticket. Si el ticket no tiene grupo, solo puede asignárselo a sí mismo.

## Estados

| Estado | Quién lo pone | Condiciones |
|---|---|---|
| `new` (Nuevo) | Sistema | Sin responsable |
| `assigned` (Asignado) | Sistema | Al asignar un responsable |
| `in_progress` (En curso) | Soporte | Con responsable |
| `pending` (Pendiente) | Soporte | Con responsable (esperando al usuario o a un tercero) |
| `resolved` (Resuelto) | Soporte | Con responsable y comentario de la solución |
| `closed` (Cerrado) | Solicitante o soporte | Desde `resolved`. Definitivo |
| `reopened` (Reabierto) | Solicitante (7 días) o soporte | Desde `resolved`, con comentario del motivo |

## API

| Método y ruta | Permiso |
|---|---|
| `GET /tickets`, `POST /tickets`, `GET /tickets/catalog` | `tickets.create` |
| `GET /tickets/{id}`, `PATCH /tickets/{id}` | `tickets.create` y acceso al ticket (permisos por campo) |
| `POST /tickets/{id}/status`, `POST /tickets/{id}/comments` | `tickets.create` y acceso al ticket |
| `POST /tickets/{id}/attachments` (multipart), `GET /tickets/{id}/attachments/{attachmentId}` | `tickets.create` y acceso al ticket |
| `GET /tickets/assignees`, `GET /tickets/requesters` | `tickets.handle` o `tickets.view_all` |
| `GET`, `POST`, `PATCH` y `DELETE /ticket-categories` | `categories.manage` |

Detalle completo en [openapi.yaml](../api/openapi.yaml).

## Modelo de datos (migraciones)

- `priorities`: P1 Crítica, P2 Alta, P3 Media (por defecto) y P4 Baja.
- `ticket_categories`: nombre único, descripción, grupo por defecto y activa o no. Datos iniciales: Hardware, Software, Red y conectividad, Cuentas y accesos, y Otros.
- `tickets`: tipo, título, descripción, estado, prioridad, categoría, solicitante, creador, grupo, responsable y fechas de resolución y cierre.
- `ticket_comments` (con `is_internal`), `ticket_attachments` (nombre original y nombre aleatorio en disco) y `ticket_history`.
- Nuevos permisos `tickets.create`, `tickets.handle`, `tickets.view_all` y `categories.manage`, con su asignación a los roles.
- Un grupo de soporte con tickets ya no se puede eliminar (`409 group_in_use`).

## Cómo comprobarlo a mano

```bash
docker compose up -d --build --wait
docker compose exec php composer migrate
docker compose exec -T php php bin/console app:demo-reset --force
```

Los datos de demostración incluyen 4 tickets en distintos estados y las categorías con su grupo por defecto. Contraseña de todas las cuentas: `Leviair.Demo.2026`.

1. Entra como `usuario@leviair.local` → «Tickets» muestra solo sus 3 tickets. Abre uno nuevo, adjunta un archivo y comprueba que no ve prioridad, grupo ni responsable.
2. En el ticket «Acceso a la carpeta compartida…», el usuario ve el comentario público pero no la nota interna.
3. Entra como `tecnico@leviair.local` (Soporte N1) → ve los tickets de su grupo. Abre el ticket nuevo, pulsa «Asignármelo», cambia la prioridad, añade una nota interna, pasa a «En curso» y resuélvelo con un comentario.
4. Vuelve como usuario → el ticket aparece «Resuelto». Puede cerrarlo o reabrirlo con un motivo.
5. Como usuario, abre la URL de un ticket ajeno (`/tickets/4`, del grupo Redes y Comunicaciones) → «El ticket no existe o no tienes acceso a él». La API responde `404`.
6. Entra como `supervisor@` → ve todos los tickets y puede cambiar el grupo.
7. Entra como `admin@` → «Categorías»: crea una, cámbiale el grupo por defecto, desactívala e intenta borrar una con tickets (no se permite).
8. Prueba a adjuntar un archivo `.exe` o un `.pdf` que en realidad no lo es → se rechaza.

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 182 pruebas, 3116 aserciones (70 nuevas) | ✅ |
| Cobertura de líneas del backend (`src/`) | 89,6 % (módulo de tickets entre 85 y 100 %) | ✅ |
| PHPStan nivel 8 y PHP-CS-Fixer | 0 errores | ✅ |
| Frontend: Vitest + MSW | 64 pruebas (12 nuevas) | ✅ |
| TypeScript estricto, ESLint y build de producción | Correcto | ✅ |
| Extremo a extremo: Playwright (Chromium) contra Docker | 8 escenarios (2 nuevos) | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Qué cubren las pruebas de backend:
- **unitarias:** `TicketPolicy` (acceso, transiciones por rol, plazo de reapertura, edición y notas internas) y los códigos `INC-`/`SOL-`;
- **ciclo de vida:** creación (grupo por defecto, prioridad, en nombre de otro), asignación y reasignación, cambio de grupo, cada transición con sus condiciones, comentarios obligatorios, ticket cerrado, historial y auditoría;
- **autorización:** `404` para tickets ajenos, campos de soporte rechazados al usuario, notas internas ocultas, técnico de otro grupo, asignación fuera del grupo y cambio de grupo solo para la supervisión;
- **listado:** visibilidad por rol, búsqueda por código y título, filtros, vistas, orden y paginación;
- **adjuntos:** subida y descarga, cabeceras, limpieza del nombre original (rutas, controles y caracteres de dirección Unicode), lista blanca, contenido que no corresponde a la extensión, tamaño, límite por ticket, CSRF y visibilidad;
- **categorías:** CRUD, nombre único, borrado con tickets y permisos.

Escenarios extremo a extremo nuevos:
- ciclo completo: el usuario abre un ticket con adjunto, el técnico se lo asigna, añade una nota interna y un comentario y lo resuelve, y el usuario lo cierra. Se comprueba también que la API no entrega la nota interna al usuario;
- alcance del usuario: solo ve sus tickets, recibe `404` en uno ajeno y `403` en las categorías.

## Limitaciones conocidas

> Las tres primeras se resuelven en la [fase 3](fase-3.md).

- No hay bandejas por grupo ni asignación automática: la cola del técnico es el listado con la vista «Sin asignar» o «Asignados a mí». Llegan en la fase 3, con la matriz de prioridad, los SLA y las notificaciones.
- Cuando el solicitante responde a un ticket `pending`, el estado no cambia solo; lo cambia el técnico.
- Los tickets resueltos no se cierran solos; se hará con el worker (fase 3).
- Los adjuntos no se pueden borrar ni marcar como internos: cualquiera con acceso al ticket los ve.
- No hay subcategorías ni valoración del servicio.
- Los archivos subidos están en `backend/storage/uploads` (o `UPLOADS_PATH`). En producción tendrán que estar en un volumen persistente con copia de seguridad (fase 7).
