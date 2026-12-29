---
title: This website
weight: 3
description: Editing these pages.
---

The site is in the `site/` folder of the same repository, so a feature and its documentation can go
in one commit. It's made with [Hugo](https://gohugo.io). To see it while you write:

```sh
cd site
hugo server -D
```

`-D` includes drafts, which are pages with `draft: true` at the top. They're left out of the real
site.

- **Links to other pages** use the file's name, like `[Backups](../running/backups.md)`. That way
  they also work on GitHub. The build fails if there's no such page.
- **Pictures** go next to the page. Screenshots are taken at double size, from a window 360 pixels
  wide. Don't start its name with the name of a page beside it, such as
  `calendar-1.png` next to `calendar.md`, because older versions of Hugo then can't find it.
- **The menu** follows each page's `weight`. The `description` appears in lists of pages.
- **A blog post** is a folder in `content/blog/` with an `index.md` and any pictures.

To build it into `site/public/`, run `hugo --minify`. Set `baseURL` in `hugo.toml` to the site's
address first.
