#!/bin/sh
set -e

cd /var/www/html

db_dir=$(dirname "$DB_DATABASE")
mkdir -p "$db_dir"
[ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

# Set RUN_SEED=true for the first deployment only, then remove it.
if [ "$RUN_SEED" = "true" ]; then
    php artisan db:seed --force
fi

# Artisan ran as root; hand everything back to the queue and PHP-FPM user.
chown -R www-data:www-data "$db_dir" storage bootstrap/cache 2>/dev/null || true

exec /usr/bin/supervisord -c /etc/supervisord.conf
