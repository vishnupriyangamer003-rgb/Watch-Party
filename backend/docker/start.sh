#!/usr/bin/env bash
set -e

PORT="${PORT:-80}"

sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

php artisan config:clear || true
php artisan migrate --force || true
php artisan db:seed --class=SuperAdminSeeder --force || true

exec apache2-foreground
