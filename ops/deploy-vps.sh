#!/usr/bin/env bash
set -euo pipefail

# Run inside the hrms-api directory on the Ubuntu LTS UAE Cloud VPS.
API_DIR="${API_DIR:-/var/www/hrms-api}"
cd "$API_DIR"

if [[ ! -f .env ]]; then
  echo "Missing .env file. Copy .env.production.example to .env and configure DB/APP_KEY first."
  exit 1
fi

mkdir -p storage/app/branding storage/app/private/documents
if [[ -f ../logo_new.jpg ]]; then
  cp -f ../logo_new.jpg storage/app/branding/logo_new.jpg
fi
if [[ -f ../ngl_logo.jpg ]]; then
  cp -f ../ngl_logo.jpg storage/app/branding/ngl_logo.jpg
fi

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

php artisan migrate --force --no-interaction
php artisan db:seed --class=RolePermissionSeeder --force --no-interaction
php artisan db:seed --class=OrganizationSeeder --force --no-interaction
php artisan db:seed --class=SalaryComponentSeeder --force --no-interaction
php artisan db:seed --class=AttendanceSeeder --force --no-interaction
php artisan db:seed --class=LeaveTypeSeeder --force --no-interaction
php artisan db:seed --class=SystemSettingSeeder --force --no-interaction

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

echo "NAVER LINE HRMS API deployed successfully."
