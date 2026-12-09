FROM php:8.5-fpm AS base

# OPcache has been built into PHP since 8.5; it does not need to (and cannot) be installed separately.

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && docker-php-ext-install pdo_mysql intl zip bcmath pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=phpconf php.ini /usr/local/etc/php/conf.d/app.ini

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html

# Development: code comes from a bind mount; composer install is run manually.
FROM base AS dev
RUN mkdir -p /var/www/html/vendor && chown -R www-data:www-data /var/www/html
USER www-data

# Production: code is included in the image, without development dependencies.
FROM base AS prod
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --optimize-autoloader --no-interaction
USER www-data
