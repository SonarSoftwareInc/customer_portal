#!/usr/bin/env bash
# Install one Sonar Customer Portal instance from this clone (Declaration Networks fork).
#
# Each clone of the repo is one instance. Several instances can run on one host as long as each
# has its own private IP (BIND_IP) with its own public IP and DNS name pointing at it.
#
# Interactive:      sudo ./install.sh
# Non-interactive:  sudo INSTANCE=nb BIND_IP=10.0.1.11 NGINX_HOST=portal.example.com \
#                        API_USERNAME=portal-api SONAR_URL=https://x.sonar.software \
#                        EMAIL_ADDRESS=admin@example.com ./install.sh      (password is still asked)
# Options (environment): STAGING=1  use Let's Encrypt staging (untrusted test certificate)
#                        YES=1      skip the confirmation prompt
#
# Requires Ubuntu 22.04 or newer. Installs Docker Engine + Compose plugin if missing.

set -euo pipefail
cd "$(dirname "$0")"
REPO_DIR=$(pwd)

die()  { echo "ERROR: $*" >&2; exit 1; }
warn() { echo "WARNING: $*" >&2; }
info() { echo "==> $*"; }

[[ ${EUID} -eq 0 ]] || die "Run as root: sudo ./install.sh"
[[ ! -f .env ]] || die ".env already exists, so this clone is already installed. Use ./update.sh to update it. To start over, see MULTI_INSTANCE.md (Removing an instance)."

# --- prerequisites -----------------------------------------------------------------------------
install_docker() {
  info "Installing Docker Engine and the Compose plugin from Docker's apt repository"
  . /etc/os-release
  apt-get update -q
  apt-get install -y -q ca-certificates curl
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  cat > /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: ${UBUNTU_CODENAME:-$VERSION_CODENAME}
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF
  apt-get update -q
  apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
  systemctl enable --now docker
}
command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1 || install_docker
for t in dig curl ss ip openssl; do
  command -v "$t" >/dev/null 2>&1 || { apt-get install -y -q dnsutils curl iproute2 openssl >/dev/null; break; }
done

# --- settings ----------------------------------------------------------------------------------
ask() { # ask VAR "Prompt" [default]
  local var=$1 prompt=$2 def=${3:-} val
  val=${!var:-}
  if [[ -z $val ]]; then
    read -rep "$prompt${def:+ [$def]}: " val
    val=${val:-$def}
  fi
  printf -v "$var" '%s' "$val"
}

echo "Private IPs on this host: $(ip -4 -o addr show | awk '$2 != "lo" && $2 !~ /^(docker|br-|veth)/ {print $4}' | cut -d/ -f1 | xargs)"
ask INSTANCE      "Instance id (short, lowercase, e.g. nb)"
ask BIND_IP       "Private IP for this instance (ports 80 and 443)"
ask NGINX_HOST    "Portal domain name (e.g. portal.example.com)"
ask API_USERNAME  "Sonar API username"
ask SONAR_URL     "Sonar instance URL (e.g. https://example.sonar.software)"
ask EMAIL_ADDRESS "Email for Let's Encrypt notices"
if [[ -z ${API_PASSWORD:-} ]]; then
  read -rsp "Sonar API password (not shown): " API_PASSWORD; echo
fi
while [[ $SONAR_URL == */ ]]; do SONAR_URL=${SONAR_URL%/}; done

[[ $INSTANCE =~ ^[a-z0-9][a-z0-9-]{0,19}$ ]] || die "Instance id must be 1-20 characters: lowercase letters, digits, hyphens."
[[ $BIND_IP =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || die "'$BIND_IP' is not an IPv4 address."
[[ $NGINX_HOST =~ ^[A-Za-z0-9.-]+$ ]] || die "'$NGINX_HOST' is not a valid domain name."
[[ $SONAR_URL =~ ^https:// ]] || die "The Sonar URL must start with https://"
[[ -n $API_PASSWORD ]] || die "The API password is empty."
[[ $API_PASSWORD != *'^'* && $API_PASSWORD != *\\* ]] || die "The API password cannot contain ^ or \\ (known portal issue)."
for v in INSTANCE NGINX_HOST API_USERNAME API_PASSWORD SONAR_URL EMAIL_ADDRESS; do
  [[ ${!v} != *"'"* ]] || die "$v cannot contain a single quote (')."
done

# --- safety checks -----------------------------------------------------------------------------
CONTAINER=sonar-portal-$INSTANCE
docker inspect "$CONTAINER" >/dev/null 2>&1 && die "A container named $CONTAINER already exists (instance '$INSTANCE' is taken)."
ip -4 -o addr show | awk '{print $4}' | cut -d/ -f1 | grep -qxF "$BIND_IP" \
  || die "$BIND_IP is not configured on this host. Add it in Azure (NIC IP configuration) and in netplan first."
for port in 80 443; do
  if ss -ltnH "( sport = :$port )" | awk '{print $4}' | grep -qE "^(${BIND_IP//./\\.}|0\.0\.0\.0|\*|\[::\]):$port\$"; then
    die "Something already listens on $BIND_IP:$port (or on all addresses). Check: ss -ltnp | grep ':$port '"
  fi
done

info "Checking public DNS for $NGINX_HOST"
DNS_A=$(dig +short A "$NGINX_HOST" @1.1.1.1 | grep -E '^[0-9.]+$' || true)
DNS_AAAA=$(dig +short AAAA "$NGINX_HOST" @1.1.1.1 | grep ':' || true)
echo "    A    : ${DNS_A:-<none>}"
echo "    AAAA : ${DNS_AAAA:-<none>}"
[[ -n $DNS_A ]] || die "$NGINX_HOST has no A record. Create it first."
[[ -z $DNS_AAAA ]] || die "$NGINX_HOST has an AAAA (IPv6) record. Remove it; Let's Encrypt would try IPv6 and fail."
echo "    Make sure the A record is the public IP attached to $BIND_IP in Azure."

cat <<EOF

About to install instance '$INSTANCE':
  folder       : $REPO_DIR  (git $(git rev-parse --short HEAD 2>/dev/null || echo '?'))
  domain       : $NGINX_HOST
  bind IP      : $BIND_IP (ports 80, 443)
  container    : $CONTAINER   image: dn-customerportal:$INSTANCE
  Sonar        : $SONAR_URL as $API_USERNAME
  certificate  : $([[ ${STAGING:-0} == 1 ]] && echo "Let's Encrypt STAGING (test)" || echo "Let's Encrypt production")
EOF
if [[ ${YES:-0} != 1 ]]; then
  read -rp "Continue? [y/N] " a; [[ $a =~ ^[Yy]$ ]] || die "Cancelled."
fi

# --- write configuration -----------------------------------------------------------------------
# Single-quoted values are read literally by Docker Compose (no $ expansion, no # comments).
q() { printf "%s='%s'\n" "$1" "$2"; }
umask 077
{
  q COMPOSE_PROJECT_NAME "portal-$INSTANCE"
  q INSTANCE "$INSTANCE"
  q BIND_IP "$BIND_IP"
  q APP_KEY "base64:$(head -c32 /dev/urandom | base64)"
  q NGINX_HOST "$NGINX_HOST"
  q API_USERNAME "$API_USERNAME"
  q API_PASSWORD "$API_PASSWORD"
  q SONAR_URL "$SONAR_URL"
  q EMAIL_ADDRESS "$EMAIL_ADDRESS"
} > .env
chmod 600 .env
unset API_PASSWORD
umask 022

mkdir -p data/certbot/conf data/certbot/www branding/fcclabels
[[ -f branding/logo.png ]]  || cp public/assets/img/logo.png  branding/logo.png
[[ -f branding/cover.png ]] || cp public/assets/img/cover.png branding/cover.png

# --- build and certificates --------------------------------------------------------------------
info "Building the portal image from this clone (first build takes several minutes)"
docker compose build --pull app
docker compose pull -q redis certbot

info "Requesting the certificate (certbot standalone on $BIND_IP:80)"
CB=(certonly --standalone --non-interactive --agree-tos --email "$EMAIL_ADDRESS" -d "$NGINX_HOST" --rsa-key-size 4096)
[[ ${STAGING:-0} == 1 ]] && CB+=(--test-cert)
docker run --rm -p "$BIND_IP:80:80" \
  -v "$REPO_DIR/data/certbot/conf:/etc/letsencrypt" \
  -v "$REPO_DIR/data/certbot/www:/var/www/certbot" \
  certbot/certbot "${CB[@]}" \
  || die "Certificate request failed. Check the A record, the NSG rule for port 80 to $BIND_IP, and that the public IP is attached to $BIND_IP. Then: rm .env && sudo ./install.sh"

# --- start -------------------------------------------------------------------------------------
info "Starting the portal"
docker compose up -d
for _ in $(seq 1 120); do
  [[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" == true ]] && break
  sleep 1
done
for _ in $(seq 1 "${HTTPS_WAIT_TRIES:-90}"); do
  curl -sk --noproxy '*' -o /dev/null --max-time 5 --resolve "$NGINX_HOST:443:$BIND_IP" "https://$NGINX_HOST/" && break
  sleep 2
done

info "Switching certificate renewal to webroot (served by the running portal)"
docker compose run --rm --entrypoint certbot certbot \
  reconfigure --cert-name "$NGINX_HOST" --webroot -w /var/www/certbot --non-interactive \
  || warn "Could not switch renewal to webroot. Retry later with: docker compose run --rm --entrypoint certbot certbot reconfigure --cert-name $NGINX_HOST --webroot -w /var/www/certbot --non-interactive"

info "Generating the settings key"
docker exec "$CONTAINER" sh -c "/etc/my_init.d/99_init_laravel.sh && cd /var/www/html && setuser www-data php artisan sonar:settingskey"

cat <<EOF

Instance '$INSTANCE' is running.
  1. Save in your password manager under $NGINX_HOST:  $(grep '^APP_KEY=' .env)
  2. Open https://$NGINX_HOST/settings and paste the settings key printed above.
  3. Replace branding/logo.png and branding/cover.png, then: docker compose restart app
EOF
