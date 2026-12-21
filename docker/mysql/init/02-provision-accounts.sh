#!/bin/sh
# Cuentas de la aplicación y de retención (ver docker/mysql/provision-accounts.sh).
# Se ejecuta solo la primera vez que se inicializa el volumen de MySQL; las
# tablas aún no existen, así que la protección de audit_logs se completa al
# repetirlo tras las migraciones (make migrate).
set -e
sh /usr/local/bin/leviair-provision
