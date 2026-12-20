#!/bin/sh
set -e

# Instala dependencias de Composer la primera vez que arranca el contenedor.
if [ ! -f /var/www/backend/vendor/autoload.php ]; then
    echo "[leviair] Instalando dependencias de Composer..."
    composer install --no-interaction --prefer-dist --working-dir=/var/www/backend
fi

# Los adjuntos los escribe PHP-FPM como www-data. En Linux, el código montado
# pertenece al usuario del host, así que la carpeta se cede a www-data.
UPLOADS_DIR="${UPLOADS_PATH:-/var/www/backend/storage/uploads}"
mkdir -p "$UPLOADS_DIR"
chown www-data:www-data "$UPLOADS_DIR" 2>/dev/null || true

exec docker-php-entrypoint "$@"
