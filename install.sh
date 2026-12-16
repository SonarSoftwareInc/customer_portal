#!/usr/bin/env bash
set -euo pipefail

if [ $UID != 0 ]; then
    echo This must be run as root.
    exit 1
fi

if ! [ -x "$(command -v docker)" ]; then
    echo "### docker is not installed, installing it now..."
    apt-get update
    apt-get install -y ca-certificates curl
    # apt-key was removed in Ubuntu 26.04, so the signing key is stored as a
    # keyring file that the repository entry points to.
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}") stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update
    apt-get install -y docker-ce docker-ce-cli containerd.io docker-compose-plugin
fi

# Docker Compose v2 is required. The legacy standalone docker-compose v1 binary
# negotiates Docker API 1.36, which Docker Engine 29 and newer reject with
# "client version 1.36 is too old", blocking installs and restarts.
if ! docker compose version >/dev/null 2>&1; then
    echo "### Docker Compose v2 is not available, installing it now..."
    apt-get update
    # docker-compose-plugin comes from Docker's apt repository. Hosts running
    # Ubuntu's own docker.io package get Compose v2 as docker-compose-v2 instead.
    apt-get install -y docker-compose-plugin || apt-get install -y docker-compose-v2
fi
if ! docker compose version >/dev/null 2>&1; then
    echo "### Docker Compose v2 could not be installed. Install it, then run this script again."
    exit 1
fi
COMPOSE="docker compose"

if [ -f .env ]; then
    read -p "### WARNING: Your environment appears to already be set up. Set it up again? [y/N] " -i n -n 1 -r
    echo
    [[ ! $REPLY =~ ^[Yy]$ ]] && exit 1;

    sed -i '/API_PASSWORD=/d' .env
    source .env

    # An existing portal keeps its current proxy handling unless .env already turned the restriction on.
    TRUSTED_PROXIES_ENABLED="${TRUSTED_PROXIES_ENABLED:-false}"

    # A .env written before the move to WUD has no WUD_ADMIN_PASSWORD, and
    # docker compose refuses to run any command without it.
    export WUD_ADMIN_PASSWORD="${WUD_ADMIN_PASSWORD:-$(head -c24 /dev/urandom | base64 | tr -d '/+=')}"
    $COMPOSE stop
fi

# lsof is missing from minimal Ubuntu images, and the port check below needs it.
if ! [ -x "$(command -v lsof)" ]; then
    apt-get update
    apt-get install -y lsof
fi

# curl can also be missing, and the wait for the portal to answer on port 80 needs it.
if ! [ -x "$(command -v curl)" ]; then
    apt-get update
    apt-get install -y curl
fi

if lsof -Pi -sTCP:LISTEN | grep -P ':(80|443)[^0-9]' >/dev/null ; then
    read -p "Port 80 and/or 443 is currently in use. Do you wish to continue anyway? [y/N] " -i n -n 1 -r
    echo
    [[ ! $REPLY =~ ^[Yy]$ ]] && exit 1;
fi

APP_KEY="base64:$(head -c32 /dev/urandom | base64)";
WUD_ADMIN_PASSWORD="${WUD_ADMIN_PASSWORD:-$(head -c24 /dev/urandom | base64 | tr -d '/+=')}";
# The values are written to .env single-quoted (see below), so they cannot
# contain a single quote. Ask again rather than exit: on a re-run the stack has
# already been stopped.
ask() {
    local var=$1
    shift
    while :; do
        read "$@" "${var?}"
        [[ ${!var} != *"'"* ]] && return
        echo
        echo "### This value cannot contain a single quote ('). Please enter it again."
    done
}
ask NGINX_HOST -ep "Enter your portal domain name (such as portal.example.com): " -i "${NGINX_HOST:-}"
ask API_USERNAME -ep "Enter Your API Username: " -i "${API_USERNAME:-}"
ask API_PASSWORD -esp "Enter Your API Password (output will not be displayed): "
echo
ask SONAR_URL -ep "Enter Your Instance URL (e.g. https://example.sonar.software): " -i "${SONAR_URL:-}"
ask EMAIL_ADDRESS -ep "Enter your email address: " -i "${EMAIL_ADDRESS:-}"

# New installations restrict forwarded headers to the proxies listed in TRUSTED_PROXIES.
TRUSTED_PROXIES_ENABLED="${TRUSTED_PROXIES_ENABLED:-true}"
if [ "$TRUSTED_PROXIES_ENABLED" = "true" ]; then
    echo "If the portal is reached through a load balancer, reverse proxy or tunnel, enter the proxy addresses or"
    echo "CIDR ranges to trust, comma-separated, or * if nothing but the proxy can reach the portal."
    echo "Leave this blank if customers connect to this server directly."
    ask TRUSTED_PROXIES -ep "Trusted proxies (usually blank): " -i "${TRUSTED_PROXIES:-}"
    # Keep the list a single comma-separated value with no spaces.
    TRUSTED_PROXIES="${TRUSTED_PROXIES//[[:space:]]/}"
fi

TRIMMED_SONAR_URL=$(echo "$SONAR_URL" | sed 's:/*$::')

# Values are written single-quoted: Docker Compose v2 expands $NAME and drops
# anything after " #" in unquoted .env values, which would corrupt passwords.
cat <<- EOF > ".env"
        APP_KEY='$APP_KEY'
        NGINX_HOST='$NGINX_HOST'
        API_USERNAME='$API_USERNAME'
        API_PASSWORD='$API_PASSWORD'
        SONAR_URL='$TRIMMED_SONAR_URL'
        EMAIL_ADDRESS='$EMAIL_ADDRESS'
        TRUSTED_PROXIES_ENABLED='$TRUSTED_PROXIES_ENABLED'
        TRUSTED_PROXIES='${TRUSTED_PROXIES:-}'
        WUD_ADMIN_PASSWORD='$WUD_ADMIN_PASSWORD'
EOF

export APP_KEY
export NGINX_HOST
export API_USERNAME
export API_PASSWORD
export SONAR_URL
export EMAIL_ADDRESS
export WUD_ADMIN_PASSWORD

docker pull sonarsoftware/customerportal:next

echo "### Deleting old certificate for $NGINX_HOST ..."
rm -rf ./data/certbot/conf/live/$NGINX_HOST && \
rm -rf ./data/certbot/conf/archive/$NGINX_HOST && \
rm -rf ./data/certbot/conf/renewal/$NGINX_HOST.conf
echo

echo "### Requesting Let's Encrypt certificate for $NGINX_HOST ..."

case "$EMAIL_ADDRESS" in
  "") email_arg="--register-unsafely-without-email" ;;
  *) email_arg="--email $EMAIL_ADDRESS" ;;
esac

$COMPOSE run --rm \
    -p 80:80 \
    -p 443:443 \
    --entrypoint "\
      certbot certonly --standalone \
        $email_arg \
        -d $NGINX_HOST \
        --rsa-key-size 4096 \
        --agree-tos \
        --force-renewal" certbot
echo

$COMPOSE up -d --remove-orphans

# The portal's nginx starts only after its startup scripts finish. Wait until
# it answers on port 80, where it serves Let's Encrypt's challenge files from
# /var/www/certbot. curl prints the HTTP status code, or 000 while nothing answers.
echo "### Waiting for the portal to answer on port 80..."
deadline=$((SECONDS + 300))
until [[ $(curl -s -o /dev/null -w '%{http_code}' --max-time 5 -H "Host: $NGINX_HOST" \
        http://127.0.0.1/.well-known/acme-challenge/) == [1-5][0-9][0-9] ]]; do
    if [ "$SECONDS" -ge "$deadline" ]; then
        echo "### The portal did not answer on port 80 within 5 minutes. See: sudo $COMPOSE logs app"
        exit 1
    fi
    sleep 1
done

echo "### Switching certificate renewal to the webroot method..."

# certonly would issue a second certificate here, and Let's Encrypt allows only
# 5 a week for the same domain. reconfigure saves the new method after a test
# renewal against Let's Encrypt's staging server, whose certificates are not
# kept and do not count toward that limit.
if ! $COMPOSE run --rm \
    --entrypoint "\
      certbot reconfigure \
        --cert-name $NGINX_HOST \
        --webroot \
        -w /var/www/certbot" certbot; then
    echo "### The certificate for $NGINX_HOST was issued, but it is still set to renew with certbot's own web server,"
    echo "### which cannot work now that the portal holds port 80. Once the portal answers on port 80, run this to"
    echo "### renew through the portal instead:"
    echo "###   sudo $COMPOSE run --rm --entrypoint \"certbot reconfigure --cert-name $NGINX_HOST --webroot -w /var/www/certbot\" certbot"
    echo "### Running install.sh again would request another certificate."
    exit 1
fi
echo

echo "### The app key is: $APP_KEY";
echo "### Back this up somewhere in case you need it."
docker exec sonar-customerportal sh -c "/etc/my_init.d/99_init_laravel.sh && cd /var/www/html && setuser www-data php artisan sonar:settingskey"
echo "### Navigate to https://$NGINX_HOST/settings and use the above settings key configure your portal."
