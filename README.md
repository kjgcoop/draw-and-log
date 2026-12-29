# draw-and-log

Sends one drawing prompt a day to your phone, from a list you curate, and logs
what you drew, with photos and the references you used. Prompts can be words, a
picture, or both.

Plain PHP and SQLite. Notifications go through [ntfy](https://ntfy.sh), so
there's no Android code.

<img src="site/content/docs/using/month.png" width="300" alt="A month in the calendar, with small pictures of each day's drawing">

## Documentation

- **[Using it](site/content/docs/using/_index.md):** the daily prompt, logging
  drawings, the calendar, references, and your list of prompts
- **[Running it](site/content/docs/running/_index.md):**
  - [Installing with Docker](site/content/docs/running/docker.md) or
    [without it](site/content/docs/running/without-docker.md)
  - [Settings](site/content/docs/running/settings.md)
  - [Updating](site/content/docs/running/updating.md)
  - [Backups](site/content/docs/running/backups.md)
  - [Troubleshooting](site/content/docs/running/troubleshooting.md)
- **[Developing it](site/content/docs/developing/_index.md):** a tour of the code,
  the database, and the tests
- **[Design](docs/DESIGN.md):** how it behaves, why, and what's planned

## License

[AGPL](LICENSE), version 3 or later.
