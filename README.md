# draw-and-log

Sends one drawing prompt a day to your phone, from a list you curate, and logs
what you drew, with photos and the references you used. Prompts can be words, a
picture, or both.

Plain PHP and SQLite. Notifications go through [ntfy](https://ntfy.sh), so
there's no Android code. See [docs/DESIGN.md](docs/DESIGN.md) for how it
behaves, why, and what's planned.

There are two ways to run it: [with Docker](#running-with-docker), or
[directly on a web server](#requirements).

## Running with Docker

You need Docker Compose 2.24.4 or later, and something in front to provide HTTPS. These
steps assume Caddy.

1. **Get the code and configure it.** Keep the single quotes around
   `PASSWORD_HASH`, because Docker would otherwise change its `$` signs.

   ```sh
   git clone https://github.com/kjgcoop/draw-and-log.git
   cd draw-and-log
   cp .env.example .env
   docker compose build
   docker compose run --rm --no-deps draw-and-log php bin/hash-password.php   # paste into .env
   ```

2. **Connect it to Caddy.**

   - **If Caddy runs in Docker**, put both on the same network: copy
     `compose.override.example.yaml` to `compose.override.yaml` and change the
     network name in it. Then add this to your Caddyfile:

     ```caddyfile
     draw.example.com {
         reverse_proxy draw-and-log:80
     }
     ```

   - **If Caddy runs directly on the machine**, there's nothing to copy. The
     Caddyfile needs this instead:

     ```caddyfile
     draw.example.com {
         reverse_proxy localhost:8090
     }
     ```

     If 8090 is taken, set `HTTP_PORT` in `.env`.

3. **Start it**, then reload Caddy.

   ```sh
   docker compose up -d
   ```

   Two containers start: `draw-and-log` serves the pages, and `scheduler` takes
   the place of cron.

4. **Subscribe on your phone.** In the ntfy app, add the topic from `.env`.
   Add some prompts at `/prompts.php`, and check that they arrive:

   ```sh
   docker compose exec scheduler php bin/test-notification.php
   docker compose exec scheduler php bin/send-daily.php --now
   ```

   Run scripts in `scheduler`, as above. In `draw-and-log` they'd run as root,
   and could leave files that the app can't write to.

After changing `.env`, run `docker compose up -d` again. `restart` isn't enough,
because it keeps the old settings.

To update, back up `data/` and then run `git pull && docker compose up -d --build`

To see what's happening: `docker compose logs -f`. That forgets everything when
the containers are removed or replaced, so the same messages are kept in `logs/`:

- `access.log`: every request
- `error.log`: Apache's and PHP's errors
- `scheduler.log`: prompts sent, and any that couldn't be

They grow slowly but are never trimmed. If you use `logrotate`, it needs
`copytruncate`. Otherwise the app keeps writing to the old, renamed file:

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

## Requirements

For running it directly on a web server, without Docker:

- PHP 8.3 or later, with the curl, fileinfo, gd, mbstring and pdo_sqlite
  extensions (exif is optional: it turns sideways phone photos upright)
- Composer
- A web server with HTTPS that your phone can reach
- cron
- The ntfy app on your phone

## Setup

1. **Get the code**, somewhere outside your existing web roots:

   ```sh
   git clone https://github.com/kjgcoop/draw-and-log.git
   cd draw-and-log
   composer install --no-dev
   ```

2. **Configure it.** The comments in the file explain each setting.

   ```sh
   cp .env.example .env
   php bin/hash-password.php      # paste the output into .env
   ```

3. **Let the web server's user write to `data/`** and read `.env`. On Debian
   and Ubuntu that user is `www-data`:

   ```sh
   sudo chown -R www-data data
   sudo chgrp www-data .env && chmod 640 .env
   ```

4. **Point a site at `public/`**, not at the project folder. Anything else
   would expose `.env` and your data. For Apache:

   ```apache
   DocumentRoot /path/to/draw-and-log/public
   <Directory /path/to/draw-and-log/public>
       Require all granted
       DirectoryIndex index.php
   </Directory>
   ```

   To upload photos straight from a phone, PHP's `upload_max_filesize` and
   `post_max_size` need raising from their defaults (2M and 8M). Your drawings
   are kept at full size, so this is the only limit on them: the Docker setup
   uses 256M and 260M. The upload forms show the limit that's in effect. Change
   the `php.ini` your web server uses, which isn't the command line's.

5. **Subscribe on your phone.** In the ntfy app, add the topic from `.env`.
   Then check that it arrives:

   ```sh
   sudo -u www-data php bin/test-notification.php
   ```

6. **Add some prompts** at `/prompts.php`. If you add a picture, see how your
   phone shows it with `php bin/test-notification.php --picture`.

7. **Add the cron job**, as the same user as the web server so that both can
   write to the database (`sudo crontab -u www-data -e`):

   ```cron
   */5 * * * * php /path/to/draw-and-log/bin/send-daily.php
   ```

   It runs every five minutes, but only sends once a day, at or after `SEND_AT`.
   If a send fails, the next run tries again.

To send a prompt on every run while you test, set `TESTING=1` in `.env`. The
first one each day is that day's official prompt, even if it goes out before
`SEND_AT`. The rest arrive as "Test prompt (not logged)", without buttons, and
aren't recorded anywhere. To try the buttons again, send the official one again
with `php bin/send-daily.php --resend`.

To get today's prompt without waiting: `sudo -u www-data php bin/send-daily.php --now`

## Troubleshooting

- **Notifications arrive late:** turn on "instant delivery" for the topic in
  the ntfy app.
- **The Sleep button fails:** your phone must be able to reach `APP_URL`. The
  button also stops working once a newer prompt has gone out.
- **An image is refused for having too many megapixels, or a drawing says "Too
  big to preview":** raise `IMAGE_MAX_MEGAPIXELS` in `.env`. Drawings that are
  already uploaded get their preview the next time you look at them.
- **"The browser couldn't send this":** the request never reached the server, so
  there's nothing in its log. Open the browser's developer tools (F12) and look
  at the Network tab, which says why. If it's an ad blocker, allow this site.
- **Anything else:** look in `logs/`. Without Docker, look in your web server's access and error logs.
- **Locked out after too many wrong passwords:** wait 15 minutes.

## Updating without Docker

```sh
git pull
composer install --no-dev
```

The database updates itself the next time a page or the cron job runs. An older
version can't use an updated database, so back up `data/` first.

## Backups

Everything you've made is in `data/`: the database and `images/`. Full-size
drawings are in `images/originals/`, and can include where a photo was taken.
`images/screen/` and `images/thumbs/` can be left out, because they're made
again when needed.

That's true with Docker too: it's the same folder on the machine, not a Docker
volume. It belongs to the web server's user, so your backup needs permission to read it.

## Tests

```sh
composer test
```
