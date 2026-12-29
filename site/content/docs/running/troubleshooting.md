---
title: Troubleshooting
weight: 6
description: Common problems, and where the logs are.
---

## Notifications

**Nothing arrives.** Send a test, and read what it says:

```sh
docker compose exec scheduler php bin/test-notification.php
```

If that arrives but your prompt didn't, look in `logs/scheduler.log`. You may also have no
prompts in rotation.

**They arrive late.** In the ntfy app, turn on "instant delivery" for the topic.

**The picture is missing.** Your phone has to be able to reach `APP_URL`, and has
`IMAGE_LINK_DAYS` to fetch it. The ntfy app may also skip large files: see "Download
attachments" in its settings.

**Sleep fails.** Your phone has to be able to reach `APP_URL`. The button also stops working
once a newer prompt has gone out.

## Pictures

**"The browser couldn't send this."** The request never reached the server, so its logs won't
help. Open the browser's developer tools with F12 and try again with the Network tab open. If
an ad blocker is stopping it, allow the app's address.

**A picture has too many megapixels, or a drawing says "Too big to preview".** Raise
`IMAGE_MAX_MEGAPIXELS` in [`.env`](settings.md). Drawings that are already uploaded get their
preview the next time you look at them.

**"Larger than the server allows."** The file is over PHP's upload limit. With Docker, it's in
`docker/php.ini`, and you need to rebuild after changing it. Without Docker, see
[Installing without Docker](without-docker.md#4-set-up-the-site).

## Logging in

**Too many wrong passwords.** Wait 15 minutes.

**You've forgotten your password.** [Set a new one](settings.md#changing-your-password).

## Logs

With Docker, look in `logs/`. Times are in UTC.

| | |
|---|---|
| `access.log` | Every request |
| `error.log` | Errors from Apache and PHP |
| `scheduler.log` | Prompts sent, and any that couldn't be |

The same messages appear in `docker compose logs -f`, but Docker forgets those when the
containers are removed or replaced. Without Docker, look in your web server's own logs.

The files are never trimmed. If you use `logrotate`, it needs `copytruncate`. Otherwise the
app keeps writing to the old, renamed file:

```
/path/to/draw-and-log/logs/*.log {
    su root root
    weekly
    rotate 8
    compress
    missingok
    notifempty
    copytruncate
}
```
