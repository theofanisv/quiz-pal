#!/bin/sh
#
# Runs before every service of docker-compose.production.yml starts. The logs are a folder of
# the server and the rest are volumes made by hand. When www-data cannot write to one of them,
# every page that logs a line fails, so stop here with a clear message instead.

for directory in storage/app storage/framework/views storage/logs database/snapshots; do
    if [ ! -w "/var/www/html/$directory" ]; then
        echo "$directory is missing or not writable. It must belong to uid $(id -u) on the server." >&2
        exit 1
    fi
done
