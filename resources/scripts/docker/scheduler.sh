#!/usr/bin/env bash
#
# The `scheduler` service of docker-compose.production.yml. It runs the scheduled commands only
# with WORKERS_ENABLED=true. Until then it sleeps, so that a copy of the site can be tried
# while the real one still does this work on another server.
#
#     quizpal-scheduler           what the service runs
#     quizpal-scheduler health    its health check

set -euo pipefail

if [ "${WORKERS_ENABLED:-false}" != true ]; then
    [ "${1:-}" != health ] || exit 0
    echo "Asleep: WORKERS_ENABLED is not \"true\", so no scheduled command runs."
    exec sleep infinity
fi

if [ "${1:-}" = health ]; then
    exec healthcheck-schedule
fi

exec php /var/www/html/artisan schedule:work
