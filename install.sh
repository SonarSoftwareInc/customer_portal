#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF'
Usage: sudo ./install.sh [--skip-certbot]

  --skip-certbot  Do not request a Let's Encrypt certificate. Use this when your own
                  reverse proxy, load balancer or CDN handles HTTPS for the portal and
                  Let's Encrypt cannot reach this server on port 80. The portal gets a
                  self-signed certificate instead. See "Running behind a proxy" in
                  README.md. The choice is saved in .env, so running the script again
                  keeps it.
  -h, --help      Show this help.
EOF
}

SKIP_CERTBOT_OPTION=false
for arg in "$@"; do
    case "$arg" in
        --skip-certbot) SKIP_CERTBOT_OPTION=true ;;
        -h|--help) usage; exit 0 ;;
        *) echo "Unknown option: $arg"; echo; usage; exit 1 ;;
    esac
done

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

# --skip-certbot is saved in .env, so running the script again keeps a portal
# behind a proxy off Let's Encrypt without the option being given again.
if [ "$SKIP_CERTBOT_OPTION" = true ]; then
    SKIP_CERTBOT=true
elif [ "${SKIP_CERTBOT:-false}" = true ]; then
    echo "### SKIP_CERTBOT=true is set in .env, so no Let's Encrypt certificate will be requested."
else
    SKIP_CERTBOT=false
fi

# lsof is missing from minimal Ubuntu images, and the port check below needs it.
if ! [ -x "$(command -v lsof)" ]; then
    apt-get update
    apt-get install -y lsof
fi

# With --skip-certbot the self-signed certificate is made with openssl.
if [ "$SKIP_CERTBOT" = true ] && ! [ -x "$(command -v openssl)" ]; then
    apt-get update
    apt-get install -y openssl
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
if [ "$SKIP_CERTBOT" = true ]; then
    # The email address is only used to register with Let's Encrypt.
    EMAIL_ADDRESS="${EMAIL_ADDRESS:-}"
else
    ask EMAIL_ADDRESS -ep "Enter your email address: " -i "${EMAIL_ADDRESS:-}"
fi

# New installations restrict forwarded headers to the proxies listed in TRUSTED_PROXIES.
TRUSTED_PROXIES_ENABLED="${TRUSTED_PROXIES_ENABLED:-true}"
if [ "$TRUSTED_PROXIES_ENABLED" = "true" ] && [ "$SKIP_CERTBOT" = true ]; then
    # Customers always come through the proxy here. A blank list would make the
    # portal treat the proxy as the client, so every customer would share one
    # set of limits on failed login, sign-up and password reset attempts.
    echo "Customers reach the portal through your proxy. Enter the proxy addresses or CIDR ranges to trust,"
    echo "comma-separated, or * if nothing but the proxy can reach the portal."
    while :; do
        ask TRUSTED_PROXIES -ep "Trusted proxies: " -i "${TRUSTED_PROXIES:-}"
        TRUSTED_PROXIES="${TRUSTED_PROXIES//[[:space:]]/}"
        if [ -n "$TRUSTED_PROXIES" ]; then
            break
        fi
        echo "### Enter at least one address or CIDR range, or *."
    done
elif [ "$TRUSTED_PROXIES_ENABLED" = "true" ]; then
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
        SKIP_CERTBOT='$SKIP_CERTBOT'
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

# nginx in the portal container serves HTTPS with the certificate in this
# directory, and does not start without one.
CERT_DIR="./data/certbot/conf/live/$NGINX_HOST"

delete_certificate() {
    rm -rf "./data/certbot/conf/live/$NGINX_HOST"
    rm -rf "./data/certbot/conf/archive/$NGINX_HOST"
    rm -rf "./data/certbot/conf/renewal/$NGINX_HOST.conf"
}

if [ "$SKIP_CERTBOT" = true ]; then
    # Let's Encrypt cannot reach a portal behind a proxy that handles HTTPS, so
    # a certificate it issued earlier could not be renewed, and the certbot
    # container would keep trying. Its renewal file tells it apart from a
    # certificate put here by hand.
    if [ -f "./data/certbot/conf/renewal/$NGINX_HOST.conf" ]; then
        echo "### Deleting the Let's Encrypt certificate for $NGINX_HOST ..."
        delete_certificate
    fi

    # Keep a certificate from an earlier run, or one put here for the proxy to
    # verify (README.md, "Running behind a proxy").
    if [ -f "$CERT_DIR/fullchain.pem" ] && [ -f "$CERT_DIR/privkey.pem" ]; then
        echo "### Keeping the existing certificate in $CERT_DIR"
    else
        echo "### Generating a self-signed certificate for $NGINX_HOST ..."
        mkdir -p "$CERT_DIR"
        openssl req -x509 -newkey rsa:4096 -sha256 -days 3650 -nodes \
            -keyout "$CERT_DIR/privkey.pem" \
            -out "$CERT_DIR/fullchain.pem" \
            -subj "/CN=$NGINX_HOST" \
            -addext "subjectAltName=DNS:$NGINX_HOST"
        chmod 600 "$CERT_DIR/privkey.pem"
    fi
    echo
else
    echo "### Deleting old certificate for $NGINX_HOST ..."
    delete_certificate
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
fi

$COMPOSE up -d --remove-orphans

until [ "`docker inspect -f {{.State.Running}} sonar-customerportal`"=="true" ]; do
    sleep 0.1;
done;

if [ "$SKIP_CERTBOT" = true ]; then
    echo "### HTTPS is left to your proxy. Have it connect to this server over HTTPS on port 443 and accept"
    echo "### the portal's self-signed certificate. Do not send it to port 80: the portal redirects that to"
    echo "### HTTPS, so requests would loop. See \"Running behind a proxy\" in README.md."
    echo
else
    echo "### Reconfiguring renewal method to webroot..."

    $COMPOSE run --rm \
        --entrypoint "\
          certbot certonly --webroot \
            -d $NGINX_HOST \
            -w /var/www/certbot \
            --force-renewal" certbot
    echo
fi

echo "### The app key is: $APP_KEY";
echo "### Back this up somewhere in case you need it."
docker exec sonar-customerportal sh -c "/etc/my_init.d/99_init_laravel.sh && cd /var/www/html && setuser www-data php artisan sonar:settingskey"
echo "### Navigate to https://$NGINX_HOST/settings and use the above settings key configure your portal."
