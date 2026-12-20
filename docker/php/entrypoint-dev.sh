#!/bin/sh
set -e

# Instala dependencias de Composer la primera vez que arranca el contenedor.
if [ ! -f /var/www/backend/vendor/autoload.php ]; then
    echo "[leviair] Instalando dependencias de Composer..."
    composer install --no-interaction --prefer-dist --working-dir=/var/www/backend
fi

exec docker-php-entrypoint "$@"
