# ADR 0006 · Modelo de tickets, visibilidad y adjuntos

- **Estado:** aceptada
- **Fecha:** 2026-12-20
- **Relacionada con:** [ADR 0001](0001-backend-slim4-por-capas.md) (capas) y [ADR 0005](0005-seguridad-de-autenticacion-y-autorizacion.md) (permisos y CSRF)

## Contexto

En la fase 2 llegan los tickets: el usuario final abre incidencias y solicitudes desde el portal y el personal de soporte las atiende. Hay que decidir:

- quién ve cada ticket;
- quién puede cambiar qué campo y a qué estado;
- cómo se identifica un ticket ante el usuario;
- cómo se suben y descargan archivos sin abrir una vía de ataque.

Todo ello sin adelantar la asignación automática ni los SLA de la fase 3.

## Decisiones

### 1. Permisos de ruta y política por ticket

Los permisos de la base de datos dicen **qué puede hacer cada rol en general**:

| Permiso | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| `tickets.create`: abrir tickets y ver los propios | ✓ | ✓ | ✓ | ✓ |
| `tickets.handle`: atender tickets de sus grupos | | ✓ | ✓ | ✓ |
| `tickets.view_all`: ver y redistribuir todos los tickets | | | ✓ | ✓ |
| `categories.manage`: gestionar categorías | | | | ✓ |

Lo que se puede hacer con **un ticket concreto** lo decide `TicketPolicy`, una clase de dominio sin estado que solo recibe el ticket y el actor (usuario, permisos y grupos). Calcula un nivel de acceso:

| Nivel | Quién | Qué ve |
|---|---|---|
| `Staff` | Con `tickets.view_all`, o con `tickets.handle` si el ticket es de uno de sus grupos o lo tiene asignado | Todo, notas internas incluidas |
| `Requester` | Solicitante o quien lo abrió en su nombre | El ticket sin notas internas |
| `None` | Cualquier otro | Nada: la API responde `404` |

- **`404` en lugar de `403`** cuando no hay acceso: así no se revela que el ticket existe. El listado filtra en SQL con las mismas reglas.
- **Permisos por campo** en `PATCH /tickets/{id}`. Título y descripción los edita el personal con acceso mientras el ticket no esté cerrado, y el solicitante solo mientras siga en `new`. Tipo, categoría, prioridad y responsable los cambia el personal con acceso. El grupo solo lo cambia la supervisión. Si se envía un campo sin permiso, la petición entera falla con `403`.
- El detalle devuelve `allowed` (editar, clasificar, cambiar el grupo, estados posibles, comentar, notas internas y adjuntar), calculado con la misma política. La SPA lo usa para mostrar u ocultar controles, pero **el backend vuelve a comprobarlo todo**.
- Todos los cambios bloquean la fila (`SELECT … FOR UPDATE`) dentro de una transacción. Así, dos técnicos que actúan a la vez no pisan el estado ni el responsable del otro.

### 2. Estados

```
new ─(asignar)→ assigned ─→ in_progress ⇄ pending
                    │             │
                    └─────────────┴─→ resolved ─→ closed
                                         │
                                         └─→ reopened ─→ in_progress / pending / resolved
```

- `new` y `assigned` no se eligen a mano: dependen de que haya responsable. Asignar a otra persona deja el ticket en `assigned` (salvo si estaba `pending`) y quitarla lo devuelve a `new`.
- `in_progress`, `pending` y `resolved` exigen responsable, y un ticket resuelto no puede quedarse sin él.
- `resolved` y `reopened` exigen un comentario, que se guarda como comentario público para que el solicitante sepa qué se hizo o por qué se reabre.
- El solicitante cierra el ticket (confirma la solución) o lo reabre en los 7 días siguientes a la resolución (`TicketPolicy::REOPEN_DAYS`). El personal también puede cerrar o reabrir un ticket resuelto, sin plazo.
- Desde `new`, `assigned` o `reopened`, el personal pasa directamente a `in_progress`, `pending` o `resolved`.
- `closed` es definitivo: no admite cambios, comentarios ni adjuntos (`409 ticket_closed`).
- Las transiciones válidas para cada actor las da `TicketPolicy::statusTargets()`. Cualquier otra se rechaza con `409 invalid_transition`.

### 3. Código visible derivado del id

El código (`INC-000042` para incidencias, `SOL-000042` para solicitudes) se **calcula** a partir del tipo y del id; no se guarda. Así no hace falta una secuencia ni una columna única que mantener. La búsqueda acepta el código completo o solo el número.

Si se cambia el tipo de un ticket, cambia su prefijo pero no el número, de modo que sigue siendo reconocible.

### 4. Historial y auditoría separados

- `ticket_history` guarda cada cambio de campo con su valor anterior y el nuevo, ya legibles (nombres de responsable, grupo o categoría en el momento del cambio). Lo ve cualquiera con acceso al ticket y se muestra junto a los comentarios en una única línea de tiempo.
- `audit_logs` (de la fase 1) registra además `ticket.created`, `ticket.updated`, `ticket.status_changed`, `ticket.attachment_added` y `category.*` con la IP y el agente de usuario, para el visor de auditoría de la fase 5.
- No se guarda el contenido anterior de la descripción en el historial: solo consta que cambió.

### 5. Adjuntos

- Se guardan **fuera de la raíz web**, en `UPLOADS_PATH` (por defecto `backend/storage/uploads`), con un nombre aleatorio de 64 caracteres hexadecimales. El nombre original solo se guarda en la base de datos. Antes se le quitan las rutas, los caracteres de control y los de formato Unicode (como U+202E, que invierte la dirección del texto y permitiría disfrazar la extensión).
- Lista blanca de extensiones (imágenes, PDF, texto, CSV, Office, OpenDocument y ZIP). Además, el contenido se comprueba con `finfo`: el tipo MIME detectado debe corresponder a la extensión y se guarda el MIME canónico, no el que envía el navegador.
- Límites: 10 MiB por archivo (`413`) y 20 por ticket (`409 attachment_limit`). Nginx (`client_max_body_size 12m`) y PHP (`upload_max_filesize = 10M`) están configurados de forma coherente.
- Se descargan solo a través de `GET /tickets/{id}/attachments/{attachmentId}`, que aplica la misma visibilidad que el ticket. Se responde siempre con `Content-Disposition: attachment` (nombre UTF-8 según RFC 5987) y `X-Content-Type-Options: nosniff`, para que el navegador nunca interprete un archivo como HTML.
- Si la inserción en la base de datos falla, se borra el archivo ya guardado.

### 6. Excepción multipart en el guardián de peticiones

`RequestGuardMiddleware` exige JSON en `POST`, `PUT` y `PATCH` como defensa CSRF en profundidad (ADR 0005). Subir archivos requiere `multipart/form-data`, que un formulario HTML de otro sitio sí puede enviar.

Por eso la excepción es mínima:
- solo para `POST` y solo en la ruta exacta `/api/v1/tickets/{id}/attachments`;
- el token `X-CSRF-Token` sigue siendo obligatorio, y un formulario de otro sitio no puede añadir cabeceras;
- la comprobación de `Origin` se mantiene.

### 7. Catálogos simples

- `priorities` es una tabla (P1 Crítica a P4 Baja) y no un enum, para que la matriz impacto × urgencia de la fase 3 pueda apuntar a ella. Por ahora la prioridad la elige el personal; el usuario no la ve al abrir un ticket y se asigna `P3`.
- `ticket_categories` tiene un grupo por defecto: si no se indica grupo, el ticket va a ese grupo. Es el único enrutamiento de esta fase. Las categorías con tickets no se borran: se desactivan.

## Alternativas descartadas

- **Responder `403`** a un ticket ajeno: permite enumerar los ids existentes.
- **ACL por ticket** (tabla de permisos por fila): innecesaria. Las reglas dependen solo del solicitante, el grupo y el responsable, y la política es más fácil de probar.
- **Código guardado con secuencia propia:** añade una columna, un índice único y la gestión de la concurrencia sin ninguna ventaja hoy.
- **Adjuntos en la base de datos (BLOB)** o **servidos directamente por Nginx**: el primero infla las copias de seguridad y el segundo se salta la comprobación de permisos.
- **Subida en base64 dentro de JSON:** evitaría la excepción multipart, pero aumenta el tamaño un 33 % y obliga a cargar el archivo entero en memoria.

## Consecuencias

- La SPA no decide nada por su cuenta: muestra lo que indica `allowed`, y las pruebas de API cubren cada regla con los cuatro roles.
- Cambiar quién atiende qué solo exige tocar `TicketPolicy` y sus pruebas.
- La fase 3 (bandejas, matriz de prioridad, SLA y notificaciones) se apoya en `priorities`, `group_id`, `assignee_id` y `ticket_history` sin migraciones destructivas.
- `UPLOADS_PATH` debe estar en un volumen persistente con copia de seguridad en producción (fase 7).
