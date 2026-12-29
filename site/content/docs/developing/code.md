---
title: A tour of the code
weight: 1
description: What each file does, and how a request goes through them.
---

Every page and script starts by loading `bootstrap.php`. That reads the settings, opens the
database, and returns an `App` object with everything else hanging off it, such as
`$app->drawings` and `$app->images`.

Each page then does its own work from top to bottom: check the login, handle a submitted form,
and print the HTML. There's no router and no template engine. The address `calendar.php` is the
file `public/calendar.php`.

## `src/`: the logic

| | |
|---|---|
| `App.php` | Creates the objects below |
| `Config.php` | Reads and checks the settings |
| `Database.php` | Runs queries, and holds the [migrations](database.md) |
| `Prompts.php` | The list, and how a prompt is chosen |
| `Days.php` | Which prompt went out on which day, and Sleep |
| `Drawings.php` | Entries, their pictures, and calendar covers |
| `References.php` | Reference pictures, and which drawings use them |
| `Images.php` | Stores and scales pictures, and signs links to them |
| `Uploads.php` | Turns PHP's awkward `$_FILES` into one entry per file |
| `Ntfy.php` | Builds and sends notifications |
| `Auth.php` | Login, and the token that protects forms |
| `Page.php` | HTML that pages share |
| `SetupException.php` | Thrown for mistakes in the setup, with a message to show |

## `public/`: the pages

| | |
|---|---|
| `index.php` | Today |
| `calendar.php`, `day.php` | A month, and one day of it |
| `drawing.php` | One entry |
| `entry.php` | The form for adding or changing an entry |
| `prompts.php`, `prompt.php`, `words.php` | The list, one prompt, and pictures without words |
| `references.php`, `reference.php` | The gallery, and one reference |
| `login.php` | Logging in |
| `image.php` | Serves pictures, after checking that you're allowed to see them |
| `upload.php` | Takes one picture at a time from `app.js` |
| `sleep.php` | Called by the Sleep button |
| `log.php` | Redirects old notifications to `entry.php` |
| `app.js`, `style.css` | The only script and stylesheet |

## `bin/`: the command line

| | |
|---|---|
| `send-daily.php` | Sends the day's prompt, if it's time |
| `test-notification.php` | Checks that ntfy works |
| `hash-password.php` | Makes a `PASSWORD_HASH` |

## Things to know before changing anything

- **Escape everything.** Text goes through `Page::e()` on its way into HTML.
- **Protect every form.** Put `Page::formToken()` in it, and call
  `$app->auth->requireFormToken()` before acting on it. `sleep.php` is the exception, because
  it has a token of its own.
- **Redirect after saving,** so that reloading the page doesn't save twice.
- **Pages work without JavaScript.** `app.js` only makes them nicer.
- **Scripts can't be inline.** The security policy in `Page::start()` only allows files.
- **Avoid names that sound like tracking** in addresses that `app.js` requests. The entry form
  used to be `log.php`, until ad blockers broke it.

## Tests

```sh
composer install
composer test
```

The tests are one plain PHP file, `tests/smoke.php`, that uses temporary databases and never
contacts ntfy. They cover the logic in `src/`, but not the pages, so try those in a browser.
