#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"

# Configure Nginx to listen on Railway's dynamic PORT
sed -i -E "s/listen 0\.0\.0\.0:[0-9]+/listen 0.0.0.0:${PORT}/" /etc/nginx/conf.d/default.conf

# Ensure storage & cache directories exist (important when mounting a Railway Volume)
mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache

# Recreate public/storage symlink cleanly
rm -rf /var/www/html/public/storage
php artisan storage:link

# Wait for database to be ready, then run migrations
echo "Running database migrations..."
MAX_RETRIES=15
RETRY_COUNT=0
until php artisan migrate --force; do
    RETRY_COUNT=$((RETRY_COUNT + 1))
    if [ "$RETRY_COUNT" -ge "$MAX_RETRIES" ]; then
        echo "Database migration failed after ${MAX_RETRIES} attempts."
        exit 1
    fi
    echo "Database not ready yet, retrying in 3s (${RETRY_COUNT}/${MAX_RETRIES})..."
    sleep 3
done

# Seed initial data once if the users table is empty
if php -r '
require "/var/www/html/vendor/autoload.php";
$app = require "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
exit(\App\Models\User::count() === 0 ? 0 : 1);
'; then
    echo "Users table is empty. Seeding initial admin, categories, and pickup points..."
    php artisan db:seed --force
fi

# Cache configuration, routes, and views for production
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "Starting PHP-FPM and Nginx on port ${PORT}..."
php-fpm -D
nginx -t
exec nginx -g "daemon off;"
