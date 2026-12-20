#!/bin/sh
# Cuentas de MySQL por responsabilidad y protección del registro de auditoría.
#
# Lo ejecuta root (nunca la aplicación) y se puede repetir sin efectos:
#
# - cuenta de la aplicación (DB_APP_USERNAME): SELECT, INSERT, UPDATE y DELETE.
#   Sin DDL ni TRIGGER: no puede vaciar tablas, alterar el esquema ni quitar triggers;
# - cuenta de retención (DB_RETENTION_USERNAME): solo SELECT y DELETE sobre
#   audit_logs. La usa el worker para purgar las entradas vencidas;
# - triggers en audit_logs: ninguna cuenta puede modificar una entrada, y solo la
#   de retención puede borrarlas. Se comprueba la cuenta autenticada (USER()),
#   que la sesión no puede cambiar, no una variable de sesión.
#
# La cuenta propietaria (DB_USERNAME, la de MYSQL_USER) sigue siendo la de las
# migraciones y las tareas de consola.
#
# Uso:
#   - dentro del contenedor mysql: sh /usr/local/bin/leviair-provision
#     (make db-provision; también se ejecuta al crear el volumen);
#   - desde fuera (CI): MYSQL_HOST=127.0.0.1 sh docker/mysql/provision-accounts.sh
#
# La concesión sobre audit_logs y los triggers necesitan la tabla: si aún no
# existe (volumen recién creado), se omiten y basta con repetirlo tras migrar.
set -eu

: "${MYSQL_ROOT_PASSWORD:?Falta MYSQL_ROOT_PASSWORD}"
: "${DB_APP_PASSWORD:?Falta DB_APP_PASSWORD}"
: "${DB_RETENTION_PASSWORD:?Falta DB_RETENTION_PASSWORD}"
APP_USER="${DB_APP_USERNAME:-leviair_app}"
RETENTION_USER="${DB_RETENTION_USERNAME:-leviair_retention}"
DATABASES="${PROVISION_DATABASES:-${MYSQL_DATABASE:-} ${DB_TEST_DATABASE:-}}"

# Los valores van dentro de literales SQL: se rechazan comillas y barras.
for value in "$APP_USER" "$RETENTION_USER" "$DB_APP_PASSWORD" "$DB_RETENTION_PASSWORD" $DATABASES; do
    case "$value" in
        *\'* | *\\* | *\`* | *\"*)
            echo "[provision] Los nombres y contraseñas no pueden contener comillas ni barras invertidas." >&2
            exit 1
            ;;
    esac
done

# Durante la inicialización del volumen MySQL solo escucha en el socket local.
sql() {
    if [ -n "${MYSQL_HOST:-}" ]; then
        mysql -h "$MYSQL_HOST" -P "${MYSQL_PORT:-3306}" -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 --batch --skip-column-names "$@"
    else
        mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 --batch --skip-column-names "$@"
    fi
}

sql <<SQL
CREATE USER IF NOT EXISTS '${APP_USER}'@'%' IDENTIFIED BY '${DB_APP_PASSWORD}';
ALTER USER '${APP_USER}'@'%' IDENTIFIED BY '${DB_APP_PASSWORD}';
CREATE USER IF NOT EXISTS '${RETENTION_USER}'@'%' IDENTIFIED BY '${DB_RETENTION_PASSWORD}';
ALTER USER '${RETENTION_USER}'@'%' IDENTIFIED BY '${DB_RETENTION_PASSWORD}';
SQL

for db in $DATABASES; do
    exists=$(sql -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '${db}'")
    if [ "$exists" != "1" ]; then
        echo "[provision] La base de datos ${db} no existe: se omite."
        continue
    fi

    sql -e "GRANT SELECT, INSERT, UPDATE, DELETE ON \`${db}\`.* TO '${APP_USER}'@'%';"

    table=$(sql -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '${db}' AND TABLE_NAME = 'audit_logs'")
    if [ "$table" != "1" ]; then
        echo "[provision] ${db}: audit_logs aún no existe. Ejecuta las migraciones y repite el aprovisionamiento."
        continue
    fi

    sql "$db" <<SQL
GRANT SELECT, DELETE ON \`${db}\`.\`audit_logs\` TO '${RETENTION_USER}'@'%';

DROP TRIGGER IF EXISTS audit_logs_no_update;
DROP TRIGGER IF EXISTS audit_logs_retention_only;

DELIMITER \$\$
CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro de auditoría no se puede modificar.';
END\$\$

CREATE TRIGGER audit_logs_retention_only BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
    IF SUBSTRING_INDEX(USER(), '@', 1) <> '${RETENTION_USER}' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo la retención puede borrar entradas de auditoría.';
    END IF;
END\$\$
DELIMITER ;
SQL

    triggers=$(sql -e "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = '${db}' AND EVENT_OBJECT_TABLE = 'audit_logs' AND TRIGGER_NAME IN ('audit_logs_no_update', 'audit_logs_retention_only')")
    if [ "$triggers" != "2" ]; then
        echo "[provision] ${db}: no se pudieron crear los triggers de audit_logs." >&2
        exit 1
    fi
    echo "[provision] ${db}: cuentas concedidas y audit_logs protegido."
done

sql -e "FLUSH PRIVILEGES;"
