
#!/bin/bash
set -e

cd /var/www/html

echo "Starting V-Material..."

mkdir -p database
touch database/database.sqlite

chown -R www-data:www-data storage bootstrap/cache database

php artisan config:clear
php artisan route:clear
php artisan view:clear

php artisan migrate --force
php artisan db:seed --force

echo "V-Material is ready!"

echo "Checking Laravel log..."
tail -n 50 storage/logs/laravel.log || true

exec apache2-foreground
