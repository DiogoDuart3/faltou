# syntax=docker/dockerfile:1
# composer:2 floats to the newest PHP (8.6 broke installs); build deps on the runtime PHP line.
FROM serversideup/php:8.4.29-cli@sha256:38d1df98b16cd2962ce87416bf76e06939a25c574c992b97021105a9e70a582b AS vendor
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

FROM serversideup/php:8.4.29-fpm-nginx@sha256:7c716c0e4034b1e07064e5df8fede9d4289b7875adc1f2c9bca0b536cad35a9a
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
