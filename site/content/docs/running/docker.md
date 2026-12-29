---
title: Installing with Docker
weight: 1
description: Two containers behind Caddy.
---

You need Docker Compose 2.24.4 or later, and something in front to provide HTTPS. These
steps assume Caddy.

## 1. Get the code

```sh
git clone https://github.com/kjgcoop/draw-and-log.git
cd draw-and-log
cp .env.example .env
docker compose build
```

## 2. Fill in `.env`

Make a password. This prints a line to paste into `.env`:

```sh
docker compose run --rm --no-deps draw-and-log php bin/hash-password.php
```

Keep the single quotes around it, because Docker would otherwise change its `$` signs.

Then set `APP_URL`, `SEND_AT`, `TIMEZONE` and `NTFY_TOPIC`. [Settings](settings.md) has
the details.

## 3. Connect it to Caddy

**If Caddy runs in Docker**, put both on the same network. Copy
`compose.override.example.yaml` to `compose.override.yaml`, and change the network name
in it. Then add this to your Caddyfile:

```caddyfile
draw.example.com {
    reverse_proxy draw-and-log:80
}
```

**If Caddy runs directly on the machine**, you only need the Caddyfile:

```caddyfile
draw.example.com {
    reverse_proxy localhost:8090
}
```

If port 8090 is taken, set `HTTP_PORT` in `.env`.

## 4. Start it

```sh
docker compose up -d
```

Then reload Caddy. Two containers start: `draw-and-log` serves the pages, and
`scheduler` sends the daily prompt.

## 5. Connect your phone

In the ntfy app, subscribe to the topic you set as `NTFY_TOPIC`. If you use your own
ntfy server, choose that server too. Then send a test:

```sh
docker compose exec scheduler php bin/test-notification.php
```

Log in at your `APP_URL`, add some prompts, and get the first one without waiting:

```sh
docker compose exec scheduler php bin/send-daily.php --now
```

Try the buttons while you're there. If something doesn't work, see
[Troubleshooting](troubleshooting.md).

> Run scripts in the `scheduler` container, as above. In `draw-and-log` they'd run as
> root, and could leave files that the app can't write to.
