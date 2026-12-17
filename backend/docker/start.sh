#!/usr/bin/env bash
set -e

PORT="${PORT:-80}"

# Configure Apache to listen on Render's dynamic $PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Write Google OAuth credentials.json from env var if provided (keeps secrets out of Git)
if [ -n "${GOOGLE_CREDENTIALS_JSON:-}" ]; then
    mkdir -p /var/www/html/storage/app/google
    printf '%s' "${GOOGLE_CREDENTIALS_JSON}" > /var/www/html/storage/app/google/credentials.json
    chown www-data:www-data /var/www/html/storage/app/google/credentials.json
fi

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure SQLite database file exists and is writable when using sqlite
if [ "${DB_CONNECTION:-pgsql}" = "sqlite" ]; then
    DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "${DB_PATH}")"
    touch "${DB_PATH}"
    chown -R www-data:www-data "$(dirname "${DB_PATH}")"
fi

php artisan config:clear || true
php artisan migrate --force

exec apache2-foreground
