# Design

What was decided, and why, so that anyone (or any Claude) can pick this up
without the original conversation.

How to use, run and develop it is documented on the website, whose source is in
`site/`. This file is for the reasoning.

## The point

To draw more. When a feature would make it easier to fiddle with the app than
to draw, leave it out.

## Decisions

- **One prompt a day, however many drawings.** There is deliberately no "give
  me another" button. If you don't like today's, look at the list or draw
  something else.
- **Words and pictures share one list.** A prompt has text, an image or both.
- **The whole list goes out before anything repeats.** Prompts are sent in
  random order; when all have been sent, a new pass begins. A prompt you ignore
  is treated like any other and comes round again next pass.
- **Sleep brings the same prompt back at the next notification.** Drawing the
  prompt cancels the sleep. Drawing something else doesn't.
- **Sleep is stored as a date** (`prompts.sleep_until`), so choosing how long to
  sleep can be added later.
- **"I drew this" and "Something else" open a form.** Nothing is recorded until
  it's saved. Sleep needs no details, so it acts immediately.
- **History is a copy.** Each day stores its prompt's text and image, so that
  changing the list doesn't change the past. Prompts are retired, not deleted.
- **The first prompt of the day is the official one.** While testing, any others
  are labelled extras: no buttons, nothing recorded, and they don't count as sent.
- **Any number of drawings per day**, each with its own note. A drawing is
  linked to a prompt's day (`drawings.day_id`) or is something else (null).
- **Any number of pictures per drawing**, each with its own note.
- **Nothing is deleted, only hidden**, and hidden things can be shown again. That
  goes for drawings, their pictures and references, like retiring a prompt.
- **References are their own thing**, separate from drawings' pictures. Any
  drawing can have them, not only "something else". Each is stored once and
  linked to every drawing that used it (`drawing_references`).
- **Logging stays quick.** Adding a photo and saving is the whole job. References
  are folded away, and words can always be added later.
- **The same file twice is stored once.** Uploads are recognized by their SHA-256.
- **ntfy delivers the notifications**, from the public server or your own
  (`NTFY_URL`). The operator can see prompts and button links, but notes and
  history never leave this server.

## Pictures

| | Largest copy kept | Also |
|---|---|---|
| Prompts and references | `IMAGE_KEEP_SIDE` (3840 px) | screen, thumbnail |
| Drawings | the exact upload | screen, thumbnail |

- The screen copy (`IMAGE_MAX_SIDE`, 1600 px) is for looking at and for
  notifications. Thumbnails (400 px) are for lists and the calendar.
- Copies share a file name, in different folders, so only the name is stored.
  Missing ones are made on demand. `src/Images.php` describes the layout.
- A drawing with more megapixels than `IMAGE_MAX_MEGAPIXELS` is still kept, with a
  placeholder shown for it until the limit is raised.
- Drawings from before originals were kept only have the 1600 px copy.
- Bigger-than-needed uploads can be offered scaling later. For now, drawings are
  never reduced.

## JavaScript

`public/app.js` is the only script, with no libraries or build step. It opens
pictures in a pop-up, lists chosen pictures with a note for each, and uploads
them one at a time to `upload.php`, so that one bad file or a lost connection
doesn't spoil the rest. Without it, forms upload everything in one request and
pictures open as pages.

Ad blockers match on addresses, so avoid names that sound like tracking for
anything a script requests. The drawing form was `log.php` until EasyPrivacy's
rule for `/log.php?id` broke it.

## Docker

- One image, two containers: Apache with PHP, and a loop that takes the place of
  cron. HTTPS is left to whatever proxy is in front.
- Settings arrive as environment variables from the same `.env`, so the file
  itself never needs to be readable by the web server's user.
- The app doesn't need to know it's behind a proxy: `APP_URL` says whether it's
  on HTTPS, and redirects are relative.

## Security

- Pages need a login, which lasts 180 days in a signed cookie.
- The Sleep button can't log in, so it carries a random token that can only
  sleep the current prompt.
- The phone fetches a prompt's picture with a signed link that expires
  (`IMAGE_LINK_DAYS`).
- Uploads are re-encoded, which strips metadata such as location. The exception
  is drawings' originals, which are kept as they are. Those are only served to
  someone who's logged in, never through a signed link.

## Website

- `site/` is a Hugo site with three sections: about, documentation and a blog.
  It's in this repository so that a feature and its documentation can go together.
- It has its own small templates rather than a theme, in the app's colors. There
  is no search.
- Installing and troubleshooting are only documented there, not in the README.

## Stages

1. **Done:** prompt list, daily notification, buttons, drawings with notes.
2. **Done: calendar and photos.**
   - Monthly calendar with a circle on each day: `--prompt` color for the
     prompt, `--other` color for something else, split half and half for both,
     nothing if no drawing was logged. A count badge for two or more.
   - The circle is worked out from `drawings`, never stored.
   - Tapping a day shows its prompt beside the photos and notes of everything
     drawn that day.
3. **Done: thumbnails, covers, references and bulk upload.**
   - A day with a picture shows it in a square frame of the same colors as the
     circles. Days without one keep the circle.
   - The picture is the day's cover (`covers`), or its first if none was chosen or
     the chosen one was hidden or moved to another date.
   - Many prompt pictures can be uploaded at once, then given words in
     `words.php`. A prompt that only has words can be given a picture, but a picture
     can't be swapped: retire the prompt instead. Editing a prompt never changes days it already went out on.
4. **Trilium export.** A separate script, in keeping with the other `trilium-*`
   scripts. Trilium is the archive, not where you go to see today's prompt.
   - Use https://github.com/kjgcoop/trilium-notes-api, **not**
     php-trilium-next-api.
   - This app needs an endpoint returning days changed since a given time. The
     script fetches those, rather than only yesterday at midnight, because
     drawings are often logged the next morning.
   - Hiding a drawing or changing it sets its `updated_at`. Moving it to another
     date does too, but leaves no trace of the old date. Record changed dates
     separately before relying on `updated_at`.
   - Decide which copy to send. Originals can contain a location.
   - Write to a child note under the day note, and overwrite only that, so
     syncing a day again is safe.
