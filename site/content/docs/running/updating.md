---
title: Updating
weight: 4
description: Getting a new version, and going back if it goes wrong.
---

## Before you start

[Make a backup](backups.md), and note which version you're on in case you need to go back:

```sh
git rev-parse --short HEAD
```

## With Docker

```sh
git pull
docker compose up -d --build
```

## Without Docker

```sh
git pull
composer install --no-dev
```

## The database

You don't need to do anything. If the new version needs changes to the database, the app
makes them the next time a page loads or the scheduler runs. They either all succeed or
none do.

## Going back

Go back to the version you noted, and rebuild:

```sh
git checkout abc1234
docker compose up -d --build
```

Without Docker, run `composer install --no-dev` instead of the second line.

**If the update changed the database, you also need to restore your backup.** An older
version can't use a newer database. To see whether it did, before you go back:

```sh
git diff abc1234 main -- src/Database.php
```

If that shows new entries in `MIGRATIONS`, stop the app, go back to the old version, and
then follow [Restoring](backups.md#restoring). Anything you logged since the backup will
be missing.

When you're ready to update again, `git checkout main` puts you back on the latest
version.
