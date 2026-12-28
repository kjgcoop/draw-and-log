#!/bin/sh
set -e

# The web server runs as www-data, but Docker creates a missing data folder as
# root. Only the web container starts as root, so only it can fix that.
if [ "$(id -u)" = 0 ]; then
    chown -R www-data:www-data /app/data

    # Apache opens its own logs as root, but the scheduler runs as www-data. It
    # only gets its own file, because Apache advises against letting www-data
    # write to the whole log folder.
    touch /app/logs/scheduler.log
    chown www-data:www-data /app/logs/scheduler.log
fi

exec "$@"
