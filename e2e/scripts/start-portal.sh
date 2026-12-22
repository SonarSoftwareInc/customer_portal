#!/usr/bin/env bash
#
# Starts the portal for the end-to-end suite on PHP's built-in web server,
# pointed at the fake Sonar API (stub/server.mjs) and a throwaway database.
# Playwright runs this for you; `npm run portal` runs it by hand.
#
# Set E2E_PHP_DOCKER=1 to run PHP in a container, for a machine whose own PHP
# is missing an extension (pdo_sqlite and bcmath are the usual ones).
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
runtime="$root/e2e/.runtime"
port="${E2E_PORTAL_PORT:-8765}"
stub_port="${E2E_STUB_PORT:-8766}"

# APP_ENV stays "production" on purpose: under "testing" Laravel switches off
# CSRF verification, and the suite should exercise the portal as it ships.
export APP_ENV=production
export APP_DEBUG=false
# Throwaway key used only by the end-to-end suite. Never use it for a real install.
export APP_KEY='base64:lB09gUtATsEo8DHV0EkNQHTyGBNcFOI3+Dx32STMYMU='
export APP_URL="http://127.0.0.1:$port"
export DATABASE_URL="sqlite:///$runtime/database.sqlite"
export SONAR_URL="${SONAR_URL:-http://127.0.0.1:$stub_port}"
export API_USERNAME="${API_USERNAME:-e2e-api-user}"
export API_PASSWORD="${API_PASSWORD:-e2e-api-password}"
# Production uses Redis for both. The portal caches API responses with cache
# tags, which the file store cannot do, so the cache is per-request ("array"):
# every page load reads fresh data from the fake API.
export CACHE_DRIVER="${CACHE_DRIVER:-array}"
export SESSION_DRIVER="${SESSION_DRIVER:-file}"
export SESSION_SECURE_COOKIE=false
export MAIL_MAILER=log
export QUEUE_CONNECTION=sync
# Application errors go to stderr, which ends up in .runtime/portal.log below.
export LOG_CHANNEL=stderr
# MAIL_MAILER=log writes each email at the debug level, below the portal's
# default of warning. The tests read the one-time links out of those emails
# (support/mail.ts), so the level has to be lowered here.
export LOG_LEVEL=debug
export PHP_CLI_SERVER_WORKERS=4

passed_to_php=(APP_ENV APP_DEBUG APP_KEY APP_URL DATABASE_URL SONAR_URL API_USERNAME API_PASSWORD
    CACHE_DRIVER SESSION_DRIVER SESSION_SECURE_COOKIE MAIL_MAILER QUEUE_CONNECTION LOG_CHANNEL
    LOG_LEVEL PHP_CLI_SERVER_WORKERS REDIS_HOST REDIS_PORT)

if [ "${E2E_PHP_DOCKER:-0}" = "1" ]; then
    image=customer-portal-tests
    container="customer-portal-e2e-$port"
    docker build --quiet --tag "$image" "$root/tests/docker" >/dev/null
    docker rm --force "$container" >/dev/null 2>&1 || true

    env_flags=()
    for name in "${passed_to_php[@]}"; do
        if [ -n "${!name+set}" ]; then env_flags+=(--env "$name"); fi
    done

    # Host networking so the portal and the fake API find each other on
    # 127.0.0.1, and the same path inside and out so DATABASE_URL holds.
    in_docker=(docker run --rm --init --network host --user "$(id -u):$(id -g)"
        --volume "$root:$root" "${env_flags[@]}")
    php_cli() { "${in_docker[@]}" --workdir "$PWD" "$image" php "$@"; }
    php_server() { exec "${in_docker[@]}" --workdir "$PWD" --name "$container" "$image" php "$@"; }
else
    for extension in pdo_sqlite bcmath; do
        if ! command php -m | grep -qix "$extension"; then
            echo "PHP is missing the $extension extension. Install it, or rerun with E2E_PHP_DOCKER=1." >&2
            exit 1
        fi
    done
    php_cli() { command php "$@"; }
    php_server() { exec php "$@"; }
fi

if [ ! -f "$root/vendor/autoload.php" ]; then
    echo "vendor/ is missing. Run 'composer install' in $root first." >&2
    exit 1
fi

mkdir -p "$runtime"
rm -f "$runtime/database.sqlite"
touch "$runtime/database.sqlite"

cd "$root"
# A cached config would ignore every variable exported above.
php_cli artisan config:clear >/dev/null
php_cli artisan route:clear >/dev/null
php_cli artisan migrate --force
# The key that unlocks /settings is random and only ever printed here, so keep
# it where the tests can read it (support/settings.ts).
# --no-ansi: a CI runner sets FORCE_COLOR, and the colour codes would hide the line from sed.
php_cli artisan sonar:settingskey --no-ansi | sed -n 's/^Settings key is //p' | tr -d '\r\n' >"$runtime/settings-key"
if [ ! -s "$runtime/settings-key" ]; then
    echo "Could not read the settings key from 'php artisan sonar:settingskey'." >&2
    exit 1
fi

# The built-in server logs every request, so its output goes to a file rather
# than into the test report. Look there when a page unexpectedly returns a 500.
echo "Portal listening on http://127.0.0.1:$port (log: $runtime/portal.log)"
cd "$root/public"
exec >"$runtime/portal.log" 2>&1
php_server -S "127.0.0.1:$port" "$root/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
