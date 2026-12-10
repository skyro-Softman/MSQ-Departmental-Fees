#!/bin/sh
set -e

cd /var/www/html

# Render supplies the port to listen on
PORT="${PORT:-10000}"
sed -ri "s/Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# A mounted disk may be owned by root
mkdir -p storage/app/private/receipts storage/app/private/receipt-assets storage/logs
chown -R www-data:www-data storage bootstrap/cache

# Cache config, routes and views from the real environment variables
php artisan optimize || true

# Database
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

# Set RUN_SEED=true for the first deploy (creates the super admin), then remove it
if [ "${RUN_SEED:-false}" = "true" ]; then
    php artisan db:seed --force
fi

# Simple built-in scheduler, so no separate cron job is needed
if [ "${RUN_SCHEDULER:-true}" = "true" ]; then
    (
        while true; do
            php artisan schedule:run >> /dev/null 2>&1
            sleep 60
        done
    ) &
fi

exec apache2-foreground
