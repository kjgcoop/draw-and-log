---
title: Settings
weight: 3
description: Everything in .env, changing your password, and testing notifications.
---

Settings live in `.env`. After changing it with Docker, run `docker compose up -d`.
`docker compose restart` isn't enough, because it keeps the old settings. Without Docker,
changes take effect immediately.

| Setting | What it does |
|---|---|
| `APP_URL` | The app's address, without a slash at the end. Notification buttons and pictures use it. |
| `SEND_AT` | When the prompt goes out, like `09:00`. It's a 24-hour clock with a leading zero. |
| `TIMEZONE` | A name like `America/Los_Angeles`. |
| `TESTING` | `1` sends a prompt every five minutes. See [below](#testing). |
| `PASSWORD_HASH` | Your password, hashed. See [below](#changing-your-password). |
| `NTFY_URL` | The ntfy server: `https://ntfy.sh`, or your own. |
| `NTFY_TOPIC` | The topic to send to. On the public server, anyone who knows its name can read it, so make it long and random. |
| `NTFY_TOKEN` | An access token, if your ntfy server needs one. |

These are optional:

| Setting | Default | What it does |
|---|---|---|
| `IMAGE_KEEP_SIDE` | `3840` | Prompt and reference pictures are scaled down to this many pixels on their longest side. Your drawings never are. |
| `IMAGE_MAX_SIDE` | `1600` | The size of the copy shown on screen and in notifications. |
| `IMAGE_MAX_MEGAPIXELS` | `60` | Bigger pictures than this aren't scaled. Prompts and references are refused, and drawings are kept without a preview. Scaling takes about 5 MB of memory per megapixel. |
| `IMAGE_LINK_DAYS` | `2` | How long your phone has to fetch a prompt's picture. |
| `HTTP_PORT` | `8090` | Docker only: the port that Caddy forwards to. |
| `DATA_DIR` | `data/` | Where everything is stored. Ignored in Docker. Never put it inside `public/`. |

## Changing your password

Make a new hash:

```sh
docker compose run --rm --no-deps draw-and-log php bin/hash-password.php
```

Without Docker, that's `php bin/hash-password.php`.

Replace the `PASSWORD_HASH` line in `.env` with the one it prints, keeping the single
quotes. Then, with Docker, run `docker compose up -d`.

This logs you out everywhere. It's also how to get back in if you've forgotten your
password.

## Testing

With `TESTING=1`, a prompt goes out every five minutes, whatever `SEND_AT` says. The
first one each day is that day's official prompt. The rest arrive as "Test prompt (not
logged)", without buttons, and leave no trace.

**Set it back to `0` afterwards.** Otherwise each day's official prompt goes out just
after midnight.

You can also send one notification at a time. With Docker, put
`docker compose exec scheduler` in front of these. Without it, use
`sudo -u www-data`.

| Command | What it sends |
|---|---|
| `php bin/test-notification.php` | A short message, to check that ntfy works |
| `php bin/test-notification.php --picture` | The same, with your newest picture prompt |
| `php bin/send-daily.php --now` | Today's prompt, without waiting for `SEND_AT` |
| `php bin/send-daily.php --resend` | Today's prompt again, with working buttons |
