#!/usr/bin/env bash
# Activates one release on a plain Linux server (no Docker). Run by the deploy pipeline as
# the deploy user:  bash deploy.sh <git-sha>
#
# Layout (created once by deploy/linux/SERVER_SETUP.md):
#   /srv/fis-draw/incoming/            uploaded release-<sha>.tar.gz
#   /srv/fis-draw/releases/<sha>/      unpacked releases, the last 5 are kept
#   /srv/fis-draw/shared/.env          configuration and secrets, never in Git
#   /srv/fis-draw/shared/storage/      Laravel storage: signing key, offline exports, logs
#   /srv/fis-draw/current -> releases/<sha>   what nginx and the services run
#
# The switch is one atomic symlink rename. If the health check fails afterwards, the
# previous release is put back. Migrations are expand-then-contract only, so the previous
# release always works with the new schema.
set -euo pipefail

SHA="${1:?usage: deploy.sh <git-sha>}"
ROOT=/srv/fis-draw
REL="$ROOT/releases/$SHA"
TARBALL="$ROOT/incoming/release-$SHA.tar.gz"
PHP=${PHP:-php8.4}
KEEP=5

log() { echo "[deploy $SHA] $*"; }

[ -f "$TARBALL" ] || { log "missing $TARBALL"; exit 1; }
PREVIOUS=$(readlink -f "$ROOT/current" 2>/dev/null || true)

log "unpacking"
rm -rf "$REL" && mkdir -p "$REL"
tar -xzf "$TARBALL" -C "$REL"

log "linking shared configuration and storage"
ln -sfn "$ROOT/shared/.env" "$REL/api/.env"
rm -rf "$REL/api/storage"
ln -sfn "$ROOT/shared/storage" "$REL/api/storage"
mkdir -p "$ROOT/shared/storage/"{app/keys,framework/{cache,sessions,views},logs}

cd "$REL/api"
log "caching configuration and routes"
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache

log "migrating"
$PHP artisan migrate --force

log "switching current -> $SHA"
ln -sfn "$REL" "$ROOT/current.next"
mv -Tf "$ROOT/current.next" "$ROOT/current"

log "reloading PHP-FPM and restarting the worker and scheduler"
sudo /usr/bin/systemctl reload "$PHP-fpm"
sudo /usr/bin/systemctl restart fis-draw-worker fis-draw-scheduler

log "health check"
ok=0
for _ in $(seq 1 15); do
  if curl -fsS -o /dev/null http://127.0.0.1/health/ready; then ok=1; break; fi
  sleep 2
done
if [ "$ok" != 1 ]; then
  log "health check failed"
  if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ]; then
    log "rolling back to $(basename "$PREVIOUS")"
    ln -sfn "$PREVIOUS" "$ROOT/current.next" && mv -Tf "$ROOT/current.next" "$ROOT/current"
    sudo /usr/bin/systemctl reload "$PHP-fpm"
    sudo /usr/bin/systemctl restart fis-draw-worker fis-draw-scheduler
  fi
  exit 1
fi

log "cleaning up (keeping $KEEP releases)"
rm -f "$TARBALL"
ls -1dt "$ROOT"/releases/* | tail -n +$((KEEP + 1)) | xargs -r rm -rf
log "done"
