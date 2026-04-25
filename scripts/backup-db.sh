#!/usr/bin/env sh
set -eu

STAMP="${1:-$(date +%Y%m%d-%H%M%S)}"
OUT_DIR="${BACKUP_DIR:-./backups}"
mkdir -p "$OUT_DIR"

docker compose exec -T db sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  > "$OUT_DIR/ismenos-$STAMP.sql"

printf '%s\n' "$OUT_DIR/ismenos-$STAMP.sql"
