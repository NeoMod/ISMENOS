#!/usr/bin/env bash
set -euo pipefail

require_env() {
  local name="$1"

  if [[ -z "${!name:-}" ]]; then
    echo "ISMENOS startup error: required environment variable '${name}' is missing or empty." >&2
    exit 1
  fi
}

require_any_env() {
  local first="$1"
  local second="$2"

  if [[ -z "${!first:-}" && -z "${!second:-}" ]]; then
    echo "ISMENOS startup error: set either '${first}' or '${second}'." >&2
    exit 1
  fi
}

is_true() {
  local value="${1:-false}"
  value="$(printf '%s' "${value}" | tr '[:upper:]' '[:lower:]')"
  [[ "${value}" == "1" || "${value}" == "true" || "${value}" == "yes" || "${value}" == "on" ]]
}

wait_for_database() {
  local attempts=0
  local max_attempts=30

  until php spark migrate:status >/dev/null 2>&1; do
    attempts=$((attempts + 1))

    if (( attempts >= max_attempts )); then
      echo "ISMENOS startup error: database not ready for AUTO_MIGRATE after ${max_attempts} attempts." >&2
      exit 1
    fi

    sleep 2
  done
}

should_validate_runtime=false

case "${1:-}" in
  apache2-foreground)
    should_validate_runtime=true
    ;;
esac

if [[ "${should_validate_runtime}" == "true" ]]; then
  require_env "CI_ENCRYPTION_KEY"
  require_env "MARIADB_PASSWORD"
  require_env "ISMENOS_ADMIN_USERNAME"
  require_any_env "ISMENOS_ADMIN_PASSWORD" "ISMENOS_ADMIN_PASSWORD_HASH"

  if [[ "${PUSH_NOTIFICATIONS_ENABLED:-false}" == "true" ]]; then
    require_env "PUSH_VAPID_SUBJECT"
    require_env "PUSH_VAPID_PUBLIC_KEY"
    require_env "PUSH_VAPID_PRIVATE_KEY"
  fi
fi

mkdir -p \
  /var/www/html/writable/cache \
  /var/www/html/writable/debugbar \
  /var/www/html/writable/logs \
  /var/www/html/writable/session \
  /var/www/html/writable/uploads

chown -R www-data:www-data /var/www/html/writable

if [[ "${should_validate_runtime}" == "true" ]] && is_true "${AUTO_MIGRATE:-false}"; then
  echo "AUTO_MIGRATE enabled; running migrations" >&2
  wait_for_database
  php spark migrate --all
fi

if [[ "${should_validate_runtime}" == "true" ]]; then
  # Sends due reminders and summaries at the start of every minute. Runs as the web server's user,
  # so the log files it creates stay writable for the app.
  (
    while true; do
      sleep "$((60 - $(date +%s) % 60))"
      timeout 300 runuser -u www-data -- php spark ismenos:notify >/dev/null \
        || echo "ISMENOS scheduler: ismenos:notify failed; see writable/logs." >&2
    done
  ) &
fi

exec "$@"
