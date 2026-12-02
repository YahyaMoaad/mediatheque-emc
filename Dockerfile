# Application image: FrankenPHP (PHP 8.4 + Caddy web server in a single process).
# Built and started by `docker compose up -d --build` (see INSTALL.md).
FROM dunglas/frankenphp:1-php8.4-bookworm

# PHP extensions needed by Symfony, Doctrine (MySQL), Intl and Composer.
RUN install-php-extensions pdo_mysql intl zip opcache apcu

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=prod

WORKDIR /app

COPY docker/php/conf.d/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile

# Dependencies first, so that this layer stays cached while only the sources change.
# Dev dependencies are installed on purpose: the demo data (DoctrineFixturesBundle + Faker)
# and the test suite must run inside the container (see docs/DECISIONS.md, 2026-12-02).
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY . .

# Throwaway secret for build-time commands only; the real one is set at start-up (entrypoint).
RUN set -eux; \
    composer dump-autoload --optimize; \
    export APP_SECRET=build-only-not-a-secret; \
    php bin/console importmap:install; \
    php bin/console assets:install public; \
    php bin/console asset-map:compile; \
    rm -rf var/cache var/log; \
    sed -i 's/\r$//' docker/php/docker-entrypoint.sh; \
    chmod +x docker/php/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["docker/php/docker-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
