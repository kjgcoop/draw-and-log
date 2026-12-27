#!/bin/sh
set -e

# The web server runs as www-data, but Docker creates a missing data folder as
# root. Only the web container starts as root, so only it can fix that.
if [ "$(id -u)" = 0 ]; then
    chown -R www-data:www-data /app/data
fi

exec "$@"
