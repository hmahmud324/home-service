#!/usr/bin/env bash
set -e

export PORT=${PORT:-8080}
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

if [ "${RUN_SEEDER}" = "true" ]; then
    php artisan db:seed --class=MarketplaceSeeder --force
fi

php-fpm -D
nginx -g "daemon off;"