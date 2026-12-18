# PHP with the extensions the portal needs, for running the end-to-end suite on
# a machine whose own PHP lacks them (E2E_PHP_DOCKER=1). Not used in CI and not
# part of the production image.
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends libgmp-dev \
 && docker-php-ext-install bcmath gmp \
 && rm -rf /var/lib/apt/lists/*
