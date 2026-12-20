# ADR 0008 · Inventario de activos: modelo, ciclo de vida, bloqueos y visibilidad cruzada

- **Estado:** aceptada
- **Fecha:** 2026-12-23
- **Relacionada con:**
  - [ADR 0001](0001-backend-slim4-por-capas.md) (capas);
  - [ADR 0005](0005-seguridad-de-autenticacion-y-autorizacion.md) (permisos);
  - [ADR 0006](0006-modelo-y-autorizacion-de-tickets.md) (visibilidad de los tickets).

## Contexto

La fase 4 añade el inventario de equipos: altas, asignaciones a personas, reparaciones, retiradas, ubicaciones, historial y vínculo con los tickets.

Hay que resolver cuatro cosas:

- cómo se modela el estado de un equipo;
- cómo se evita que dos personas lo entreguen a la vez;
- cómo se registra lo que pasa;
- cómo se cruzan activos y tickets sin que uno revele datos del otro a quien no debe verlos.

Restricciones:

- usar el sistema de permisos existente;
- no añadir infraestructura;
- evitar la sobreingeniería.

## Decisiones

### 1. Estado y responsable en la fila del activo, con un historial de entregas aparte

`assets` guarda el estado actual (`status`), el responsable (`assignee_id`) y la ubicación.

`asset_assignments` guarda cada entrega con:

- quién la hizo y cuándo;
- las notas;
- su devolución.

Una asignación está abierta mientras `returned_at` es nulo. El estado actual se lee sin reconstruir nada, y el historial de entregas se conserva completo.

### 2. Ciclo de vida en el dominio (`AssetStatus`)

| Acción | Desde | Resultado |
|---|---|---|
| Entregar o cambiar de responsable | `available`, `assigned` | `assigned` |
| Enviar a reparación | `available`, `assigned` | `in_repair`, conservando el responsable |
| Dar por reparado | `in_repair` | `assigned` si tiene responsable; si no, `available` |
| Devolver | con responsable | `available`, o sigue `in_repair` |
| Retirar | `available`, o `in_repair` sin responsable | `retired`, definitivo |

- El estado y el responsable no se aceptan en `PATCH`: solo cambian con su acción. Así cada cambio pasa por sus reglas, su registro en el historial y su auditoría.
- Las transiciones no válidas responden `409` con un código estable, por ejemplo `invalid_transition` o `asset_not_assignable`.
- La API devuelve en `allowed` lo que el usuario puede hacer, y la interfaz no lo deduce por su cuenta.

### 3. Concurrencia: bloqueo de la fila del activo

Cada operación que cambia un activo:

1. abre una transacción;
2. hace `SELECT … FOR UPDATE` sobre el activo;
3. evalúa las reglas sobre el estado bloqueado.

Dos entregas simultáneas se aplican una detrás de otra, y la segunda ve la primera, así que no hay dos asignaciones abiertas. Las pruebas de integración lo comprueban con dos conexiones MySQL reales.

Al vincular un activo a un ticket, se bloquea siempre primero el ticket y después el activo. Este orden fijo evita interbloqueos.

La unicidad del código y del número de serie la garantiza el índice único:

- la validación previa da un mensaje amable;
- el error `1062` de una carrera se traduce al mismo error de validación.

### 4. Integridad referencial `RESTRICT`

- Todas las claves externas del inventario son `RESTRICT`.
- Una ubicación o categoría con activos (retirados incluidos) no se borra: `409 catalog_in_use`. Se desactiva, y deja de ofrecerse en altas y entregas sin tocar los activos existentes.
- El servicio comprueba el uso antes de borrar y traduce el error `1451` por si hay una carrera.
- Los activos no se borran: se retiran.

### 5. Historial en una tabla propia, de solo lectura

`asset_history` registra cada cambio con autor, fecha, campo y valores antiguo y nuevo.

- Los campos usan los nombres de la API.
- La descripción y las notas se registran sin su contenido, como en los tickets.
- No hay ninguna ruta para editar ni borrar el historial.
- Cada operación también queda en `audit_logs` para el visor global de la fase 5.

### 6. Visibilidad cruzada con los tickets

Los vínculos están en `ticket_assets` (clave primaria `ticket_id, asset_id`).

Desde un activo:

- se listan solo los tickets que el usuario puede ver;
- la consulta reutiliza la misma regla de visibilidad del listado de tickets, no una regla nueva;
- un técnico no descubre así tickets de otros grupos.

Desde un ticket:

- quien tiene `assets.view` ve el estado y el responsable de los activos vinculados;
- el solicitante solo ve código, tipo, fabricante y modelo.

Los vínculos se registran en el historial del ticket (campo `asset`), no en el del activo. Si estuvieran en el historial del activo, mostrarían códigos de tickets que el lector quizá no puede ver.

Para vincular hace falta poder clasificar el ticket y tener `assets.view`. Al abrir un ticket, quien no tiene `assets.view` solo puede indicar los equipos que tiene asignados. Si el equipo no existe, es ajeno o está retirado, el mensaje es el mismo, para no revelar qué existe.

### 7. Permisos nuevos dentro del RBAC existente

| Permiso | Roles | Uso |
|---|---|---|
| `assets.view` | técnico, supervisor, administrador | Consultar el inventario |
| `assets.repair` | técnico, supervisor, administrador | Enviar a reparación y dar por reparado |
| `assets.manage` | supervisor, administrador | Altas, ediciones, entregas, devoluciones y retiradas |
| `asset_catalogs.manage` | administrador | Ubicaciones y categorías de activos |

`GET /assets/mine` solo necesita sesión: cada persona ve sus propios equipos, sin coste, proveedor ni notas.

El coste y el proveedor son datos de gestión: la ficha solo los incluye con `assets.manage`, y para el resto la línea de tiempo registra que cambiaron sin mostrar sus valores. No es un permiso nuevo, sino una regla de presentación sobre uno existente.

## Alternativas descartadas

- **Estado derivado solo del historial (event sourcing):** se descarta por su complejidad. Las consultas de listado y los filtros serían más caros y no aporta nada al alcance.
- **Bloqueo optimista con columna de versión:** obligaría a reintentar en el cliente. Como el conflicto es raro y la operación es corta, el bloqueo pesimista de una fila es más simple y da un error claro.
- **Borrado en cascada o `SET NULL` en catálogos:** perdería la trazabilidad de dónde estaba un equipo. Es mejor exigir que se desactive.
- **Vínculos ticket–activo en el historial del activo:** filtrarían códigos de tickets no visibles, o habría que filtrar el historial en cada lectura.
- **Roles específicos de inventario:** se descartan. Bastan cuatro permisos sobre los roles existentes, sin un sistema paralelo.

## Consecuencias

- **Positivas:**
  - reglas centralizadas y probadas por unidades;
  - sin carreras en entregas ni en vínculos;
  - historial fiable;
  - ningún dato de tickets se filtra a través del inventario.
- **Negativas:**
  - para ver en qué tickets aparece un activo hay que mirar su ficha, porque su línea de tiempo no lo muestra;
  - desactivar un usuario no devuelve automáticamente sus equipos, así que la devolución es manual.
