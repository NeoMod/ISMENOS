#!/usr/bin/env sh
set -eu

if [ ! -f .env ]; then
  echo "Copy .env.example to .env and set secrets before install." >&2
  exit 1
fi

docker compose build
docker compose up -d db
docker compose up -d

if [ "${1:-}" = "--migrate" ]; then
  docker compose run --rm app php spark migrate --all
else
  echo "Migrations not run. Run explicitly with:"
  echo "docker compose run --rm app php spark migrate --all"
fi
