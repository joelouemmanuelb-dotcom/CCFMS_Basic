FROM php:8.5-apache-bookworm AS php-extensions

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers

FROM php-extensions AS dependencies

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

COPY . .

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --optimize-autoloader

FROM node:22-alpine AS assets

WORKDIR /build

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN npm run build

FROM php:8.5-apache-bookworm AS production

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig5 libpq5 \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers

COPY --from=php-extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

WORKDIR /var/www/html

COPY --from=dependencies --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /build/public/build /var/www/html/public/build
COPY docker/apache/000-default.conf.template /etc/apache2/sites-available/000-default.conf.template
COPY docker/ccfms-entrypoint.sh /usr/local/bin/ccfms-entrypoint

RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && printf '%s\n' \
        'expose_php=Off' \
        'display_errors=Off' \
        'log_errors=On' \
        'error_log=/proc/self/fd/2' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        > /usr/local/etc/php/conf.d/production.ini

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    TZ=Asia/Manila

EXPOSE 10000

ENTRYPOINT ["/bin/sh", "/usr/local/bin/ccfms-entrypoint"]
