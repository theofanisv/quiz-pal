#!/usr/bin/env bash
#
# Brings the database up to the code of the running containers. Run it by hand in the `web`
# container right after a deployment, or after a database was imported:
#
#     quizpal-release
#
# No container runs it when it starts. The steps are those of
# resources/scripts/bash/update.sh without git, Composer, the caches and the Reverb restart:
# the image holds the code, web builds the caches when it starts, and a deployment replaces
# Reverb. When a step fails after the snapshot, it prints how to go back.
#
# Environment overrides:
#   SNAPSHOT_KEEP  Database snapshots to keep in database/snapshots (default: 10)

set -Eeuo pipefail

cd /var/www/html

snapshot_name=update-$(date +'%Y-%m-%d_%H-%M-%S')
snapshot_taken=

step() {
    echo
    echo "==> $*"
}

print_rollback() {
    [ -n "$snapshot_taken" ] || return 0
    echo >&2
    echo "The database snapshot $snapshot_name was taken before the changes. To go back:" >&2
    echo "    1. Deploy the previous commit." >&2
    echo "    2. In the web container: php artisan snapshot:load $snapshot_name --force" >&2
}

# shellcheck disable=SC2154
trap 'status=$?; echo; echo "Release FAILED (exit $status) while running: $BASH_COMMAND" >&2; print_rollback' ERR

if [ "$(id -u)" -eq 0 ]; then
    echo "Do not run this as root: the files it writes would not be www-data's." >&2
    exit 1
fi

step "Taking a database snapshot ($snapshot_name)"
php artisan snapshot:create "$snapshot_name" --compress --no-interaction
snapshot_taken=1
php artisan snapshot:cleanup --keep="${SNAPSHOT_KEEP:-10}" --no-interaction

step "Migrating the database"
php artisan migrate --force --no-interaction

step "Seeding the question bank"
php artisan db:seed --class=QuestionSeeder --force --no-interaction

step "Running one-time operations"
# --sync: there is no queue worker, and a queued operation would be marked as processed without running.
php artisan operations:process --sync --no-interaction

step "Release complete"
