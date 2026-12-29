---
title: Backups
weight: 5
description: What to back up, restoring it, and moving to another server.
---

Everything you've made is in `data/`:

| | |
|---|---|
| `draw-and-log.sqlite` | Prompts, entries, notes and dates |
| `images/` | Pictures |
| `images/originals/` | Your drawings, exactly as uploaded |
| `images/screen/`, `images/thumbs/` | Smaller copies. You can leave these out, because the app makes them again. |

Back up `.env` too. It has your password hash and ntfy topic, so keep it somewhere private.

Original photos can include where they were taken, so treat the backup as private too.

## Making one

Run this from the project folder. Stopping the app first means that the database can't
change halfway through:

```sh
docker compose stop
sudo tar czf ~/draw-and-log-$(date +%F).tar.gz data .env
docker compose start
```

It needs `sudo` because `data/` belongs to the web server's user. Without Docker, stop your
web server and cron instead, or pick a quiet moment well away from `SEND_AT`.

To check what's in it:

```sh
tar tzf ~/draw-and-log-2026-12-28.tar.gz | head
```

Keep a copy on another machine. A backup on the same disk won't help if the disk fails.

## Restoring

From the project folder, with your backup's name:

```sh
docker compose down
sudo mv data data-old
sudo tar xzf ~/draw-and-log-2026-12-28.tar.gz data
docker compose up -d
```

This leaves your `.env` alone. To restore that too, add `.env` after `data` in the `tar`
command.

Open the app and check that your drawings are there. Once you're sure, delete `data-old`.

Without Docker, stop the web server and cron, run the middle two lines, and make sure that
`data/` still belongs to the web server's user:

```sh
sudo chown -R www-data data
```

A backup from an older version works with a newer one: the app updates the database when it
starts. The other way round doesn't work.

## Moving to another server

1. Make a backup, and leave the app stopped on the old server so that you don't get two
   prompts a day.
2. On the new server, get the code and run `docker compose build`.
3. Extract the backup there, including `.env`:

   ```sh
   sudo tar xzf ~/draw-and-log-2026-12-28.tar.gz data .env
   ```

4. If the address is changing, update `APP_URL`.
5. Connect it to Caddy, as in [Installing with Docker](docker.md#3-connect-it-to-caddy), and
   run `docker compose up -d`.
