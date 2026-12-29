---
title: Installing without Docker
weight: 2
description: Directly on a web server with PHP and cron.
---

You need:

- PHP 8.3 or later, with the curl, fileinfo, gd, mbstring and pdo_sqlite extensions.
  The exif extension is optional: it turns sideways phone photos upright.
- Composer
- A web server with HTTPS that your phone can reach
- cron

These steps assume Debian or Ubuntu, where the web server runs as `www-data`.

## 1. Get the code

Put it somewhere outside your existing web roots:

```sh
git clone https://github.com/kjgcoop/draw-and-log.git
cd draw-and-log
composer install --no-dev
```

## 2. Fill in `.env`

```sh
cp .env.example .env
php bin/hash-password.php      # paste the output into .env
```

[Settings](settings.md) covers the rest.

## 3. Set the permissions

The web server's user needs to write to `data/` and read `.env`:

```sh
sudo chown -R www-data data
sudo chgrp www-data .env && chmod 640 .env
```

## 4. Set up the site

Point it at `public/`, not at the project folder. Anything else would expose `.env` and
your data. For Apache:

```apache
DocumentRoot /path/to/draw-and-log/public
<Directory /path/to/draw-and-log/public>
    Require all granted
    DirectoryIndex index.php
</Directory>
```

PHP's upload limits also need raising, because the defaults are too small for most phone
photos. These are the values that the Docker version uses:

```ini
upload_max_filesize = 256M
post_max_size = 260M
max_file_uploads = 50
```

Change the `php.ini` that your web server uses, which isn't the command line's. The
upload buttons in the app show the limit that's in effect.

## 5. Add the cron job

Run `sudo crontab -u www-data -e` and add:

```cron
*/5 * * * * php /path/to/draw-and-log/bin/send-daily.php
```

It has to be the same user as the web server, so that both can write to the database. It
runs every five minutes, but only sends once a day, at or after `SEND_AT`. If a send
fails, the next run tries again.

## 6. Connect your phone

In the ntfy app, subscribe to the topic you set as `NTFY_TOPIC`, and send a test:

```sh
sudo -u www-data php bin/test-notification.php
```

Log in at your `APP_URL`, add some prompts, and get the first one without waiting:

```sh
sudo -u www-data php bin/send-daily.php --now
```
