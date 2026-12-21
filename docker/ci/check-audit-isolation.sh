#!/bin/sh
# Comprueba, contra el entorno Docker real, el reparto de credenciales de la auditoría
# (ADR 0009). Se ejecuta en la CI tras `make migrate`; también sirve en local.
#
#   1. La API (contenedor php) solo tiene la contraseña de la aplicación.
#   2. El worker tiene además la de retención, pero no la de root ni la propietaria.
#   3. Desde la API no se puede borrar una entrada vencida (ni con la cuenta de la
#      aplicación ni con la purga, que no está configurada).
#   4. El worker, con su configuración real, la purga.
#
# Crea una única entrada de prueba, vencida desde 2020, y es la purga la que la borra.
set -eu

DC="docker compose"
fail() { echo "[auditoría] ERROR: $*" >&2; exit 1; }

secret() { # contenedor variable -> presente | vacía
    if [ -n "$($DC exec -T "$1" printenv "$2" 2>/dev/null || true)" ]; then echo presente; else echo vacía; fi
}

for variable in DB_ROOT_PASSWORD DB_PASSWORD DB_RETENTION_PASSWORD; do
    [ "$(secret php "$variable")" = vacía ] || fail "la API recibe $variable"
done
[ "$(secret php DB_APP_PASSWORD)" = presente ] || fail "la API no recibe DB_APP_PASSWORD"
for variable in DB_ROOT_PASSWORD DB_PASSWORD; do
    [ "$(secret worker "$variable")" = vacía ] || fail "el worker recibe $variable"
done
[ "$(secret worker DB_RETENTION_PASSWORD)" = presente ] || fail "el worker no recibe DB_RETENTION_PASSWORD"
echo "[auditoría] Credenciales: la API solo tiene la cuenta de la aplicación; el worker, además, la de retención."

# Entrada vencida, insertada con la cuenta de la aplicación (puede insertar, no borrar).
id=$($DC exec -T php php -r '
require "vendor/autoload.php";
$pdo = (new Leviair\Shared\Database\ConnectionFactory(Leviair\Shared\Config\Settings::fromEnv()->database))->create();
$pdo->exec("INSERT INTO audit_logs (actor_type, action, entity_type, ip, user_agent, created_at) VALUES (\"system\", \"ticket.auto_closed\", \"ticket\", \"127.0.0.1\", \"ci-aislamiento\", \"2020-01-01 00:00:00\")");
echo $pdo->lastInsertId();')
[ -n "$id" ] || fail "no se pudo crear la entrada de prueba"

# Desde la API: DELETE rechazado por el trigger y purga no configurada.
$DC exec -T php php -r '
require "vendor/autoload.php";
use Leviair\Shared\Database\ConnectionFactory;
$id = (int) $argv[1];
$factory = new ConnectionFactory(Leviair\Shared\Config\Settings::fromEnv()->database);
try {
    $factory->create()->exec("DELETE FROM audit_logs WHERE id = $id");
    fwrite(STDERR, "La API ha borrado la entrada\n");
    exit(1);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null) !== 1644) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
}
$purged = (new Leviair\Audit\AuditRetention($factory, new Leviair\Shared\Config\AuditSettings(365), new Psr\Log\NullLogger()))->purge(new DateTimeImmutable());
exit($purged === 0 ? 0 : 1);' "$id" || fail "la API ha podido borrar auditoría"
echo "[auditoría] Desde la API: DELETE rechazado (1644) y purga no disponible."

remaining() {
    $DC exec -T php php -r '
require "vendor/autoload.php";
$pdo = (new Leviair\Shared\Database\ConnectionFactory(Leviair\Shared\Config\Settings::fromEnv()->database))->create();
$s = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE id = ?");
$s->execute([(int) $argv[1]]);
echo $s->fetchColumn();' "$1"
}
[ "$(remaining "$id")" = 1 ] || fail "la entrada ya no existe antes de la purga"

$DC exec -T worker php bin/console app:worker --once >/dev/null
[ "$(remaining "$id")" = 0 ] || fail "el worker no ha purgado la entrada vencida"
echo "[auditoría] El worker ha purgado la entrada vencida con la cuenta de retención."
