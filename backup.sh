#!/usr/bin/env bash
# Back up this portal instance: .env, certificates, branding and the settings database volume.
# Usage: sudo ./backup.sh            -> /opt/sonar/backups/<instance>/<instance>-<timestamp>.tgz
# Env:   BACKUP_DIR (default /opt/sonar/backups), KEEP_DAYS (default 14)
# The app container is paused for the few seconds the database copy takes.
# Restore steps are in MULTI_INSTANCE.md.

set -euo pipefail
cd "$(dirname "$0")"
die() { echo "ERROR: $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || die "Run as root: sudo ./backup.sh"
[[ -f .env ]] || die "No .env here; this clone is not installed."
INSTANCE=$(grep -m1 '^INSTANCE=' .env | cut -d= -f2- | tr -d "'")
PROJECT=$(grep -m1 '^COMPOSE_PROJECT_NAME=' .env | cut -d= -f2- | tr -d "'")
CONTAINER=sonar-portal-$INSTANCE
VOLUME=${PROJECT}_storage
docker volume inspect "$VOLUME" >/dev/null 2>&1 || die "Volume $VOLUME not found."

DEST=${BACKUP_DIR:-/opt/sonar/backups}/$INSTANCE
install -d -m 700 "$DEST"
OUT=$DEST/$INSTANCE-$(date +%Y%m%d-%H%M%S).tgz
WORK=$(mktemp -d); trap 'rm -rf "$WORK"' EXIT

PAUSED=0
if [[ $(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null) == true ]]; then
  docker pause "$CONTAINER" >/dev/null && PAUSED=1
fi
set +e
docker run --rm -v "$VOLUME:/s:ro" -v "$WORK:/out" redis:7.4-alpine tar czf /out/storage.tgz -C /s .
RC=$?
set -e
[[ $PAUSED -eq 1 ]] && docker unpause "$CONTAINER" >/dev/null
[[ $RC -eq 0 ]] || die "Copying volume $VOLUME failed."

cp .env "$WORK/env"
tar czf "$WORK/files.tgz" data/certbot/conf branding
echo "instance=$INSTANCE commit=$(git rev-parse --short HEAD) created=$(date -Is) host=$(hostname)" > "$WORK/manifest.txt"
umask 077
tar czf "$OUT" -C "$WORK" .
echo "Backup written: $OUT ($(du -h "$OUT" | cut -f1))"

find "$DEST" -name "$INSTANCE-*.tgz" -mtime "+${KEEP_DAYS:-14}" -delete
