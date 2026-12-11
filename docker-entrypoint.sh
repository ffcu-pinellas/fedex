#!/bin/bash
set -e

PORT="${PORT:-10000}"

# Bind Apache to Render's dynamic PORT (same pattern as Frontfield FCU)
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/storage/app/public/images \
         /var/www/html/bootstrap/cache
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
chmod -R 777 /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true

# Laravel commands only once the portal app is scaffolded (artisan present)
if [ -f /var/www/html/artisan ]; then
  cd /var/www/html
  php artisan config:clear || true
  php artisan cache:clear || true
  php artisan view:clear || true
  php artisan route:clear || true
  php artisan migrate --force || true
fi

# Safety net: never hard-fail on a missing APP_KEY. A dashboard-provided
# APP_KEY always wins; this only generates an ephemeral one per container
# start so the site stays up (sessions reset on redeploy until APP_KEY is
# set in the Render Dashboard).
if [ -z "${APP_KEY}" ]; then
  APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
  export APP_KEY
  echo "APP_KEY not set in environment - generated ephemeral key for this boot."
fi

exec "$@"
