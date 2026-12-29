# syntax=docker/dockerfile:1

FROM composer:2 AS composer

FROM dunglas/frankenphp:1-php8.4-alpine

RUN install-php-extensions pdo_mysql intl bcmath opcache pcntl zip

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app

# "true" also installs the dev packages (faker, phpunit, pint) for a local image.
ARG INSTALL_DEV=false

COPY composer.json composer.lock ./
RUN if [ "$INSTALL_DEV" = "true" ]; then \
        composer install --no-interaction --no-scripts --no-autoloader --prefer-dist; \
    else \
        composer install --no-interaction --no-scripts --no-autoloader --prefer-dist --no-dev; \
    fi

COPY . .

RUN if [ "$INSTALL_DEV" = "true" ]; then \
        composer dump-autoload --optimize; \
    else \
        composer dump-autoload --optimize --no-dev; \
    fi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-fam.ini
COPY docker/entrypoint.sh /usr/local/bin/fam-entrypoint
RUN chmod +x /usr/local/bin/fam-entrypoint

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["fam-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
