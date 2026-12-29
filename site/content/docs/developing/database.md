---
title: The database
weight: 2
description: The tables, and how to add a migration.
---

It's one SQLite file, `data/draw-and-log.sqlite`.

## Tables

| | |
|---|---|
| `prompts` | The list, including retired ones |
| `days` | One row for each day's prompt, with a copy of its words and picture |
| `drawings` | One row per entry |
| `drawing_images` | The pictures in each entry |
| `covers` | The cover picture you chose for a date, if you chose one |
| `reference_images` | Each reference, once |
| `drawing_references` | Which drawings use which references |
| `meta` | Odds and ends, such as the key that signs login cookies |

A few things aren't obvious from the names:

- **`days` has a copy of the prompt,** so editing a prompt doesn't rewrite history.
- **`drawings.day_id`** is the day whose prompt it was. When it's null, you drew something
  else. `drawn_on` is when you drew it, which can be a different date.
- **`hidden_at`** is when something was hidden, or null if it wasn't. Rows aren't deleted, except
  for links in `drawing_references`.
- **Pictures are stored by file name.** The copies of different sizes share a name, in different
  folders. `src/Images.php` describes them.
- **Dates** like `drawn_on` are in your time zone. Times, in columns ending in `_at`, are in UTC.

For the columns, look at the migrations, or run this if you have the `sqlite3` command:

```sh
sudo sqlite3 data/draw-and-log.sqlite .schema
```

## Adding a migration

`MIGRATIONS`, at the top of `src/Database.php`, is a list of SQL. SQLite keeps a number in the
database, `user_version`, that says how many of them have run. When the app opens the database, it
runs any that are missing, in a single transaction.

To change the database, add your SQL to the end of the list:

```php
<<<'SQL'
ALTER TABLE prompts ADD COLUMN source TEXT;
SQL,
```

- **Never change or remove one that has shipped.** Databases that have already run it won't run it
  again.
- **Try it on a copy of real data first.** Copy `data/` and point `DATA_DIR` at the copy. The tests
  only cover brand new databases.
- **Mention it in your commit,** because going back to an older version will need a backup.

To see which migrations have run:

```sh
sudo sqlite3 data/draw-and-log.sqlite 'PRAGMA user_version'
```
