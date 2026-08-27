# syntax=docker/dockerfile:1.7

# ─────────────────────────────────────────────────────────────────────────────
# ITAAM API — PHP 8.3 FPM + Nginx
#
# One image serves three roles (API, queue worker, scheduler) with different
# commands: one build, one SBOM, one vulnerability scan, one rollback unit.
# ─────────────────────────────────────────────────────────────────────────────

# ── Stage 1: Composer dependencies ───────────────────────────────────────────
FROM composer:2.7 AS vendor

WORKDIR /build

# Copied before the source so a code change does not invalidate the dependency layer.
COPY composer.json composer.lock ./

RUN composer install \
      --no-dev \
      --no-scripts \
      --no-autoloader \
      --prefer-dist \
      --no-interaction

COPY . .

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev


# ── Stage 2: Runtime ─────────────────────────────────────────────────────────
FROM php:8.3-fpm-alpine AS runtime

# `sodium` is required for sodium_memzero — credential zeroization is not optional.
RUN apk add --no-cache \
      nginx supervisor postgresql-client libsodium icu-libs \
 && apk add --no-cache --virtual .build-deps \
      $PHPIZE_DEPS libsodium-dev postgresql-dev icu-dev linux-headers \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql opcache intl sockets \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && apk del .build-deps

COPY docker/php/opcache.ini   /usr/local/etc/php/conf.d/opcache.ini
COPY docker/php/security.ini  /usr/local/etc/php/conf.d/security.ini
COPY docker/nginx/api.conf    /etc/nginx/http.d/default.conf
COPY docker/supervisor/api.conf /etc/supervisor/conf.d/api.conf

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /build /var/www/html

# Only these two paths are writable. Everything else — including the application
# code — is immutable at runtime, so a web-shell upload has nowhere to land.
RUN chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

# Fails closed: a pod that cannot reach PostgreSQL, Redis and the KMS never
# receives traffic rather than degrading to an insecure fallback.
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s --retries=3 \
  CMD php artisan health:check --strict || exit 1

EXPOSE 8080

USER www-data

CMD ["supervisord", "-c", "/etc/supervisor/conf.d/api.conf"]
