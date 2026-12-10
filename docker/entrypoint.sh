#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be provided as a deployment secret." >&2
    exit 1
fi

app_port="${PORT:-8080}"
sed -ri "s/^Listen [0-9]+/Listen ${app_port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${app_port}>/" /etc/apache2/sites-available/000-default.conf

# Cache after deployment environment variables are available. Never migrate or
# mutate the hosted database during container startup.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
