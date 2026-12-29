#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT}>/g" /etc/apache2/sites-available/*.conf

cd /var/www/html

if [ "${DB_CONNECTION:-}" = "pgsql" ] && [ -n "${DATABASE_URL_UNPOOLED:-${DB_URL_UNPOOLED:-}}" ]; then
  php artisan migrate --database=pgsql_direct --force --no-interaction
else
  php artisan migrate --force --no-interaction
fi
php artisan db:seed --class=RolePermissionSeeder --force --no-interaction
php artisan db:seed --class=OrganizationSeeder --force --no-interaction
php artisan db:seed --class=SystemSettingSeeder --force --no-interaction
php artisan db:seed --class=SalaryComponentSeeder --force --no-interaction
php artisan db:seed --class=AttendanceSeeder --force --no-interaction
php artisan db:seed --class=LeaveTypeSeeder --force --no-interaction
php artisan hrms:bootstrap-admin || true

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache

# Run persistent queue worker and 60s scheduler loop inside container
php artisan queue:work --sleep=3 --tries=3 --max-time=3600 &
(
  while true; do
    php artisan schedule:run --no-interaction >/dev/null 2>&1 || true
    sleep 60
  done
) &

exec apache2-foreground
