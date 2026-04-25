#!/usr/bin/env sh
set -eu

if [ $# -ne 1 ]; then
  echo "Usage: scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql" >&2
  exit 1
fi

docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  < "$1"
