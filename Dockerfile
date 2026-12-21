# syntax=docker/dockerfile:1
# composer:2 floats to the newest PHP (8.6 broke installs); build deps on the runtime PHP line.
FROM serversideup/php:8.4.29-cli@sha256:57f00264e5c2fa24c300e0667f8642e2c390a5080c9b68485d782727a8ffb5ca AS vendor
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.29", ">=") && PHP_VERSION_ID < 80500 ? 0 : 1);'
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

FROM serversideup/php:8.4.29-fpm-nginx@sha256:6e2e6118f08149679048461c40d1aed6e74a87cef8f003ca19f14bc1de404cd4
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.29", ">=") && PHP_VERSION_ID < 80500 ? 0 : 1);'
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
