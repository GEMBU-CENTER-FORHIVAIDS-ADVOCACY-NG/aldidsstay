#!/usr/bin/env bash
# Pull a one-way snapshot of the ONLINE database into your local database.
#
# Safety: backs up the current local DB first, and requires typing PULL.
# Development only — this puts production guest data on your machine.
#
# Usage:
#   export ONLINE_HOST=user@your-server
#   export ONLINE_PATH=/var/www/aldidsstay   # default
#   ./scripts/db-pull-online.sh

set -euo pipefail

ONLINE_HOST="${ONLINE_HOST:?Set ONLINE_HOST, e.g. user@your-server}"
ONLINE_PATH="${ONLINE_PATH:-/var/www/aldidsstay}"

cd "$(dirname "$0")/.."

LOCAL_DB=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2- | tr -d '\r')
LOCAL_USER=$(grep -E '^DB_USERNAME=' .env | cut -d= -f2- | tr -d '\r')
LOCAL_PASS=$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '\r')
LOCAL_HOST=$(grep -E '^DB_HOST=' .env | cut -d= -f2- | tr -d '\r')
LOCAL_PORT=$(grep -E '^DB_PORT=' .env | cut -d= -f2- | tr -d '\r')

echo "This will REPLACE local database '${LOCAL_DB}' with the production dump from ${ONLINE_HOST}:${ONLINE_PATH}."
echo "Type PULL to continue:"
read -r CONFIRM
if [ "$CONFIRM" != "PULL" ]; then
  echo "Aborted."
  exit 1
fi

BACKUP="/tmp/opencode/local-backup-$(date +%Y%m%d%H%M%S).sql"
mkdir -p /tmp/opencode
echo "Backing up local database to ${BACKUP} ..."
mysqldump -h "$LOCAL_HOST" -P "$LOCAL_PORT" -u "$LOCAL_USER" -p"$LOCAL_PASS" "$LOCAL_DB" > "$BACKUP"

DUMP="/tmp/opencode/online-dump-$(date +%Y%m%d%H%M%S).sql"
echo "Dumping online database via SSH ..."
ssh "$ONLINE_HOST" "cd ${ONLINE_PATH} && DB=\$(grep -E '^DB_DATABASE=' .env | cut -d= -f2- | tr -d '\r') && DBUSER=\$(grep -E '^DB_USERNAME=' .env | cut -d= -f2- | tr -d '\r') && DBPASS=\$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '\r') && mysqldump -u\"\$DBUSER\" -p\"\$DBPASS\" \"\$DB\"" > "$DUMP"

echo "Restoring into local database '${LOCAL_DB}' ..."
mysql -h "$LOCAL_HOST" -P "$LOCAL_PORT" -u "$LOCAL_USER" -p"$LOCAL_PASS" -e "DROP DATABASE IF EXISTS \`${LOCAL_DB}\`; CREATE DATABASE \`${LOCAL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -h "$LOCAL_HOST" -P "$LOCAL_PORT" -u "$LOCAL_USER" -p"$LOCAL_PASS" "$LOCAL_DB" < "$DUMP"

echo "Done. Local backup kept at ${BACKUP}"
echo "Tip: run 'php artisan migrate' locally in case the online copy is ahead/behind on migrations."
