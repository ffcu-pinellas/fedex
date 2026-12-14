# FedEx Management portal - Render Web Service (Docker runtime)
# Pattern adapted from the working Frontfield FCU deployment:
# php:8.2-apache + pdo_mysql (TiDB) + Apache bound to Render $PORT.
# When the Laravel portal is scaffolded (composer.json + artisan/),
# the conditional composer install below activates automatically,
# and DocumentRoot will switch to public/ in apache-vhost.conf.
FROM php:8.4-apache

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    git \
    curl \
    libonig-dev \
    libxml2-dev \
    ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Phone photos (especially PNG) routinely exceed the 2M/8M PHP defaults;
# allow up to 20 MB uploads (matches the Telegram Bot API download limit).
RUN printf 'upload_max_filesize = 20M\npost_max_size = 21M\n' > /usr/local/etc/php/conf.d/uploads.ini

RUN a2enmod rewrite

WORKDIR /var/www/html
COPY . .

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN if [ -f composer.json ]; then \
      composer install --no-dev --optimize-autoloader --no-interaction; \
    else \
      echo "No composer.json yet - serving FedEx mirror + portal landing (see PORTAL_PLAN.md)"; \
    fi \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache assets/global/images \
    && chown -R www-data:www-data storage bootstrap/cache assets 2>/dev/null || true \
    && chmod -R 777 storage bootstrap/cache assets 2>/dev/null || true

RUN for d in /var/www/html/fedex-mirror/*/; do \
      n=$(basename "$d"); \
      if [ ! -e "/var/www/html/public/$n" ]; then ln -s "../fedex-mirror/$n" "/var/www/html/public/$n"; fi; \
    done; \
    for d in /var/www/html/fedex-mirror/www.fedex.com/*/; do \
      n=$(basename "$d"); \
      if [ ! -e "/var/www/html/public/$n" ]; then ln -s "../fedex-mirror/www.fedex.com/$n" "/var/www/html/public/$n"; fi; \
    done; \
    true

COPY apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80 10000
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
