FROM phusion/baseimage:jammy-1.0.5 AS base

ENV LC_ALL C.UTF-8

ARG PHP_VERSION=8.3

# The package that holds the signing key of the PHP repository. Its checksum is
# pinned, so the build fails if the download is not the file that was reviewed.
# When packages.sury.org publishes a new keyring, check it and update the value.
ARG SURY_KEYRING_SHA256=7511384559c9ddf1d5ce5f60be429ae9d4e7d01d9480d6f1b7a30c0810cf8b60

RUN curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
 && echo "${SURY_KEYRING_SHA256}  /tmp/debsuryorg-archive-keyring.deb" | sha256sum -c - \
 && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
 && rm /tmp/debsuryorg-archive-keyring.deb \
 && echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list \
 && install_clean \
      gettext \
      nginx \
      php${PHP_VERSION}-fpm \
      php${PHP_VERSION}-bcmath \
      php${PHP_VERSION}-curl \
      php${PHP_VERSION}-gmp \
      php${PHP_VERSION}-mbstring \
      php${PHP_VERSION}-sqlite3 \
      php${PHP_VERSION}-zip \
      php${PHP_VERSION}-dom \
      unzip

# Ensure security certificates are up to date
RUN apt-get update \
 && apt-get install -y --reinstall ca-certificates \
 && update-ca-certificates

WORKDIR /var/www/html

COPY --chown=www-data --from=composer:2.11 /usr/bin/composer /tmp/composer
COPY composer.json composer.lock ./
RUN mkdir -p vendor \
 && chown www-data:www-data vendor \
 && COMPOSER_CACHE_DIR=/dev/null setuser www-data /tmp/composer install --no-dev --no-interaction --no-scripts --no-autoloader

COPY --chown=www-data . .

RUN COMPOSER_CACHE_DIR=/dev/null setuser www-data /tmp/composer install --no-dev --no-interaction --no-scripts --classmap-authoritative \
 && rm -rf /tmp/composer

COPY deploy/conf/nginx/sonar-customerportal.template /etc/nginx/conf.d/customerportal.template

COPY deploy/conf/php-fpm/ /etc/php/8.3/fpm/

COPY deploy/conf/cron.d/* /etc/cron.d/
RUN chmod -R go-w /etc/cron.d

RUN mkdir -p /etc/my_init.d
COPY deploy/*.sh /etc/my_init.d/

RUN mkdir /etc/service/php-fpm
COPY deploy/services/php-fpm.sh /etc/service/php-fpm/run

RUN mkdir /etc/service/nginx
COPY deploy/services/nginx.sh /etc/service/nginx/run

VOLUME /var/www/html/storage
EXPOSE 80 443
