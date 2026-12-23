# syntax=docker/dockerfile:1
# Laravel API image (PHP-FPM). Also used for the queue worker and the scheduler
# (which also runs the encrypted backups: mysql-client and age).
FROM ubuntu:24.04 AS base
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates curl unzip \
      php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
      php8.3-intl php8.3-gd php8.3-zip php8.3-bcmath php8.3-opcache php8.3-redis \
      mysql-client age \
 && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /run/php
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/www.conf /etc/php/8.3/fpm/pool.d/www.conf
COPY docker/php/production.ini /etc/php/8.3/fpm/conf.d/99-production.ini
COPY docker/php/production.ini /etc/php/8.3/cli/conf.d/99-production.ini
WORKDIR /var/www/html

FROM base AS vendor
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

FROM base AS app
# Release identifier shown in the system status: docker compose build --build-arg APP_VERSION=$(git rev-parse --short HEAD)
ARG APP_VERSION=
ENV APP_VERSION=${APP_VERSION}
COPY --from=vendor /var/www/html/vendor ./vendor
COPY backend/ ./
RUN rm -f .env bootstrap/cache/*.php \
 && composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public storage/app/private storage/app/backups \
 && chown -R www-data:www-data storage bootstrap/cache
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm8.3", "--nodaemonize"]
