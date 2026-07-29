FROM composer:2.9 AS composer

FROM php:8.4-fpm-alpine

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini

RUN apk add --no-cache \
        icu-libs \
        libpq \
        libzip \
    && apk add --no-cache --virtual .build-dependencies \
        $PHPIZE_DEPS \
        icu-dev \
        libxml2-dev \
        libzip-dev \
        oniguruma-dev \
        postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        dom \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        xml \
        xmlwriter \
        zip \
    && apk del .build-dependencies

WORKDIR /var/www/html
