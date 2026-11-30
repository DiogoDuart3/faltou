# syntax=docker/dockerfile:1
# composer:2 floats to the newest PHP (8.6 broke installs); build deps on the runtime PHP line.
FROM serversideup/php:8.4-cli@sha256:45307d67d278095a250d4078310bb678bd7bca86d6cba894864d404a97a6b981 AS vendor
USER root
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . ./
RUN composer dump-autoload --optimize --no-interaction

FROM node:22-alpine AS assets
WORKDIR /app
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY . ./
RUN npm run build

FROM serversideup/php:8.4-fpm-nginx@sha256:1f3d6b8cb5479cae1406be3bdfb97e2061d7bfac977ae9d63c9e1ac1e047d7ae
ENV APP_BASE_DIR=/var/www/html \
    AUTORUN_ENABLED=false \
    PHP_OPCACHE_ENABLE=1
USER root
WORKDIR /var/www/html
COPY . ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 80
