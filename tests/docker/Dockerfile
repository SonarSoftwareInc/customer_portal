# PHP and Node with everything both test suites need, for a machine whose own
# PHP lacks an extension. See "Running the tests" in the README. It is not used
# in CI and is not part of the production image.
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends libgmp-dev libzip-dev \
 && docker-php-ext-install bcmath gmp zip \
 && pecl install pcov \
 && docker-php-ext-enable pcov \
 && rm -rf /var/lib/apt/lists/* /tmp/pear

# The PHP tests start the fake Sonar API (e2e/stub/server.mjs), which is Node.
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
