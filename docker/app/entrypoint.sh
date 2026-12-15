#!/bin/sh
set -e
# Local convenience only: generate an APP_KEY on first start and keep it in the storage volume.
# In production APP_KEY is set in the server's .env (see DEPLOYMENT.md, section 3).
if [ -z "$APP_KEY" ]; then
  KEYFILE=/var/www/html/storage/app/.app_key
  [ -f "$KEYFILE" ] || echo "base64:$(head -c 32 /dev/urandom | base64)" > "$KEYFILE"
  APP_KEY=$(cat "$KEYFILE")
  export APP_KEY
fi
mkdir -p storage/framework/cache storage/framework/views storage/framework/sessions storage/spool storage/logs
exec "$@"
