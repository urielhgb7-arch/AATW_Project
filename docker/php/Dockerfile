# Image PHP partagée par les services api et worker (US-10).
# PHP 8.4 avec les extensions exigées par CONTRIBUTING.md, et Composer.
FROM php:8.4-cli-alpine

RUN apk add --no-cache icu-libs libpq libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev \
    && docker-php-ext-install bcmath intl pcntl pdo_pgsql pgsql zip \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Le code n'est pas copié : docker-compose.yml monte ./backend ici.
WORKDIR /var/www/backend

COPY demarrer-api.sh /usr/local/bin/demarrer-api
RUN chmod +x /usr/local/bin/demarrer-api
