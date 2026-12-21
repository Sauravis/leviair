# ADR 0009 · Auditoría protegida: cuentas de MySQL por responsabilidad, triggers y retención

- **Estado:** aceptada
- **Fecha:** 2026-12-24 (revisión de seguridad final: 2026-12-21)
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
| Propietaria | `DB_USERNAME` | `ALL` sobre `leviair` y `leviair_test` | Migraciones (Phinx), `app:demo-reset` (`TRUNCATE`) y la preparación de las pruebas |
| Aplicación | `DB_APP_USERNAME` | `SELECT`, `INSERT`, `UPDATE` y `DELETE` sobre la base de datos | API y worker |
| Retención | `DB_RETENTION_USERNAME` | `SELECT` y `DELETE` solo sobre `audit_logs` | Purga de entradas caducadas, solo en el worker |

- Sin `DROP`, `ALTER`, `TRIGGER` ni `CREATE`, la cuenta de la aplicación no puede quitar la protección, ni vaciar la tabla con `TRUNCATE` (que en MySQL exige `DROP` y no activa triggers), ni cambiar su estructura.
- `ConnectionFactory::create(DatabaseAccount)` elige la cuenta. Por defecto es siempre la de la aplicación; la propietaria y la de retención solo se piden en los dos sitios que las necesitan.
- Las cuentas y los permisos los crea `docker/mysql/provision-accounts.sh` como `root`, al iniciar el volumen y tras cada migración (`make migrate`, `make migrate-test`, `make db-provision`). El script es idempotente y **deja los permisos exactos**: primero revoca los que hubiera (también los globales) y después concede solo los de la tabla. Un `GRANT` antiguo o manual de más no sobrevive al aprovisionamiento.

**Qué permite la cuenta propietaria** (`ALL` a nivel de base de datos): leer y escribir cualquier tabla, crear, alterar y borrar tablas, `TRUNCATE` (que no activa triggers), y **borrar triggers** (`DROP TRIGGER` solo exige el privilegio `TRIGGER`). No puede crearlos con el binlog activo (hace falta `SUPER`), ni modificar o borrar filas de auditoría mientras los triggers existan. Con ella se puede, por tanto, desactivar la protección: por eso ningún contenedor de la aplicación la tiene (decisión 1 bis).

### 1 bis. Cada contenedor recibe solo sus credenciales

Revisión de seguridad final: con `env_file: .env`, la API y el worker recibían **todas** las contraseñas, incluida la de `root` (`DB_ROOT_PASSWORD`), y `root@%` acepta conexiones por la red de Docker. Un fallo con ejecución de código en la API equivalía a `root` en MySQL.

| Contenedor | Aplicación | Retención | Propietaria | `root` |
|---|:-:|:-:|:-:|:-:|
| `php` (API) | ✓ | | | |
| `worker` | ✓ | ✓ | | |
| `mysql` | ✓ (aprovisionar) | ✓ (aprovisionar) | ✓ | ✓ |

- En `docker-compose.yml`, `environment:` deja vacías las variables que cada contenedor no debe tener (tiene prioridad sobre `env_file`). La configuración (`DatabaseSettings`) trata la propietaria y la de retención como opcionales: sin contraseña, la cuenta no existe en ese proceso y `ConnectionFactory` se niega a crearla.
- **Las migraciones, `app:demo-reset` y las pruebas** reciben la contraseña propietaria (y las pruebas, la de retención) solo para ese proceso, con `docker compose exec -e`: el Makefile la lee de `.env` en el momento de ejecutarse, sin imprimirla. PHP-FPM no la ve nunca.
- **Comprobación real:** `docker/ci/check-audit-isolation.sh` (CI, contra el entorno Docker) verifica las variables de cada contenedor, que desde la API un `DELETE` de auditoría falla con `1644` y la purga no está disponible, y que el worker, con su configuración real, purga una entrada vencida.
- Desde la API, conectar como `leviair_retention`, `leviair` o `root` responde `1045` (acceso denegado): no tiene ninguna de esas contraseñas.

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

- **`USER()`** devuelve el usuario y el host del cliente de la conexión. Lo fija el servidor al conectar y ninguna sentencia de la sesión lo cambia. Es la diferencia con una variable `@...` o un comentario en la consulta.
- **`CURRENT_USER()` no sirve:** dentro de un trigger devuelve el *definer* (`root`), no quien ejecuta.
- **Verificado con las cuentas reales** (MySQL 8.4 del proyecto, trigger de prueba en una base de datos temporal, ya borrada):

  | Cuenta que inserta | `USER()` en el trigger | `CURRENT_USER()` en el trigger |
  |---|---|---|
  | `leviair_app` | `leviair_app@127.0.0.1` | `root@localhost` (el definer) |
  | `leviair_retention` | `leviair_retention@127.0.0.1` | `root@localhost` (el definer) |

  Fuera de un trigger, para las tres cuentas, el usuario de `USER()` y el de `CURRENT_USER()` coinciden (`leviair_app@…` / `leviair_app@%`, etc.). Lo comprueba también una prueba de integración.
- **Condición para que `USER()` sea fiable:** `USER()` contiene el nombre que *envía el cliente*. Solo coincide siempre con la cuenta autenticada si no hay **cuentas anónimas** (`''@host` aceptaría cualquier nombre, también `leviair_retention`) ni permisos **PROXY**. Hoy no hay ninguna cuenta anónima, y el único PROXY es el que MySQL crea para `root@localhost`. El aprovisionamiento lo comprueba en cada ejecución y **se para** si aparece cualquiera de las dos.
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

- **Lo que cubre:** la API, incluso comprometida o con un error, no puede alterar ni borrar el registro ni autenticarse como retención, propietaria o `root`: no tiene esas contraseñas. El worker solo puede borrar entradas de auditoría, con la cuenta de retención.
- **Pendiente para la fase 7 (producción)**, porque exige cambiar cómo se construyen y despliegan los contenedores:
  - **Código compartido y escribible:** en desarrollo, `./backend` se monta con escritura en `php` y en `worker`. Quien ejecute código en la API podría modificar el código que después ejecuta el worker (con la contraseña de retención) o una migración (con la propietaria). En producción, el código irá dentro de la imagen y en solo lectura.
  - **Credenciales de migración en el contenedor de la API durante el comando:** `make migrate`, `make demo` y las pruebas pasan la contraseña propietaria (y las pruebas, la de retención) a un proceso dentro de `php`. No queda en el entorno del contenedor, pero el proceso corre a su lado. En producción, las migraciones irán en un contenedor o trabajo de un solo uso.
  - **`root@%` y el puerto 3307:** la imagen oficial crea `root` accesible desde cualquier host, y el puerto se publica en `127.0.0.1` para los clientes locales. Ningún contenedor de la aplicación tiene ya su contraseña. En producción: `MYSQL_ROOT_HOST=localhost` y sin puerto publicado.
  - **La retención puede borrar cualquier entrada**, no solo las vencidas: el trigger comprueba quién borra, no qué. Si la contraseña del worker se filtra, se puede borrar el registro. Una mejora posible es exigir en el trigger una antigüedad mínima (por ejemplo, 30 días).
  - **La aplicación puede insertar entradas falsas:** necesita `INSERT`. No puede ocultar lo que ya está registrado, pero sí añadir ruido.
  - **`root` de MySQL y quien controla el host** pueden hacer cualquier cosa. Para eso hacen falta copias externas o un registro remoto.
  - **`/health` no informa del estado de la protección:** la cuenta de la aplicación no ve `information_schema.TRIGGERS` de forma fiable. Lo verifican el aprovisionamiento (falla si faltan), las pruebas de integración y la comprobación de la CI.
- **Migraciones futuras:** no pueden modificar entradas de auditoría (el `UPDATE` falla también para la propietaria). Un cambio de formato se resuelve al leer, como los códigos antiguos.
- **Operación:** tras cada migración hay que aprovisionar de nuevo (los `make` ya lo hacen). Sin `make`, los comandos que necesitan la cuenta propietaria llevan `-e DB_PASSWORD=…` (ver `docs/desarrollo.md`). Un volumen anterior a la fase 5 necesita `docker compose up -d` y `make migrate migrate-test` (ver `docs/desarrollo.md`).
- **Pruebas:** las pruebas que dejaban entradas en la base de datos de pruebas ya no pueden borrarlas con la cuenta normal. Las que necesitan limpiar usan la cuenta de retención, y el resto trabaja dentro de transacciones. Por eso la ejecución de las pruebas recibe las contraseñas propietaria y de retención, solo para ese proceso.
- **Sin auditoría de lecturas:** no se registran las consultas ni los `403`. Auditar las lecturas del propio registro haría crecer el volumen sin mucho valor a esta escala.
