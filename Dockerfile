# Development image for running the tests and checks locally with the PHP extensions the package needs.
# Usage is described in the Testing section of CONTRIBUTING.md.
ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-cli

# mbstring needed by PHPUnit is not built into the PHP 8.6+ images, zip is required by Filament installed
# in the test application (bin/upgrade-test-app), the locale with a decimal comma is needed
# by FloatConverterTest::testDoesNotDependOnTheLocale()
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libgmp-dev libicu-dev libonig-dev libzip-dev locales unzip \
    && docker-php-ext-install bcmath gmp intl zip \
    && if ! php -m | grep -qx mbstring; then docker-php-ext-install mbstring; fi \
    && sed -i 's/^# *de_DE.UTF-8 UTF-8/de_DE.UTF-8 UTF-8/' /etc/locale.gen \
    && locale-gen \
    && rm -rf /var/lib/apt/lists/*

# the locale test fails instead of being skipped when the locale is missing
ENV LARAVEL_MONEY_REQUIRE_LOCALE=1

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# code coverage driver for `composer coverage`, installed by PIE, because the PHP 8.6+ images have no PECL
COPY --from=ghcr.io/php/pie:bin /pie /usr/bin/pie

# PHP 8.6 is supported only by an unreleased commit of pcov yet, the condition can be removed after its release
RUN if php -r 'exit(PHP_VERSION_ID >= 80600 ? 0 : 1);'; then \
        pie install 'pecl/pcov:dev-develop#c96a5742073e1c42e1d519f5b64bcfce28b1c644'; \
    else \
        pie install pecl/pcov; \
    fi

# the global configuration is owned by root and only read by the host user the container runs as,
# the cache is created by that user in /tmp
ENV COMPOSER_HOME=/etc/composer
ENV COMPOSER_CACHE_DIR=/tmp/composer-cache

RUN mkdir -p "$COMPOSER_HOME"

WORKDIR /app
