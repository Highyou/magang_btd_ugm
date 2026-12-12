# syntax=docker/dockerfile:1
# Target: base -> dev (laptop) | build/assets -> prod (php-fpm) | web (nginx berisi public/)
ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-fpm AS base
ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip curl \
 && rm -rf /var/lib/apt/lists/* \
 && install-php-extensions pdo_pgsql pgsql redis pcntl bcmath intl zip gd exif opcache
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html

# ---------- DEV ----------
FROM base AS dev
ARG WWWUSER=1000
ARG WWWGROUP=1000
RUN groupmod -o -g ${WWWGROUP} www-data && usermod -o -u ${WWWUSER} -g ${WWWGROUP} www-data
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
CMD ["php-fpm"]

# ---------- BUILD (vendor + aset Filament) ----------
FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing storage/logs storage/app/media bootstrap/cache
RUN cp .env.example .env \
 && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
 && php artisan filament:assets \
 && rm -f .env

# ---------- ASSETS (Vite: Echo/pusher-js, tema) ----------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
COPY --from=build /var/www/html/vendor ./vendor
RUN npm run build

# ---------- PROD (php-fpm) ----------
FROM base AS prod
COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=build /var/www/html /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
RUN mkdir -p storage/app/media storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
CMD ["php-fpm"]

# ---------- WEB (nginx + public/) ----------
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
