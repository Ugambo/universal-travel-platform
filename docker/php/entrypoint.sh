#!/bin/sh
set -e
# Role-specific start-up. ROLE=app runs migrations once (guarded by
# RUN_MIGRATIONS) and caches config; queue/scheduler only cache config.
cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
  exit 1
fi

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null || true
php artisan storage:link >/dev/null 2>&1 || true

if [ "${ROLE:-app}" = "app" ] && [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  # Wait for the database, then apply migrations and system data (idempotent).
  i=0
  until php artisan db:show >/dev/null 2>&1; do
    i=$((i+1)); [ "$i" -gt 30 ] && { echo "Database not reachable" >&2; exit 1; }
    sleep 2
  done
  php artisan migrate --force
  php artisan permissions:sync
  php artisan db:seed --class='Database\Seeders\SubscriptionPlanSeeder' --force
fi

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod 700 storage/app/backups storage/app/private 2>/dev/null || true
exec "$@"
