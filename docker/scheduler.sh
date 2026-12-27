#!/bin/sh
# Stands in for cron. send-daily.php decides whether there's anything to do.

# Give the web container a moment to sort out the data folder on first run.
sleep 10

while true; do
    php /app/bin/send-daily.php || true
    sleep 300
done
