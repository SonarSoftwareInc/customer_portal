#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF'
Usage: sudo ./install.sh [--skip-certbot]

  --skip-certbot  Do not request a Let's Encrypt certificate. Use this when your own
                  reverse proxy, load balancer or CDN handles HTTPS for the portal and
                  Let's Encrypt cannot reach this server on port 80. The portal gets a
                  self-signed certificate instead. See "HTTPS handled by your proxy"
                  in README.md. The choice is saved in .env, so running the script
                  again keeps it.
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

# When this script's output is piped, as README.md shows, sudo-rs (Ubuntu 26.04's
# default sudo) never resumes a child process that gets stopped for changing the
# terminal's settings. apt-get does that whenever its stdin is a terminal.
# https://bugs.launchpad.net/bugs/2150073
# Without a terminal, dpkg cannot ask about a config file the admin wrote or
# edited, such as /etc/containerd/config.toml, and fails unless told to keep it.
apt_install() {
    apt-get install -y \
        -o Dpkg::Options::=--force-confdef \
        -o Dpkg::Options::=--force-confold \
        "$@" </dev/null
}

if ! [ -x "$(command -v docker)" ]; then
    echo "### docker is not installed, installing it now..."
    apt-get update
    apt_install ca-certificates curl
    # apt-key was removed in Ubuntu 26.04, so the signing key is stored as a
    # keyring file that the repository entry points to.
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}") stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update
    apt_install docker-ce docker-ce-cli containerd.io docker-compose-plugin
fi

# Docker Compose v2 is required. The legacy standalone docker-compose v1 binary
# negotiates Docker API 1.36, which Docker Engine 29 and newer reject with
# "client version 1.36 is too old", blocking installs and restarts.
if ! docker compose version >/dev/null 2>&1; then
    echo "### Docker Compose v2 is not available, installing it now..."
    apt-get update
    # docker-compose-plugin comes from Docker's apt repository. Hosts running
    # Ubuntu's own docker.io package get Compose v2 as docker-compose-v2 instead.
    apt_install docker-compose-plugin || apt_install docker-compose-v2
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
# behind a proxy off Let's Encrypt without the option being given again. The
# Let's Encrypt path deletes the current certificate, so a value that is not
# recognized is asked about rather than taken as false.
if [ "$SKIP_CERTBOT_OPTION" = true ]; then
    SKIP_CERTBOT=true
else
    SKIP_CERTBOT="${SKIP_CERTBOT:-false}"
    case "${SKIP_CERTBOT,,}" in
        true|yes|on|1) SKIP_CERTBOT=true ;;
        false|no|off|0|"") SKIP_CERTBOT=false ;;
        *)
            read -p "### SKIP_CERTBOT in .env is '$SKIP_CERTBOT'. Does your own proxy handle HTTPS, so Let's Encrypt should be skipped? [y/N] " -n 1 -r
            echo
            if [[ $REPLY =~ ^[Yy]$ ]]; then SKIP_CERTBOT=true; else SKIP_CERTBOT=false; fi
            ;;
    esac
    if [ "$SKIP_CERTBOT" = true ]; then
        echo "### SKIP_CERTBOT is set in .env, so no Let's Encrypt certificate will be requested."
    fi
fi

# lsof is missing from minimal Ubuntu images, and the port check below needs it.
if ! [ -x "$(command -v lsof)" ]; then
    apt-get update
    apt_install lsof
fi

# curl can also be missing, and the wait for the portal to answer on port 80
# needs it.
if ! [ -x "$(command -v curl)" ]; then
    apt-get update
    apt_install curl
fi

# With --skip-certbot the self-signed certificate is made with openssl.
if [ "$SKIP_CERTBOT" = true ] && ! [ -x "$(command -v openssl)" ]; then
    apt-get update
    apt_install openssl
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
# The domain goes into the nginx configuration, the certbot command and the
# self-signed certificate, so it can only be a plain domain name.
valid_domain() {
    local label='[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?'
    local re="^${label}(\\.${label})*\$"
    [ ${#1} -le 253 ] && [[ $1 =~ $re ]]
}
# Laravel trusts * on its own, or a list of IP addresses and CIDR ranges.
# Anything else, such as a host name, matches no proxy, so the portal would
# see every customer as the proxy. PHP rejects IPv4 octets with a leading
# zero, so they are rejected here too.
valid_ipv4() {
    local octet='(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])'
    local re="^${octet}(\\.${octet}){3}\$"
    [[ $1 =~ $re ]]
}
# Eight groups of up to four hex digits, where :: stands for one or more groups
# of zeros and may appear once. An IPv4 address can stand for the last two groups.
valid_ipv6() {
    local addr=$1 group='[0-9A-Fa-f]{1,4}' head tail part colons groups=0
    local list="^${group}(:${group})*\$"
    if [[ $addr == *.* ]]; then
        valid_ipv4 "${addr##*:}" || return 1
        addr="${addr%:*}:0:0"
    fi
    if [[ $addr == *::* ]]; then
        [[ $addr == *::*::* ]] && return 1
        head=${addr%%::*}
        tail=${addr#*::}
        for part in "$head" "$tail"; do
            [ -z "$part" ] && continue
            [[ $part =~ $list ]] || return 1
            colons=${part//[^:]/}
            groups=$((groups + ${#colons} + 1))
        done
        [ "$groups" -le 7 ]
    else
        [[ $addr =~ $list ]] || return 1
        colons=${addr//[^:]/}
        [ "${#colons}" -eq 7 ]
    fi
}
# A /0 range matches every address, so Laravel would trust whatever a customer
# puts in X-Forwarded-For. * trusts only the address that connects, so it is
# the safe way to trust any proxy.
valid_proxy_entry() {
    local addr=${1%%/*} mask="" max
    if [[ $1 == */* ]]; then
        mask=${1#*/}
        [[ $mask =~ ^[1-9][0-9]{0,2}$ ]] || return 1
    fi
    if valid_ipv4 "$addr"; then
        max=32
    elif [[ $addr == *:* ]] && valid_ipv6 "$addr"; then
        max=128
    else
        return 1
    fi
    [ -z "$mask" ] || [ "$mask" -le "$max" ]
}
valid_proxies() {
    local rest="$1," entry
    [ "$1" = "*" ] && return 0
    while [ -n "$rest" ]; do
        entry=${rest%%,*}
        rest=${rest#*,}
        valid_proxy_entry "$entry" || return 1
    done
}
proxies_error() {
    if [[ ",$1," =~ /0+, ]]; then
        echo "### A /0 range would let customers choose the IP address the portal sees. Enter * on its own to trust"
        echo "### whatever connects to this server, or list your proxy's addresses."
    else
        echo "### Enter IP addresses or CIDR ranges, such as 203.0.113.10 or 10.0.0.0/8, separated by commas, or * on its own."
    fi
}
PREVIOUS_NGINX_HOST="${NGINX_HOST:-}"
while :; do
    ask NGINX_HOST -ep "Enter your portal domain name (such as portal.example.com): " -i "${NGINX_HOST:-}"
    valid_domain "$NGINX_HOST" && break
    echo
    echo "### Enter a domain name such as portal.example.com, using only letters, digits, hyphens and dots."
done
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
# The portal reads the value with PHP's boolean filter, so read it the same way.
case "${TRUSTED_PROXIES_ENABLED,,}" in
    true|yes|on|1) TRUSTED_PROXIES_ENABLED=true ;;
    *) TRUSTED_PROXIES_ENABLED=false ;;
esac
if [ "$TRUSTED_PROXIES_ENABLED" = "true" ] && [ "$SKIP_CERTBOT" = true ]; then
    # Customers always come through the proxy here. A blank list would make the
    # portal treat the proxy as the client, so every customer would share one
    # set of limits on failed login, sign-up and password reset attempts.
    echo "Customers reach the portal through your proxy. Enter the IP addresses or CIDR ranges your proxy"
    echo "connects from, comma-separated, or * if a firewall lets nothing but the proxy reach this server."
    while :; do
        ask TRUSTED_PROXIES -ep "Trusted proxies: " -i "${TRUSTED_PROXIES:-}"
        TRUSTED_PROXIES="${TRUSTED_PROXIES//[[:space:]]/}"
        valid_proxies "$TRUSTED_PROXIES" && break
        proxies_error "$TRUSTED_PROXIES"
    done
elif [ "$TRUSTED_PROXIES_ENABLED" = "true" ]; then
    echo "If the portal is reached through a load balancer, reverse proxy or tunnel, enter the proxy addresses or"
    echo "CIDR ranges to trust, comma-separated, or * if nothing but the proxy can reach the portal."
    echo "Leave this blank if customers connect to this server directly."
    while :; do
        ask TRUSTED_PROXIES -ep "Trusted proxies (usually blank): " -i "${TRUSTED_PROXIES:-}"
        # Keep the list a single comma-separated value with no spaces.
        TRUSTED_PROXIES="${TRUSTED_PROXIES//[[:space:]]/}"
        if [ -z "$TRUSTED_PROXIES" ] || valid_proxies "$TRUSTED_PROXIES"; then
            break
        fi
        proxies_error "$TRUSTED_PROXIES"
    done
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
RENEWAL_CONF="./data/certbot/conf/renewal/$NGINX_HOST.conf"

delete_certificate() {
    rm -rf "./data/certbot/conf/live/$NGINX_HOST"
    rm -rf "./data/certbot/conf/archive/$NGINX_HOST"
    rm -rf "$RENEWAL_CONF"
}

# The portal and certbot containers can write to data/certbot/conf. This script
# runs as root on the host, so a link there that leads anywhere else must not
# get it to change or delete files outside that folder.
CONF_REAL=$(realpath -m ./data/certbot/conf)
for dir in live archive renewal; do
    if [ "$(realpath -m "./data/certbot/conf/$dir")" != "$CONF_REAL/$dir" ]; then
        echo "### data/certbot/conf/$dir is a link, and this script does not follow it. Remove the link itself with"
        echo "###   sudo rm ./data/certbot/conf/$dir"
        echo "### then run this script again."
        exit 1
    fi
done

if [ "$SKIP_CERTBOT" = true ]; then
    # Let's Encrypt cannot reach a portal behind a proxy that handles HTTPS, so
    # the certbot container must stop trying to renew a certificate it issued
    # here earlier; its renewal file marks one. A certificate Let's Encrypt
    # issued is replaced. One put in its place (README.md, "HTTPS handled by
    # your proxy") is kept: copying it into live/ writes through certbot's
    # symlinks into archive/, so only the renewal file is removed.
    if [ "$PREVIOUS_NGINX_HOST" != "$NGINX_HOST" ] && valid_domain "$PREVIOUS_NGINX_HOST" \
        && [ -f "./data/certbot/conf/renewal/$PREVIOUS_NGINX_HOST.conf" ]; then
        echo "### Turning off Let's Encrypt renewal for the previous domain, $PREVIOUS_NGINX_HOST ..."
        rm -f "./data/certbot/conf/renewal/$PREVIOUS_NGINX_HOST.conf"
    fi
    if [ -f "$RENEWAL_CONF" ]; then
        # No readable certificate means there is nothing to keep.
        issuer=$(openssl x509 -in "$CERT_DIR/fullchain.pem" -noout -issuer 2>/dev/null || true)
        if [ -z "$issuer" ] || [[ $issuer == *"Let's Encrypt"* ]]; then
            echo "### Deleting the Let's Encrypt certificate for $NGINX_HOST ..."
            delete_certificate
        else
            echo "### Turning off Let's Encrypt renewal for $NGINX_HOST ..."
            rm -f "$RENEWAL_CONF"
        fi
    fi

    # certbot's own links from live/ into archive/ stay inside the folder.
    for path in "$CERT_DIR" "$CERT_DIR/fullchain.pem" "$CERT_DIR/privkey.pem"; do
        if [ -e "$path" ] || [ -L "$path" ]; then
            target=$(realpath -m "$path")
            if [[ $target != "$CONF_REAL"/* ]]; then
                echo "### $path leads to $target, outside data/certbot/conf. Remove it"
                echo "### (rm removes a link, not the file it leads to), then run this script again."
                exit 1
            fi
        fi
    done

    # Keep a certificate from an earlier run, or one put here for the proxy to verify.
    if [ -f "$CERT_DIR/fullchain.pem" ] && [ -f "$CERT_DIR/privkey.pem" ]; then
        echo "### Keeping the existing certificate in $CERT_DIR"
        chmod 600 "$CERT_DIR/privkey.pem"
    else
        echo "### Generating a self-signed certificate for $NGINX_HOST ..."
        # A certificate's common name holds at most 64 characters. The full
        # domain name is in subjectAltName either way.
        cn="$NGINX_HOST"
        if [ ${#cn} -gt 64 ]; then
            cn="Sonar Customer Portal"
        fi
        mkdir -p "$CERT_DIR"
        # openssl writes through a link, even one that leads nowhere yet, so
        # remove what is there first. rm removes a link itself.
        rm -f "$CERT_DIR/privkey.pem" "$CERT_DIR/fullchain.pem"
        openssl req -x509 -newkey rsa:4096 -sha256 -days 3650 -nodes \
            -keyout "$CERT_DIR/privkey.pem" \
            -out "$CERT_DIR/fullchain.pem" \
            -subj "/CN=$cn" \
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

# The portal's nginx starts only after its startup scripts finish. Wait until it
# answers on port 80: Let's Encrypt's challenge files are served from there, and
# the settings key step below runs 99_init_laravel.sh again, which can fail while
# the container's own run of it is still clearing and rebuilding the same caches.
# curl prints the HTTP status code, or 000 while nothing answers.
echo "### Waiting for the portal to answer on port 80..."
PORTAL_ANSWERED=true
deadline=$((SECONDS + 300))
until [[ $(curl -s -o /dev/null -w '%{http_code}' --max-time 5 -H "Host: $NGINX_HOST" \
        http://127.0.0.1/.well-known/acme-challenge/) == [1-5][0-9][0-9] ]]; do
    if [ "$SECONDS" -ge "$deadline" ]; then
        echo "### The portal did not answer on port 80 within 5 minutes. See: sudo $COMPOSE logs app"
        PORTAL_ANSWERED=false
        break
    fi
    sleep 1
done

if [ "$SKIP_CERTBOT" = true ]; then
    echo "### HTTPS is left to your proxy. Have it connect to this server over HTTPS on port 443, not port 80:"
    echo "### the portal redirects port 80 to HTTPS, so requests would loop. Let nothing but the proxy reach"
    echo "### this server. See \"HTTPS handled by your proxy\" in README.md, which also covers verifying the"
    echo "### portal's certificate."
    echo
else
    # The certificate is issued by now, so a problem from here on is reported and
    # the script carries on to the settings key: running it again would request
    # another certificate.
    RENEWAL_SWITCHED=false
    renewal_not_switched() {
        echo "### The certificate for $NGINX_HOST was issued, but it is still set to renew with certbot's own web server,"
        echo "### which cannot work now that the portal holds port 80. Once the portal answers on port 80, run this to"
        echo "### renew through the portal instead:"
        echo "###   sudo $COMPOSE run --rm --entrypoint \"certbot reconfigure --cert-name $NGINX_HOST --webroot -w /var/www/certbot\" certbot"
        echo "### Running install.sh again would request another certificate."
    }

    if [ "$PORTAL_ANSWERED" = true ]; then
        echo "### Switching certificate renewal to the webroot method..."

        # certonly would issue a second certificate here, and Let's Encrypt allows only
        # 5 a week for the same domain. reconfigure saves the new method after a test
        # renewal against Let's Encrypt's staging server, whose certificates are not
        # kept and do not count toward that limit.
        if $COMPOSE run --rm \
            --entrypoint "\
              certbot reconfigure \
                --cert-name $NGINX_HOST \
                --webroot \
                -w /var/www/certbot" certbot; then
            RENEWAL_SWITCHED=true
        fi
    fi
    if [ "$RENEWAL_SWITCHED" != true ]; then
        renewal_not_switched
    fi
    echo
fi

echo "### The app key is: $APP_KEY";
echo "### Back this up somewhere in case you need it."
SETTINGS_KEY_COMMAND="/etc/my_init.d/99_init_laravel.sh && cd /var/www/html && setuser www-data php artisan sonar:settingskey"
if ! docker exec sonar-customerportal sh -c "$SETTINGS_KEY_COMMAND"; then
    echo "### The settings key could not be generated. Once the portal is running (sudo $COMPOSE ps), run:"
    echo "###   sudo docker exec sonar-customerportal sh -c \"$SETTINGS_KEY_COMMAND\""
    exit 1
fi
echo "### Navigate to https://$NGINX_HOST/settings and use the above settings key configure your portal."
if [ "$SKIP_CERTBOT" != true ] && [ "$RENEWAL_SWITCHED" != true ]; then
    echo "### Certificate renewal still needs the certbot reconfigure command shown above."
fi
