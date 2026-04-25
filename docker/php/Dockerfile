FROM node:22-alpine AS frontend
WORKDIR /build/frontend
COPY frontend/package*.json ./
RUN npm install
COPY frontend/ ./
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --ignore-platform-reqs

FROM php:8.3-fpm-alpine AS app

RUN apk add --no-cache \
        bash \
        curl-dev \
        icu-dev \
        mariadb-client \
        oniguruma-dev \
    && docker-php-ext-install \
        curl \
        intl \
        mbstring \
        mysqli \
        opcache \
        pdo_mysql

WORKDIR /var/www/html

COPY --from=vendor /build/vendor ./vendor
COPY --from=frontend /build/frontend/dist ./public/app
COPY app ./app
COPY public ./public
COPY system ./system
COPY writable ./writable
COPY spark composer.json preload.php ./

RUN mkdir -p writable/cache writable/debugbar writable/logs writable/session writable/uploads \
    && chown -R www-data:www-data writable

USER www-data

CMD ["php-fpm"]

FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
