# Fase 4 · Inventario de activos

- **Versión:** 0.5.0
- **Estado:** completada. [PR #7](https://github.com/Sauravis/leviair/pull/7) integrada en `main` y etiqueta `v0.5.0`.
- **Decisiones:** [ADR 0008](../adr/0008-inventario-de-activos.md).

## Alcance

| Incluido | Excluido (fases posteriores o fuera de alcance) |
|---|---|
| Alta, edición, consulta y retirada de activos con código y número de serie únicos | Borrado físico de activos (se retiran) |
| Tipos, categorías, fabricante, modelo, compra, coste, garantía, ubicación y notas | Amortizaciones, contabilidad y contratos de mantenimiento |
| Búsqueda, filtros, orden y paginación | Importación y exportación masiva (CSV) |
| Entregas, cambios de responsable, devoluciones e historial de asignaciones | Firma o acta de entrega |
| Reparaciones y retiradas con reglas de transición | Órdenes de reparación con proveedores |
| Ubicaciones y categorías de activos con integridad referencial | Jerarquía de ubicaciones (sede › planta › sala) |
| Línea de tiempo de solo lectura y auditoría | Visor global de auditoría (fase 5) |
| Vínculo de activos con tickets en ambos sentidos | Descubrimiento automático de equipos en la red, CMDB y relaciones entre activos |
| «Mis equipos» para cualquier usuario | Avisos de fin de garantía y notificaciones de inventario |

## Reglas

### Estados

| Acción | Desde | Resultado | Permiso |
|---|---|---|---|
| Alta | — | `available` | `assets.manage` |
| Entregar o cambiar de responsable | `available`, `assigned` | `assigned` | `assets.manage` |
| Devolver | con responsable | `available` (o sigue `in_repair`) | `assets.manage` |
| Enviar a reparación | `available`, `assigned` | `in_repair`, conserva el responsable | `assets.repair` o `assets.manage` |
| Dar por reparado | `in_repair` | `assigned` si tiene responsable; si no, `available` | `assets.repair` o `assets.manage` |
| Retirar | `available`, o `in_repair` sin responsable | `retired`, definitivo | `assets.manage` |

Además:

- un equipo en reparación no se entrega (`409 asset_not_assignable`);
- un equipo retirado no se edita, entrega ni vincula (`409 asset_retired`);
- entregarlo a quien ya lo tiene responde `409 already_assigned`, y devolver uno sin responsable, `409 asset_not_assigned`;
- `PATCH /assets/{id}` rechaza `status` y `assigneeId`: solo cambian con sus acciones;
- solo se entrega a usuarios activos, y solo se eligen ubicaciones y categorías activas.

### Validación

- **Código de inventario:**
  - obligatorio, de hasta 40 caracteres, y se guarda en mayúsculas;
  - letras, números, `-`, `.`, `_` o `/`, sin espacios;
  - único sin distinguir mayúsculas ni acentos.
- **Número de serie:** opcional y único con la misma regla.
- **Fechas:** formato `AAAA-MM-DD` estricto. La compra no puede ser futura y la garantía no puede terminar antes de la compra.
- **Coste:** de 0 a 99 999 999,99 €, con dos decimales como máximo. El formulario admite coma decimal.
- **Textos:** hasta 2000 caracteres en descripción y notas, y 500 en las notas de entrega y devolución.

### Historial

- **Línea de tiempo del activo:**
  - alta;
  - cada campo editado, con su valor antiguo y nuevo (la descripción y las notas, sin contenido);
  - estado;
  - responsable;
  - ubicación.
- **Historial de asignaciones:** quién entregó, a quién, cuándo y con qué notas, y quién lo recogió.
- Nada se puede editar ni borrar desde la aplicación. Cada operación queda también en la auditoría (`asset.*`, `ticket.asset_linked` y `ticket.asset_unlinked`).

### Activos y tickets

- **Al abrir un ticket:**
  - el usuario marca los equipos que tiene asignados;
  - el soporte, con `assets.view`, puede indicar cualquier equipo no retirado;
  - el máximo es de 10.
- **En la ficha del ticket**, quien puede clasificarlo y tiene `assets.view` vincula y desvincula activos (`allowed.linkAssets`). El ticket no puede estar cerrado. El cambio queda en el historial del ticket.
- **En la ficha del activo** aparecen solo los tickets que el usuario puede ver, con la misma regla que el listado de tickets.
- **El solicitante** ve de sus activos vinculados solo el código, el tipo, el fabricante y el modelo.

### Datos de compra

El coste y el proveedor solo los ve quien gestiona el inventario (`assets.manage`). El técnico consulta la ficha sin esos campos, y en la línea de tiempo ve que cambiaron, pero no sus valores. La fecha de compra y la garantía siguen visibles, porque las necesita para tramitar reparaciones.

## Roles y permisos

| Acción | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| Ver sus propios equipos («Mis equipos») | ✓ | ✓ | ✓ | ✓ |
| Indicar sus equipos al abrir un ticket | ✓ | ✓ | ✓ | ✓ |
| Consultar el inventario y las fichas (`assets.view`) | | ✓ | ✓ | ✓ |
| Enviar a reparación y dar por reparado (`assets.repair`) | | ✓ | ✓ | ✓ |
| Vincular activos a tickets que puede clasificar | | ✓ | ✓ | ✓ |
| Dar de alta, editar, entregar, devolver y retirar (`assets.manage`) | | | ✓ | ✓ |
| Gestionar ubicaciones y categorías de activos (`asset_catalogs.manage`) | | | | ✓ |

## API

| Método y ruta | Permiso |
|---|---|
| `GET /assets/mine` | Sesión iniciada |
| `GET /assets`, `GET /assets/catalog`, `GET /assets/{id}` | `assets.view` |
| `GET /assets/assignable-users`, `POST /assets`, `PATCH /assets/{id}` | `assets.manage` |
| `POST /assets/{id}/assign`, `POST /assets/{id}/return` | `assets.manage` |
| `POST /assets/{id}/status` | `assets.repair` o `assets.manage` (retirar: `assets.manage`) |
| `GET`, `POST /asset-categories`, `PATCH`, `DELETE /asset-categories/{id}` | `asset_catalogs.manage` |
| `GET`, `POST /locations`, `PATCH`, `DELETE /locations/{id}` | `asset_catalogs.manage` |
| `POST /tickets/{id}/assets`, `DELETE /tickets/{id}/assets/{assetId}` | Clasificar el ticket y `assets.view`. Un ticket no visible responde `404` |

Cambios en recursos existentes:

- el detalle del ticket incluye `assets` y `allowed.linkAssets`;
- `POST /tickets` admite `assetIds`;
- el historial del ticket tiene el campo `asset`.

Detalle completo en [openapi.yaml](../api/openapi.yaml) (versión 0.5.0).

## Modelo de datos (migraciones)

- `asset_categories` y `locations`:
  - nombre único, descripción y activa;
  - incluye cuatro categorías iniciales: Puesto de trabajo, Movilidad, Impresión e Infraestructura.
- `assets`:
  - `code` y `serial_number` únicos;
  - tipo, categoría, fabricante, modelo y descripción;
  - estado, ubicación y responsable;
  - compra, proveedor, coste (`DECIMAL(10,2)`), fin de garantía y notas;
  - autor, fecha de retirada y marcas de tiempo;
  - índices por estado, categoría, ubicación y responsable.
- `asset_assignments`: activo, persona, quién entrega y cuándo, notas, y quién recoge y cuándo.
- `asset_history`: activo, autor, campo, valor antiguo y nuevo, y fecha.
- `ticket_assets`: clave primaria `(ticket_id, asset_id)`, quién vincula y cuándo.
- Permisos `assets.view`, `assets.repair`, `assets.manage` y `asset_catalogs.manage`, con su asignación a roles.

Todas las claves externas del inventario son `RESTRICT`: una ubicación o categoría con activos no se borra (`409 catalog_in_use`).

## Cómo comprobarlo a mano

```bash
docker compose up -d --build --wait
docker compose exec php composer migrate
docker compose exec -T php php bin/console app:demo-reset --force
```

1. Entra como `usuario@leviair.local` y abre «Mis equipos»: aparecen el portátil `POR-0001` y el monitor `MON-0001`. Al abrir un ticket, puedes marcarlos como afectados. `/activos` responde «Acceso denegado».
2. Como `supervisor@`, abre «Activos»:
   - filtra por estado o ubicación y abre `POR-0002`: verás su historial de entregas (de Sergio a Teresa);
   - da de alta un equipo, entrégalo, cámbialo de responsable y regístralo devuelto. La línea de tiempo recoge cada paso.
3. Como `tecnico@`:
   - abre `IMP-0001`, que está en reparación, y dalo por reparado;
   - en un ticket de su grupo, vincula `MON-0001`, abre el activo y comprueba que el ticket aparece en «Tickets relacionados».
4. Como `admin@`, en «Ubicaciones»:
   - crea y borra una ubicación;
   - intentar borrar «Almacén de Sistemas» responde que tiene activos; desactívala y deja de ofrecerse en las altas.

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 297 pruebas (61 nuevas) | ✅ |
| Cobertura de líneas del backend (`src/`) | 90,3 % (inventario entre 89 y 100 %) | ✅ |
| PHPStan nivel 8 y PHP-CS-Fixer | 0 errores | ✅ |
| Frontend: Vitest + MSW | 86 pruebas (12 nuevas) | ✅ |
| TypeScript estricto, ESLint y build de producción | Correcto | ✅ |
| Extremo a extremo: Playwright (Chromium) contra Docker | 14 escenarios (3 nuevos) | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Qué cubren las pruebas de backend:

- **unitarias:**
  - todas las transiciones de `AssetStatus`, válidas y no válidas;
  - validación de fechas e importes;
  - la política de vínculos con tickets;
- **CRUD y validación:**
  - campos obligatorios, formatos y límites;
  - código y número de serie duplicados, también con otras mayúsculas;
  - fechas incoherentes;
  - `status` y `assigneeId` rechazados en `PATCH`;
  - activo retirado no editable;
  - filtros, orden y paginación;
- **asignaciones:**
  - entrega, cambio de responsable y devolución, con el historial de asignaciones;
  - entrega a un usuario inactivo;
  - en reparación no se entrega;
  - un equipo reparado vuelve a su responsable;
  - retirada solo sin responsable;
- **permisos por rol:**
  - usuario, técnico, supervisor y administrador en cada ruta;
  - «Mis equipos» solo con los propios y sin datos internos;
  - sesión y token CSRF;
- **catálogos:**
  - nombres únicos;
  - borrado bloqueado con activos, también retirados;
  - categorías y ubicaciones inactivas rechazadas;
- **historial:** cada operación deja su entrada en la línea de tiempo y en la auditoría;
- **datos de compra:** el técnico no recibe el coste ni el proveedor, ni en la ficha, ni en la línea de tiempo, ni en el listado;
- **permisos revocados:** quitar un permiso a un rol surte efecto en la siguiente petición;
- **tickets:**
  - vincular y desvincular, duplicados, retirados, máximo de 10 y ticket cerrado;
  - un ticket no visible responde `404`;
  - la ficha del activo no muestra tickets ajenos;
  - el solicitante solo indica equipos propios y ve los datos básicos;
- **concurrencia** (dos conexiones MySQL reales):
  - dos entregas simultáneas del mismo equipo se aplican una detrás de otra y dejan una sola asignación abierta;
  - no se retira un equipo mientras otra persona lo entrega;
  - el índice único impide dos altas simultáneas con el mismo código.

Escenarios extremo a extremo nuevos:

- la supervisión da de alta un portátil, lo entrega y lo recibe devuelto. El usuario lo ve en «Mis equipos», sin coste, y no puede abrir el inventario;
- el usuario indica su portátil al abrir un ticket. El técnico vincula otro equipo y ve el ticket desde la ficha del activo;
- la administración crea y borra una ubicación y no puede borrar una que está en uso.

## Revisión de seguridad y permisos

| Punto | Comprobación |
|---|---|
| Autorización en el backend | Cada ruta exige su permiso con el middleware existente, y las reglas por activo o ticket están en el servicio. La interfaz solo oculta lo que la API ya prohíbe |
| Fuga de tickets por el inventario | La ficha del activo filtra los tickets con la regla de visibilidad de los tickets. Los vínculos no aparecen en la línea de tiempo del activo |
| Fuga de activos por los tickets | El solicitante solo ve los datos básicos de sus equipos vinculados. Al abrir un ticket, si un equipo es ajeno, no existe o está retirado, el mensaje es el mismo |
| Asignación masiva | `PATCH` solo acepta los campos editables. Estado y responsable cambian solo con sus acciones |
| Inyección SQL | Todas las consultas son preparadas. El orden y los filtros usan listas blancas, y los comodines de la búsqueda se escapan |
| Carreras | Hay bloqueo de fila del activo (y del ticket antes que del activo) en cada cambio, e índices únicos con traducción del error `1062` |
| CSRF y sesión | Las rutas nuevas heredan la sesión, el token CSRF y la comprobación de `Origin` |
| Datos de «Mis equipos» | Se devuelven sin coste, proveedor ni notas |
| Coste y proveedor | Solo con `assets.manage`, en la ficha y en los valores de la línea de tiempo (corregido en la revisión final; antes los veía todo el que tenía `assets.view`) |
| Propiedad al abrir un ticket | Dentro de la transacción se vuelve a comprobar que el equipo sigue asignado a quien abre el ticket, para cubrir un cambio de responsable simultáneo |

## Limitaciones conocidas

- **Carrera de duplicados sin prueba:** el error `1062` por una carrera entre dos altas con el mismo código se traduce a un error de validación, pero esa rama no tiene prueba, porque no se puede provocar en una sola conexión.
- **Usuarios desactivados:** desactivar un usuario no devuelve sus equipos, así que la devolución se registra a mano. Sus equipos siguen visibles con el filtro por responsable.
- **Avisos:** no hay notificaciones de inventario, como entregas o fin de garantía.
- **Tickets en la línea de tiempo:** por diseño, los vínculos con tickets no aparecen en la línea de tiempo del activo. Se consultan en «Tickets relacionados».
- **Máximo por ticket:** un ticket admite como máximo 10 activos.
- **Catálogo borrado durante un cambio:** si una ubicación o categoría se borra justo mientras se asigna a un activo, la clave externa impide el dato incoherente, pero la petición perdedora recibe un error genérico en vez de uno de validación.
- **Ubicaciones planas:** las ubicaciones no tienen jerarquía.
