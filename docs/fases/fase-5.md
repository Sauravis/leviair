# Fase 5 · Auditoría y trazabilidad

- **Versión:** 0.6.0
- **Estado:** completada. [PR #8](https://github.com/Sauravis/leviair/pull/8) integrada en `main` y etiqueta `v0.6.0`.
- **Decisiones:** [ADR 0009](../adr/0009-auditoria-protegida.md).

## Alcance

| Incluido | Excluido (fases posteriores o fuera de alcance) |
|---|---|
| Visor de auditoría para la administración: filtros, paginación y detalle | SIEM, correlación de eventos, alertas y paneles de seguridad |
| API de consulta y catálogo de acciones | Exportación del registro (CSV, syslog) |
| Registro protegido en MySQL: nadie lo modifica y solo la retención borra | Cadena de hashes o almacenamiento inmutable externo (WORM) |
| Retención configurable (365 días por defecto) en el mantenimiento del worker | Archivado de las entradas caducadas antes de borrarlas |
| Auditoría de inicios de sesión fallidos y bloqueos | Auditoría de lecturas y de accesos denegados (`403`) |
| Origen explícito de cada entrada: usuario, sistema o anónimo | Separar las credenciales de migración del contenedor de ejecución (fase 7) |
| Catálogo único y normalizado de acciones y tipos de entidad | Reescribir las entradas antiguas (se traducen al leer) |
| Corrección de la auditoría de las políticas SLA | |
| Enlaces «Ver auditoría» desde las fichas de usuarios, tickets y activos | |

## Roles y permisos

| Acción | Usuario | Técnico | Supervisor | Administrador |
|---|:-:|:-:|:-:|:-:|
| Consultar el registro de auditoría (`audit.view`) | | | | ✓ |

- El permiso nuevo se asigna solo al rol administrador con la migración `AddAuditPermission`.
- La interfaz muestra la entrada «Auditoría» del menú y los enlaces «Ver auditoría» solo con `audit.view`; la API lo exige en las tres rutas.

## Qué se audita

| Módulo | Acciones | Origen |
|---|---|---|
| Acceso (`auth`) | `login`, `logout`, `password_changed`, `password_reset` | Usuario |
| | `login_failed` (motivo `unknown_account`, `wrong_password` o `inactive_account`), `locked` (alcance `email` o `ip`), `password_reset_requested` | Anónimo |
| Usuarios (`user`) | `created`, `updated`, `password_set`, `sessions_revoked` | Usuario (o sistema, si el alta es por consola) |
| Departamentos, grupos de soporte, categorías de tickets | `created`, `updated`, `deleted` | Usuario |
| Tickets (`ticket`) | `created`, `updated`, `status_changed`, `attachment_added`, `asset_linked`, `asset_unlinked` | Usuario |
| | `auto_closed`, `sla_breached`, y `status_changed` al reactivarse por la respuesta del solicitante | Sistema |
| Políticas SLA (`sla_policy`) | `updated`, sobre la prioridad (antes `sla.updated` sobre `priority`) | Usuario |
| Inventario (`asset`) | `created`, `updated`, `assigned`, `reassigned`, `returned`, `status_changed` | Usuario |
| Categorías de activos y ubicaciones | `created`, `updated`, `deleted` | Usuario |

Cada entrada guarda la fecha, el origen, el autor (si lo hay), la entidad, la IP, el navegador y los valores anteriores y nuevos. **Nunca** guarda contraseñas, hashes, tokens ni el correo escrito en un inicio de sesión fallido.

Las acciones del worker y de la consola se guardan sin IP (no corresponden a ninguna petición) y con el agente `leviair-console`; hasta la versión 0.6.0 llevaban `127.0.0.1`. La reactivación por respuesta del solicitante es del sistema, pero conserva la IP y el navegador de la petición, y guarda quién la provocó (`triggeredBy`).

## API

| Método y ruta | Permiso |
|---|---|
| `GET /audit` | `audit.view` |
| `GET /audit/catalog` | `audit.view` |
| `GET /audit/{id}` | `audit.view` |

Filtros de `GET /audit`:

- **Cerrados:** `module`, `action`, `entityType` y `actorType` deben estar en el catálogo.
- **Ids:** `entityId` (exige `entityType`) y `actorId` son enteros positivos.
- **`ip`:** debe ser una dirección IPv4 o IPv6 válida.
- **Fechas:** `from` y `to` en formato `AAAA-MM-DD`; `to` incluye el día completo. El intervalo no puede superar 366 días.
- Cualquier otro valor responde `422` con el error en su campo.

El listado no incluye los valores ni el navegador. El detalle sí, con las claves sensibles mostradas como `[oculto]`, y con `legacyAction` si la entrada se guardó con un código antiguo.

Cambio en un recurso existente: `PATCH /sla/policies/{code}` se audita como `sla_policy.updated`, con el id de la prioridad.

Detalle completo en [openapi.yaml](../api/openapi.yaml) (versión 0.6.0).

## Modelo de datos y configuración

- **Migración `HardenAuditLogs`:**
  - columna `actor_type` (`user`, `system`, `anonymous`; nula en las entradas anteriores, que se resuelven al leer);
  - índice `(created_at, id)` para el listado y la retención;
  - clave externa `user_id` de `SET NULL` a `RESTRICT`: las cascadas no activan triggers.
- **Migración `AddAuditPermission`:** permiso `audit.view` para el administrador.
- **Aprovisionamiento** (`docker/mysql/provision-accounts.sh`, como `root`): cuentas de la aplicación y de retención con los permisos exactos (revoca antes los que hubiera), los triggers `audit_logs_no_update` y `audit_logs_retention_only`, y la comprobación de que no hay cuentas anónimas ni permisos PROXY.
- **Variables nuevas** (ver `.env.example`):

| Variable | Por defecto | Uso |
|---|---|---|
| `DB_APP_USERNAME`, `DB_APP_PASSWORD` | `leviair_app`, obligatoria | Cuenta de la API y el worker |
| `DB_RETENTION_USERNAME`, `DB_RETENTION_PASSWORD` | `leviair_retention`, vacía | Cuenta de la purga; vacía, la purga se omite |
| `AUDIT_RETENTION_DAYS` | `365` | Entre 30 y 3650; fuera de rango la aplicación no arranca |

`DB_USERNAME` y `DB_PASSWORD` siguen siendo la cuenta propietaria, que ahora solo usan las migraciones, `app:demo-reset` y la preparación de las pruebas.

**Credenciales por contenedor:**

| Contenedor | Aplicación | Retención | Propietaria | `root` |
|---|:-:|:-:|:-:|:-:|
| `php` (API) | ✓ | | | |
| `worker` | ✓ | ✓ | | |

Las migraciones, `app:demo-reset` y las pruebas reciben la contraseña propietaria (y las pruebas, la de retención) solo para ese proceso, con `docker compose exec -e`. Los `make` lo hacen solos; sin `make`, ver la [guía de desarrollo](../desarrollo.md#cuentas-de-mysql).

## Cómo comprobarlo a mano

```bash
# Si el volumen de MySQL es anterior a la fase 5, añade antes las variables nuevas a .env
docker compose up -d --build --wait
make migrate migrate-test
make demo
```

1. Sin sesión, intenta entrar como `usuario@leviair.local` con una contraseña incorrecta.
2. Entra como `admin@leviair.local` y abre «Auditoría»:
   - filtra por el módulo «Acceso» y la acción «Inicio de sesión fallido»: aparece la entrada, con origen «Anónimo» y la cuenta de Ulises como entidad;
   - abre el detalle: el motivo es `wrong_password` y no aparece el correo escrito.
3. Abre un ticket o un activo y pulsa «Ver auditoría»: el listado se filtra por esa entidad.
4. Como `supervisor@`, «Auditoría» no aparece en el menú y `/auditoria` responde «Acceso denegado».
5. Comprueba la protección desde MySQL:

   ```bash
   docker compose exec mysql sh -c 'mysql -u"$DB_APP_USERNAME" -p"$DB_APP_PASSWORD" leviair -e "DELETE FROM audit_logs LIMIT 1"'
   # ERROR 1644 (45000): Solo la retención puede borrar entradas de auditoría.
   docker compose exec mysql sh -c 'mysql -u"$DB_APP_USERNAME" -p"$DB_APP_PASSWORD" leviair -e "TRUNCATE audit_logs"'
   # ERROR 1142 (42000): DROP command denied to user 'leviair_app'…
   ```

6. Comprueba el reparto de credenciales y la purga real: `sh docker/ci/check-audit-isolation.sh` (crea una entrada vencida y comprueba que la API no la puede borrar y el worker sí la purga).

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 351 pruebas (54 nuevas) | ✅ |
| Cobertura de líneas del backend (`src/`) | 91,0 % (módulo de auditoría entre 98,9 y 100 %) | ✅ |
| PHPStan nivel 8 y PHP-CS-Fixer | 0 errores | ✅ |
| Frontend: Vitest + MSW | 97 pruebas (11 nuevas) | ✅ |
| TypeScript estricto, ESLint y build de producción | Correcto | ✅ |
| Extremo a extremo: Playwright (Chromium) contra Docker | 16 escenarios (2 nuevos) | ✅ |
| Credenciales por contenedor y purga real (`docker/ci/check-audit-isolation.sh`) | Correcto | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Pruebas nuevas del backend:

- **protección en MySQL** (`AuditProtectionTest`, con conexiones reales y datos confirmados):
  - la aplicación no puede modificar ni borrar entradas (`1644`), ni hacer `TRUNCATE`, `DROP TRIGGER`, `ALTER`, `DROP TABLE` o `CREATE` (`1142`);
  - la cuenta propietaria tampoco puede modificar ni borrar fila a fila;
  - la cuenta de retención solo borra en `audit_logs`: no modifica, no inserta y no toca otras tablas, ni puede hacer `TRUNCATE`, `DROP TRIGGER`, `ALTER` o `DROP TABLE`;
  - `USER()` identifica la cuenta real de cada conexión (aplicación, propietaria y retención);
  - con la configuración de la API (sin contraseñas de retención ni propietaria) no se obtiene la conexión de retención, el `DELETE` falla y la purga no borra nada; con la del worker, la misma entrada se purga;
  - la purga borra solo lo que supera el plazo (366 días se borra, 365 se conserva);
  - sin cuenta de retención la purga se omite, y configurada con las credenciales de la aplicación falla con `1644`;
- **registro** (`AuditLoggerTest`): origen explícito, rechazo de acciones fuera del catálogo o con otra entidad, y un usuario con entradas no se puede borrar (`1451`);
- **catálogo** (`AuditCatalogTest`): cada llamada al registro de `src/` está en el catálogo con su entidad, y los códigos antiguos se traducen;
- **rastro** (`AuditTrailTest`): inicios de sesión fallidos con su motivo y sin el correo escrito; bloqueo por correo y por IP registrado una sola vez; cierre de sesión; recuperación de contraseña sin el token ni la contraseña en el registro; contraseña asignada; grupos, departamentos, categorías de activos y ubicaciones; política SLA; cierre automático como sistema;
- **visor** (`AuditViewerTest`): `401` y `403` para cada rol sin `audit.view` en las tres rutas; orden, paginación y nombres de las entidades; cada filtro; 12 filtros no válidos responden `422`; valores sensibles ocultos en el detalle; entradas antiguas con su código actual;
- **configuración** (`AuditSettingsTest`, `DatabaseSettingsTest`): plazo por defecto, límites y valores fuera de rango; la propietaria y la de retención solo existen con su contraseña, y la de la aplicación es obligatoria.

Prueba nueva del frontend: dos filtros cambiados antes de volver a renderizar no se pierden (corrección de la revisión final).

Escenarios extremo a extremo nuevos:

- la administración encuentra un inicio de sesión fallido filtrando por módulo, acción y origen, abre el detalle (sin el correo ni la contraseña escritos) y vuelve al listado con los filtros intactos;
- la supervisión no ve la auditoría en el menú y `/auditoria` le responde «Acceso denegado».

## Revisión de seguridad y permisos

| Punto | Comprobación |
|---|---|
| Borrado solo por la retención | Trigger `BEFORE DELETE` que compara `USER()`, la cuenta con la que se autenticó la conexión. Ninguna sentencia de la sesión la cambia, a diferencia de una variable `@...` |
| Modificación | Trigger `BEFORE UPDATE` que falla siempre, para cualquier cuenta |
| Saltarse los triggers | `TRUNCATE` exige `DROP`, que la aplicación no tiene; las cascadas de claves externas no activan triggers, así que `user_id` pasa a `RESTRICT`; PDO sin preparación emulada no ejecuta sentencias apiladas |
| Quitar la protección | La aplicación no tiene `TRIGGER`, `DROP`, `ALTER` ni `CREATE` |
| Acceso | Solo `audit.view` (administración). La interfaz oculta el menú y los enlaces, pero la autorización la hace la API |
| Filtros | Valores cerrados del catálogo, enteros, IP validada y fechas estrictas con un intervalo máximo; `422` en cualquier otro caso. Consultas preparadas |
| Contraseñas, tokens y secretos | No se registran. Al leer, las claves sensibles se muestran como `[oculto]` como defensa en profundidad |
| Datos personales | El inicio de sesión fallido no guarda el correo escrito (podría ser una contraseña tecleada en el campo equivocado). La IP y el navegador se conservan como máximo el plazo de retención |
| Volumen de los intentos fallidos | Lo acota el límite de intentos: el bloqueo responde `429` antes de registrar, así que hay como mucho 20 entradas por IP cada 15 minutos y una de bloqueo |
| Oráculo de tiempo | El coste es el mismo exista o no la cuenta, como antes |
| Retención efectiva | La purga borra por lotes por clave primaria, sin bloquear las inserciones en curso. Una prueba comprueba el límite exacto de días |
| XSS en el visor | Los valores se muestran como texto (React escapa); nunca como HTML |
| Credenciales en los contenedores (revisión final) | **Corregido:** la API y el worker recibían todas las contraseñas de `.env`, también la de `root` (accesible por la red de Docker). Ahora la API solo tiene la de la aplicación y el worker, además, la de retención. Desde la API, conectar como retención, propietaria o `root` responde `1045` |
| Permisos de más (revisión final) | **Corregido:** el aprovisionamiento solo añadía permisos. Ahora revoca antes los que hubiera, así un `GRANT` antiguo o manual no sobrevive |
| Suplantación en `USER()` (revisión final) | Verificado con las cuentas reales: dentro del trigger, `USER()` es quien ejecuta y `CURRENT_USER()` el definer (`root@localhost`). El aprovisionamiento falla si hay cuentas anónimas o permisos PROXY, los dos casos en que `USER()` podría no ser la cuenta autenticada |

## Limitaciones conocidas

Pendientes para la fase 7 (producción), detallados en el [ADR 0009](../adr/0009-auditoria-protegida.md#consecuencias):

- **Código compartido y escribible:** en desarrollo, `./backend` se monta con escritura en la API y en el worker. Quien ejecute código en la API podría cambiar el código que ejecuta el worker (con la contraseña de retención) o una migración (con la propietaria). En producción, el código irá en la imagen y en solo lectura.
- **Migraciones y pruebas dentro del contenedor de la API:** reciben la contraseña propietaria solo durante el comando, pero el proceso corre en el mismo contenedor. En producción, las migraciones irán en un contenedor de un solo uso.
- **`root@%` y el puerto 3307 publicado en `127.0.0.1`:** ningún contenedor de la aplicación tiene ya la contraseña de `root`. En producción: `MYSQL_ROOT_HOST=localhost` y sin puerto publicado.
- **La retención puede borrar cualquier entrada**, no solo las vencidas. Mejora posible: exigir una antigüedad mínima en el trigger.
- **La aplicación puede insertar entradas falsas** (necesita `INSERT`), aunque no ocultar las existentes.
- **`/health` no informa de la protección:** lo verifican el aprovisionamiento (falla si faltan los triggers), las pruebas de integración y la comprobación de la CI.

Otras limitaciones:

- **Aprovisionar tras migrar:** si una migración vuelve a crear `audit_logs`, hay que aprovisionar de nuevo (los `make` lo hacen). Ninguna migración puede modificar entradas.
- **Entradas antiguas:** no se reescriben. Su origen se deduce (con autor es usuario; sin autor es sistema) y sus códigos se traducen al leer.
- **Sin auditoría de lecturas** ni de los accesos denegados.
- **Sin cadena de hashes:** quien controle `root` de MySQL o el host puede alterar el registro sin dejar huella.
- **Nombres actuales:** el visor muestra el nombre o código actual de la entidad, no el que tenía en el momento de la acción (ese queda en los valores de la entrada).
