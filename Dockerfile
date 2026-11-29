# Development image for running the tests and checks locally with the PHP extensions the package needs.
# Usage is described in the Testing section of README.md.
ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git libgmp-dev libicu-dev unzip \
    && docker-php-ext-install bcmath gmp intl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# the global configuration is owned by root and only read by the host user the container runs as,
# the cache is created by that user in /tmp
ENV COMPOSER_HOME=/etc/composer
ENV COMPOSER_CACHE_DIR=/tmp/composer-cache

# the Pest plugin is not needed, disabled like in CI so that a non-interactive install does not fail on it
# (written directly, `composer config --global` creates files readable only by root)
RUN mkdir -p "$COMPOSER_HOME" \
    && printf '{"config": {"allow-plugins": {"pestphp/pest-plugin": false}}}\n' > "$COMPOSER_HOME/config.json"

WORKDIR /app
