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

# Optional demo/hobby bootstrap (see docs/DEPLOY_RENDER.md). Creates the first admin
# or re-applies ADMIN_PASSWORD to it on every boot. Unset ADMIN_PASSWORD once the
# account exists if you do not want deploys to reset it.
if [ -n "${ADMIN_EMAIL:-}" ] && [ -n "${ADMIN_PASSWORD:-}" ]; then
    echo "Bootstrapping administrator ${ADMIN_EMAIL}..."
    php artisan marketplace:create-admin "${ADMIN_EMAIL}" \
        --name="${ADMIN_NAME:-}" \
        --password="${ADMIN_PASSWORD}" \
        --promote \
        --no-interaction \
        || echo "WARNING: admin bootstrap failed; see the error above (check ADMIN_EMAIL and that ADMIN_PASSWORD is 12+ characters)." >&2
fi

php-fpm -D
nginx -g "daemon off;"