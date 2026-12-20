# syntax=docker/dockerfile:1

# ---------------------------------------------------------------
# Imagen base: PHP 8.4 FPM con las extensiones que usa LEVIAIR
# (pcntl: parada limpia del worker con SIGTERM).
# ---------------------------------------------------------------
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache icu-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl opcache pcntl \
    && apk del .build-deps

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-leviair.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-leviair.conf

# Almacenamiento persistente de sesiones (volumen Docker en compose).
RUN mkdir -p /var/lib/php/sessions \
    && chown www-data:www-data /var/lib/php/sessions \
    && chmod 0700 /var/lib/php/sessions

WORKDIR /var/www/backend

# ---------------------------------------------------------------
# Desarrollo: Composer, pcov (cobertura) e instalación automática
# de dependencias al arrancar.
# ---------------------------------------------------------------
FROM base AS dev

RUN apk add --no-cache git unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php-dev.ini /usr/local/etc/php/conf.d/zz-leviair-dev.ini
COPY docker/php/entrypoint-dev.sh /usr/local/bin/entrypoint-dev.sh
RUN chmod +x /usr/local/bin/entrypoint-dev.sh

ENV COMPOSER_CACHE_DIR=/tmp/composer-cache

ENTRYPOINT ["entrypoint-dev.sh"]
CMD ["php-fpm"]
