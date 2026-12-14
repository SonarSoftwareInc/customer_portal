#!/usr/bin/env bash
# Update this portal instance to the latest commit of its branch in the fork, then rebuild.
# Usage: sudo ./update.sh          (shows what will change and asks first)
#        sudo YES=1 ./update.sh
# Also refreshes the redis and certbot images. Takes the portal down for about a minute.

set -euo pipefail
cd "$(dirname "$0")"
die() { echo "ERROR: $*" >&2; exit 1; }
info() { echo "==> $*"; }

[[ ${EUID} -eq 0 ]] || die "Run as root: sudo ./update.sh"
[[ -f .env ]] || die "No .env here; this clone is not installed. Run ./install.sh first."
INSTANCE=$(grep -m1 '^INSTANCE=' .env | cut -d= -f2- | tr -d "'")
CONTAINER=sonar-portal-$INSTANCE
[[ -z $(git status --porcelain --untracked-files=no) ]] \
  || die "This clone has local changes to tracked files (git status). Commit them to the fork or discard them first."

BRANCH=$(git rev-parse --abbrev-ref HEAD)
info "Fetching origin/$BRANCH"
git fetch -q origin "$BRANCH"
if [[ $(git rev-parse HEAD) == $(git rev-parse "origin/$BRANCH") ]]; then
  info "Code is already current ($(git rev-parse --short HEAD)). Refreshing images only."
else
  echo "Incoming commits:"
  git log --oneline "HEAD..origin/$BRANCH"
fi
if [[ ${YES:-0} != 1 ]]; then
  read -rp "Update instance '$INSTANCE' now? [y/N] " a; [[ $a =~ ^[Yy]$ ]] || die "Cancelled."
fi

PREV=$(git rev-parse --short HEAD)
git merge --ff-only -q "origin/$BRANCH"
info "Rebuilding dn-customerportal:$INSTANCE ($PREV -> $(git rev-parse --short HEAD))"
docker compose build --pull app
docker compose pull -q redis certbot
docker compose up -d
docker image prune -f >/dev/null
info "Done. Roll back with: git reset --hard $PREV && sudo YES=1 ./update.sh   (then git pull later)"
docker ps --filter "name=$CONTAINER" --format '{{.Names}}: {{.Status}}'
