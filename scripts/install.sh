#!/usr/bin/env sh
set -eu

docker compose build
docker compose up -d db
docker compose run --rm app php spark migrate --all
docker compose up -d
