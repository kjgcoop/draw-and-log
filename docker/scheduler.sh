#!/bin/sh
# Stands in for cron. send-daily.php decides whether there's anything to do.

# Give the web container a moment to sort out the data folder on first run.
sleep 10

while true; do
    # Shown by "docker compose up" and kept in logs/, with the time added.
    php /app/bin/send-daily.php 2>&1 | while IFS= read -r line; do
        echo "$(date -u '+%F %T UTC') $line" | tee -a /app/logs/scheduler.log
    done
    sleep 300
done
