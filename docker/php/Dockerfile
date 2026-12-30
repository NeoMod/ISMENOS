# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.3
ARG NODE_VERSION=22


FROM node:${NODE_VERSION}-bookworm-slim AS frontend
WORKDIR /build/frontend
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --ignore-platform-reqs

FROM php:${PHP_VERSION}-apache-bookworm AS base

ARG VERSION=dev
ARG REVISION=unknown
ARG CREATED=unknown
ARG SOURCE_URL=""

LABEL org.opencontainers.image.title="ISMENOS" \
      org.opencontainers.image.description="Self-hosted NFC-first water intake tracker" \
      org.opencontainers.image.licenses="AGPL-3.0" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.revision="${REVISION}" \
      org.opencontainers.image.created="${CREATED}" \
      org.opencontainers.image.source="${SOURCE_URL}"

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        bash \
        curl \
        git \
        libcurl4-openssl-dev \
        libgmp-dev \
        libicu-dev \
        libonig-dev \
        libzip-dev \
        mariadb-client \
        unzip \
        zip \
    && docker-php-ext-install -j"$(nproc)" \
        gmp \
        intl \
        mbstring \
        mysqli \
        opcache \
        pdo_mysql \
        zip \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/docker-entrypoint.sh /usr/local/bin/ismenos-entrypoint
RUN chmod +x /usr/local/bin/ismenos-entrypoint

WORKDIR /var/www/html
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=5 CMD curl -fsS http://localhost/health || exit 1

FROM base AS dev
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get update \
    && apt-get install -y --no-install-recommends nodejs \
    && node --version \
    && npm --version \
    && rm -rf /var/lib/apt/lists/*
ENTRYPOINT ["ismenos-entrypoint"]
CMD ["apache2-foreground"]

FROM dev AS ci

RUN pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && echo "xdebug.mode=coverage" > /usr/local/etc/php/conf.d/99-xdebug-coverage.ini

WORKDIR /var/www/html

COPY app ./app
COPY public ./public
COPY writable ./writable
COPY tests ./tests
COPY frontend ./frontend
COPY spark composer.json composer.lock phpunit.xml* preload.php LICENSE THIRD_PARTY_NOTICES.md ./

RUN composer install --prefer-dist --no-interaction --no-progress \
    && cd frontend \
    && npm ci

FROM base AS app

COPY --from=vendor /build/vendor ./vendor
COPY --from=frontend /build/frontend/dist ./public/app
COPY --from=frontend /build/frontend/public/service-worker.js ./public/service-worker.js
COPY app ./app
COPY public ./public
COPY writable ./writable
COPY spark composer.json preload.php LICENSE THIRD_PARTY_NOTICES.md ./

RUN mkdir -p writable/cache writable/debugbar writable/logs writable/session writable/uploads \
    && chown -R www-data:www-data writable

ENTRYPOINT ["ismenos-entrypoint"]
CMD ["apache2-foreground"]
