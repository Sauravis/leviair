# ADR 0009 · Auditoría protegida: cuentas de MySQL por responsabilidad, triggers y retención

- **Estado:** aceptada
- **Fecha:** 2026-12-24
- **Relacionada con:**
  - [ADR 0004](0004-entorno-docker-mismo-origen.md) (entorno Docker);
  - [ADR 0005](0005-seguridad-de-autenticacion-y-autorizacion.md) (límite de intentos y permisos);
  - [ADR 0007](0007-cola-worker-y-sla.md) (worker y mantenimiento).

## Contexto

Desde la fase 1, `audit_logs` recoge las acciones relevantes, pero:

- no había forma de consultarlo desde la aplicación;
- la cuenta de MySQL de la aplicación tenía `ALL` sobre la base de datos, así que un fallo en el código (o quien lo explotara) podía modificar o borrar el rastro;
- los inicios de sesión fallidos y los bloqueos no quedaban registrados;
- no se distinguía una acción del sistema de una entrada sin autor, y algunos códigos eran incoherentes (`group.*`, `category.*`, `sla.updated` sobre la entidad `priority`);
- el registro crecía sin límite.

El requisito explícito: **solo el proceso autorizado de retención puede eliminar entradas**, y una variable de sesión que la cuenta de la aplicación pueda cambiar no sirve como frontera de seguridad. La solución debe funcionar con MySQL 8.4 y Docker, sin infraestructura nueva.

Amenaza que se cubre: alguien que controla el código PHP o sus consultas (inyección SQL, ejecución remota en el contenedor de la API o del worker usando sus credenciales normales, o un error de programación) intenta borrar o alterar su rastro.

## Decisiones

### 1. Tres cuentas de MySQL, una por responsabilidad

| Cuenta | Variable | Privilegios | La usa |
|---|---|---|---|
| Propietaria | `DB_USERNAME` | `ALL` sobre la base de datos | Migraciones (Phinx) y `app:demo-reset` (`TRUNCATE`) |
| Aplicación | `DB_APP_USERNAME` | `SELECT`, `INSERT`, `UPDATE` y `DELETE` sobre la base de datos | API y worker |
| Retención | `DB_RETENTION_USERNAME` | `SELECT` y `DELETE` solo sobre `audit_logs` | Purga de entradas caducadas |

- Sin `DROP`, `ALTER`, `TRIGGER` ni `CREATE`, la cuenta de la aplicación no puede quitar la protección, ni vaciar la tabla con `TRUNCATE` (que en MySQL exige `DROP` y no activa triggers), ni cambiar su estructura.
- `ConnectionFactory::create(DatabaseAccount)` elige la cuenta. Por defecto es siempre la de la aplicación; la propietaria y la de retención solo se piden en los dos sitios que las necesitan.
- Las cuentas y los permisos los crea `docker/mysql/provision-accounts.sh` como `root`, al iniciar el volumen y tras cada migración (`make migrate`, `make migrate-test`, `make db-provision`). El script es idempotente.

### 2. Triggers que comprueban la cuenta autenticada, no una variable

```sql
CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro de auditoría no se puede modificar.';
END

-- DB_RETENTION_USERNAME (leviair_retention por defecto)
CREATE TRIGGER audit_logs_retention_only BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
  IF SUBSTRING_INDEX(USER(), '@', 1) <> 'leviair_retention' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo la retención puede borrar entradas de auditoría.';
  END IF;
END
```

- **`USER()`** devuelve el usuario con el que se autenticó la conexión. Lo fija el servidor al conectar y ninguna sentencia de la sesión lo cambia. Es la diferencia con una variable `@...` o un comentario en la consulta.
- **`CURRENT_USER()` no sirve:** dentro de un trigger devuelve el *definer* (`root`), no quien ejecuta.
- **Ninguna cuenta modifica entradas**, ni siquiera la propietaria: `UPDATE` falla siempre.
- **La propietaria tampoco borra fila a fila:** el `DELETE` solo pasa con la cuenta de retención.
- **Los triggers los crea `root`:** con el binlog activo, MySQL exige `SUPER` (o `log_bin_trust_function_creators`) para crear triggers, así que la cuenta propietaria no puede hacerlo. Por eso van en el script de aprovisionamiento y no en una migración.
- **El script verifica** que existen los dos triggers y falla si no.

### 3. Lo que salta los triggers está cerrado

- **`TRUNCATE`:** exige `DROP`, que la aplicación no tiene.
- **Acciones en cascada de las claves externas:** no activan triggers. La clave `audit_logs.user_id` pasa de `SET NULL` a `RESTRICT`: un usuario con entradas de auditoría no se puede borrar (en LEVIAIR los usuarios se desactivan, nunca se borran) y su rastro no se anonimiza por accidente.
- **Inyección de varias sentencias:** PDO con `ATTR_EMULATE_PREPARES=false` no ejecuta sentencias apiladas.

### 4. Retención con su propia cuenta, en el mantenimiento del worker

- `AUDIT_RETENTION_DAYS` (365 por defecto, entre 30 y 3650; fuera de rango la aplicación no arranca).
- `AuditRetention::purge()` se ejecuta en el mantenimiento horario del worker (`Housekeeping`), con la cuenta de retención.
- **Selecciona primero y borra después:** lee en una consulta sin bloqueos hasta 1000 ids caducados (`ORDER BY created_at, id`, con índice) y los borra por clave primaria. Así no toma bloqueos de huecos sobre el índice de fecha ni espera a las inserciones en curso. Hasta 100 lotes por ejecución.
- **Sin cuenta configurada** (`DB_RETENTION_PASSWORD` vacía), la purga se omite con un aviso en el log: el registro crece, pero nunca se borra con otra cuenta.

### 5. Origen explícito y catálogo único

- **Columna `actor_type`:** `user`, `system` o `anonymous`. `AuditLogger` tiene un método por origen (`record`, `system`, `anonymous`), así cada llamada declara quién actúa. Las filas antiguas, sin origen, se resuelven al leer: con autor son `user` y sin autor `system`.
- **`AuditCatalog`:** es la lista única de acciones `módulo.acción` con su tipo de entidad. `AuditLogger` rechaza (`LogicException`) una acción que no esté o con otra entidad, y una prueba recorre `src/` para comprobar que cada llamada está en el catálogo.
- **Códigos antiguos:** se conservan tal cual en la base de datos (el registro no se reescribe) y se traducen al leer y al filtrar: `group.*` pasa a `support_group.*`, `category.*` a `ticket_category.*`, `sla.updated` a `sla_policy.updated`, y la entidad `priority` a `sla_policy`.

### 6. Inicios de sesión fallidos y bloqueos, sin datos de más

- **`auth.login_failed`** es anónimo, con la cuenta como entidad si existe y un motivo: `unknown_account`, `wrong_password` o `inactive_account`. **No se guarda el correo escrito:** puede ser la contraseña tecleada en el campo equivocado, o el dato personal de alguien ajeno.
- **`auth.locked`** se registra una sola vez, al alcanzar el umbral del límite de intentos (5 por correo o 20 por IP en 15 minutos), con su alcance (`email` o `ip`).
- **Volumen acotado:** durante el bloqueo las peticiones responden `429` antes de registrar nada. Como mucho hay 20 entradas por IP cada 15 minutos.
- **Sin oráculo de tiempo:** el coste de la comprobación es el mismo exista o no la cuenta, como antes.

### 7. Consulta solo para la administración, con filtros cerrados

- Permiso nuevo `audit.view`, asignado solo al rol administrador.
- **Filtros cerrados:** módulo, acción, tipo de entidad y origen deben estar en el catálogo; los ids son enteros positivos; la IP se valida; las fechas son `AAAA-MM-DD` con un intervalo máximo de 366 días. Cualquier otro valor responde `422`, y ningún texto libre llega a SQL.
- **Valores ocultos al leer:** las claves que parecen sensibles (`pass`, `token`, `secret`, `hash`, `csrf`, `cookie`, `authorization`, `api_key`) se muestran como `[oculto]` en cualquier nivel. El registro no debería contenerlas; esto es defensa en profundidad.
- **Sin escritura:** la API no tiene rutas que modifiquen el registro, y el repositorio de consulta no tiene métodos de escritura.

## Alternativas descartadas

- **Variable de sesión (`SET @audit_purge = 1`) comprobada en el trigger:** cualquier conexión de la aplicación puede fijarla. Es exactamente lo que el requisito excluye.
- **Comprobar `CURRENT_USER()` en el trigger:** dentro del trigger devuelve el *definer*.
- **Solo revocar `DELETE` a la aplicación, sin triggers:** la cuenta propietaria (y cualquiera con `DELETE` a nivel de base de datos) seguiría borrando, y `UPDATE` seguiría abierto.
- **Proceso de retención como procedimiento con `SQL SECURITY DEFINER`:** la aplicación podría llamarlo con cualquier fecha de corte; habría que validar dentro del procedimiento y comprobar igualmente quién llama.
- **Registro en un servicio externo (syslog remoto, SIEM o almacenamiento WORM):** es más fuerte frente a quien controla el servidor, pero añade infraestructura que el alcance excluye.
- **Cadena de hashes entre entradas:** detecta alteraciones, pero no las impide, y complica la retención (borrar el principio rompe la cadena). Con los triggers y las cuentas no aporta lo suficiente a esta escala.
- **Reescribir los códigos antiguos con una migración:** el `UPDATE` está prohibido por diseño, y reescribir el registro contradice su propósito.

## Consecuencias

- **Lo que cubre:** la API y el worker, incluso comprometidos o con un error, no pueden alterar ni borrar el registro. Solo la cuenta de retención borra, y solo en `audit_logs`.
- **Lo que no cubre, y queda documentado:**
  - **La cuenta propietaria** sigue pudiendo borrar los triggers o vaciar la tabla con `TRUNCATE`. Sus credenciales están en el entorno del contenedor PHP para las migraciones. La fase 7 separará las credenciales de migración del contenedor de ejecución.
  - **La contraseña de retención** también está en el entorno del contenedor PHP, no solo en el del worker, porque comparten imagen y `.env`.
  - **`root` de MySQL y quien controla el host** pueden hacer cualquier cosa. Para eso hacen falta copias externas o un registro remoto, fuera de alcance.
  - **`/health` no informa del estado de la protección:** la cuenta de la aplicación no ve `information_schema.TRIGGERS` de forma fiable. Lo verifica el script de aprovisionamiento y lo comprueban las pruebas de integración.
- **Migraciones futuras:** no pueden modificar entradas de auditoría (el `UPDATE` falla también para la propietaria). Un cambio de formato se resuelve al leer, como los códigos antiguos.
- **Operación:** tras cada migración hay que aprovisionar de nuevo (los `make` ya lo hacen). Un volumen anterior a la fase 5 necesita `docker compose up -d` y `make migrate migrate-test` (ver `docs/desarrollo.md`).
- **Pruebas:** las pruebas que dejaban entradas en la base de datos de pruebas ya no pueden borrarlas con la cuenta normal. Las que necesitan limpiar usan la cuenta de retención, y el resto trabaja dentro de transacciones.
- **Sin auditoría de lecturas:** no se registran las consultas ni los `403`. Auditar las lecturas del propio registro haría crecer el volumen sin mucho valor a esta escala.
