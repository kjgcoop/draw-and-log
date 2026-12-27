# Design

What was decided, and why, so that anyone (or any Claude) can pick this up
without the original conversation.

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
- **Any number of drawings per day**, each with its own note. A drawing is
  linked to a prompt's day (`drawings.day_id`) or is something else (null).
- **ntfy delivers the notifications**, from the public server or your own
  (`NTFY_URL`). The operator can see prompts and button links, but notes and
  history never leave this server.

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
- Uploads are re-encoded, which strips metadata such as location.

## Stages

1. **Done:** prompt list, daily notification, buttons, drawings with notes.
2. **Done: calendar and photos.**
   - Monthly calendar with a circle on each day: `--prompt` color for the
     prompt, `--other` color for something else, split half and half for both,
     nothing if no drawing was logged. A count badge for two or more.
   - The circle is worked out from `drawings`, never stored.
   - Tapping a day shows its prompt beside the photos and notes of everything
     drawn that day.
   - One photo per drawing, scaled like prompt pictures. Drawings can be edited
     and deleted, which deletes the photo too.
3. **Trilium export.** A separate script, in keeping with the other `trilium-*`
   scripts. Trilium is the archive, not where you go to see today's prompt.
   - Use https://github.com/kjgcoop/trilium-notes-api, **not**
     php-trilium-next-api.
   - This app needs an endpoint returning days changed since a given time. The
     script fetches those, rather than only yesterday at midnight, because
     drawings are often logged the next morning.
   - Drawings can now be deleted or moved to another date, and neither leaves
     a trace in `drawings`. Record changed dates separately before relying on
     `updated_at`.
   - Write to a child note under the day note, and overwrite only that, so
     syncing a day again is safe.
