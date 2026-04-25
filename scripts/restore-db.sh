#!/usr/bin/env sh
set -eu

if [ $# -ne 1 ]; then
  echo "Usage: scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql" >&2
  exit 1
fi

docker compose exec -T db mariadb \
  -u"${MARIADB_USER:-ismenos}" \
  -p"${MARIADB_PASSWORD:-change_me}" \
  "${MARIADB_DATABASE:-ismenos}" \
  < "$1"
