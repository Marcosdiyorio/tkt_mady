#!/bin/sh
set -e

mkdir -p /var/www/html/storage/logs \
         /var/www/html/storage/cache \
         /var/www/html/storage/tmp

# Entorno local: permitir escritura a www-data sin pelear con el UID del host.
chmod -R 0777 /var/www/html/storage 2>/dev/null || true

exec "$@"
