# AGENTS.md — building a site with Station0

Guide for AI coding agents (Claude Code, Codex, Cursor, Copilot…) working in a
site made from **get-station0**. Humans: the same material, with more prose,
is in [README.md](README.md).

Station0 is a flat-file CMS on Slim 4 + Twig 3. Content is plain text in
`site/content/`, templates are Twig in `site/templates/`, the admin edits the
same files. SQLite (`writable/db.sqlite`) holds no content — only runtime
data: user accounts, member sign-ins and links, rate limits and plugin
migrations. Statistics have files of their own: `writable/analytics.sqlite`
(analytics plugin), `writable/redirects.sqlite` (redirects plugin: 404 log and
hit counts, *≥ 0.60.19*; before in `db.sqlite`) and
`writable/search-log.sqlite`. Previous versions of content are text files in
`writable/history/` *(≥ 0.61)*.

## Ground rules

- **Never edit `vendor/`.** The CMS core is `vendor/lexislav/station0/`,
  updated with `composer update lexislav/station0`. Everything site-specific
  lives in `site/`, `public/assets/` and `.env`.
- **Check the installed version** before using a feature marked
  *(≥ x.y)*: `composer show lexislav/station0 | grep versions`. What changed
  per version: `vendor/lexislav/station0/CHANGELOG.md`.
- `writable/` is runtime state (cache, sessions, logs, db) — don't commit or
  hand-edit it.
- After editing content or templates **by hand**, run
  `php vendor/bin/console cache:clear` (saves in the admin clear it already).
  A hand edit to a file someone has open in the admin is safe: their save
  is refused with *Overwrite* / *Reload* instead of overwriting it *(≥ 0.15.7)*.
- Run the dev server and the console **from the project root**:
  `php -S localhost:8080 -t public public/index.php`.
- The web root may be `www/` instead of `public/` *(≥ 0.31)*: a renamed
  folder is found by its `index.php` (or `PUBLIC_DIR` in `.env`,
  `paths.public` in `site/config.php`). Read `public/` below as that folder;
  the server then runs with `-t www www/index.php`.
- Field and front-matter keys are case-insensitive and lower-cased on read.
  Use `snake_case` names for your own fields.

## Map

| Path | What |
|---|---|
| `site/config.php` | Config factory `fn($station0Root, $siteRoot, $projectRoot): array` — name, timezone, paths, `access`, `thumbs`, `tasks`, `plugins`, mail |
| `.env` | `BASE_URL`, `DEBUG`, `ADMIN_PATH`, `HTTPS`, `ADMIN_LOCALE` (`en`/`cs`), `TIMEZONE`, `MAIL_*` (SMTP when `MAIL_HOST` ≠ localhost or `MAIL_USERNAME` set, else PHP `mail()`; `MAIL_HOST` may be empty for `mail()`, *≥ 0.68.3*; `MAIL_TRANSPORT=log` = to `writable/logs/mail.log`, *≥ 0.28*; test: admin *Settings → E-mail* or `console mail:test <email>`, *≥ 0.36*), `TASKS_*` |
| `site/content/pages/` | Page tree — one directory per page |
| `site/content/collections/` | Headless content (no URL) |
| `site/content/_groups.yaml` | Admin menu tabs: label, icon, roles, order |
| `site/content/_dashboard.yaml` | Admin dashboard: cards, boxes, per role *(≥ 0.65)* — optional, written by *Adjust* |
| `site/content/_plugins/<name>.yaml` | Plugin settings saved in the admin *(≥ 0.15.9)* — written by the admin, `site/config.php` wins |
| `site/templates/<name>.twig` | Page templates (`layout.twig` = base, never a page template) |
| `site/templates/<name>.blocks.yaml` | Optional manifest per page template: page fields, builder rules |
| `site/templates/blocks/<type>/` | Page-builder block types: `schema.yaml` + `template.twig` |
| `site/templates/404.twig`, `410.twig` | Error pages (410 = archived / expired) |
| `site/actions/*.php` | Own request handlers (forms) — `_*.php` ignored |
| `site/tasks/*.php` | Own scripts (imports, exports), runnable from console and admin — `_*.php` ignored |
| `site/lang/<code>.yaml` | Interface strings for `t('key')` on a multilingual site *(≥ 0.11)* — optional |
| `public/assets/` | Site CSS / JS / static files |

The demo content explains itself — every page describes the feature it uses,
and `/guide` (a stream of `topic` pages) covers them in order. Live demos:
`/` (Markdown), `/guide/admin` (a tour of the admin), `/guide/editor-layout` (tabs, right
column, widths), `/guide/visibility/*` (every visibility state), `/work` (the page
builder: one block of each type, the Layout block included), `/catalog` (page fields, `Group: Catalog`), `/blog` (a stream
of `article` pages with categories), `/studio` (collections, `Group: Marketing`), `/members`
(`Access: members`, `login.twig`), `/contact` (the `contact` site action),
`/search` (`search.twig`, the header search box), `/blog` paging and
`?category=` + `/blog/categories` (queries and relations, `/guide/queries`).
The `banners` collection feeds the bar in `layout.twig`; redirect rules are
in `site/content/_redirects.yaml`. When you change a feature's demo, update
its `/guide` topic too.

**Blank site:** `php vendor/bin/console task:run wipe-demo --dry_run`, then
`--confirm=WIPE --remove_tool`, removes the demo (list + hashes in
`site/tasks/_wipe-demo/manifest.php`; changed demo files are kept unless
`--force`, added files are never touched), empties the traffic statistics and
the 404 log, and resets `layout.twig`, the error
pages and `site.css` from `site/tasks/_wipe-demo/blank/`; the `text`, `image`
and `video` block types stay (`KEEP` in `build-manifest.php`). Don't run it unless
the user asks — it can't be undone. `STATION0_BLANK=1 composer create-project …`
starts blank. **Demo statistics:** a demo install runs the `demo-stats` task
once (`site/tasks/demo-stats.php`, code in `_demo-stats/seed.php`): two years
of fictional traffic through the analytics plugin's own `Store` and a 404 log
in the redirects plugin's tables. Rerun with `task:run demo-stats --replace`
(deletes **all** statistics and the 404 log first — never on a real site);
`STATION0_DEMO_STATS=0` skips it at install. **Maintaining the skeleton:** after any change to the demo files
run `php site/tasks/_wipe-demo/build-manifest.php` and commit `manifest.php`
(a demo file left out of it survives the wipe; a stale hash is reported as
"changed" and kept); keep `blank/` in step with `layout.twig` and `site.css`.

## Pages

A page is `site/content/pages/<slug>/<template>.txt` (the homepage is
`site/content/pages/<template>.txt`). The **file name is the template**;
`site/templates/<template>.twig` renders it. The directory tree is the URL tree.

```
Title: Our services            # required
Status: published              # draft | pending (≥ 0.52, in review) | published | archived
PublishAt: 2026-06-01 09:00    # optional, scheduled until then (site timezone)
ExpireAt: 2026-09-30 23:59     # optional, 410 Gone from then on
PublishedAt: 2026-06-01        # optional, display / sort date
Listing: nav-hidden            # listed (default) | nav-hidden | unlisted
Cascade: false                 # optional: hidden page does NOT hide its subtree
Sort: 10                       # order among siblings (ChildOrder: custom)
AllowedChildTemplates: article # makes it a stream (comma list)
ChildOrder: date-desc          # order of the children (≥ 0.18): date-desc | date-asc | title-asc | title-desc | custom
Group: Catalog                 # admin menu tab for this page + subtree
NewLabel: New article          # card on the admin dashboard that adds a page here (≥ 0.65)
Roles: chief-editor            # who may open this page + subtree in the admin (≥ 0.26, comma list)
Access: members                # public | members (see Members-only access)
Metatitle: …                   # optional <title> override
Subtitle: any extra key        # → page.extra.subtitle
---
Body: Markdown, or a YAML list of blocks.
```

- Deleting a page deletes its folder with everything in it — translations,
  files and **every sub-page** *(≥ 0.56; before, sub-pages stayed on disk,
  unreachable)*; the admin's confirm says how many go. Leftovers of older
  deletes: `php vendor/bin/console pages:orphans`, then `--delete`.
- Not live (draft, scheduled, expired, archived, or under a hidden parent) →
  404, or 410 for archived / expired. Signed-in editors see a preview with a
  bar. Full rules: `vendor/lexislav/station0/docs/visibility.md`.
- Multi-line values and lists are indented YAML under the key; a single-line
  `Key: value` is read verbatim (colons and quotes are safe).
- Block body on disk:
  ```yaml
  - type: text
    body: |
      # Heading
      Some **Markdown**.
  - type: gallery
    columns: 3
    images:
      - src: photo.jpg
        alt: Photo
  ```
  A plain Markdown body is treated as one `text` block.

## Templates

```twig
{% extends 'layout.twig' %}
{% block title %}{{ page.metatitle ?? page.title }} · {{ app.name }}{% endblock %}
{% block body %}
  <h1>{{ page.title }}</h1>
  {{ content|raw }}
{% endblock %}
```

`layout.twig` blocks: `title`, `head`, `hero` (full width, above the content
column — the homepage's `home.twig` uses it) and `body`.

Variables in a page template: `page` (`title`, `metatitle`, `urlPath`, `slug`,
`template`, `status`, `state`, `isLive`, `listing`, `publishedAt`,
`publishAt`, `expireAt`, `author`, `updated`, `sort`, `extra`), `content`
(rendered body HTML — print with `|raw`), `fields` (typed page fields),
`query` (GET parameters, *≥ 0.17*),
`preview` (editor viewing a non-live page). Globals: `app` (`name`,
`version` = installed Station0, `baseUrl`, `adminPath`), `csrf`, `visitor`, `access`.

A new `site/templates/<name>.twig` appears in the admin's Template dropdown.

## Twig helpers

| Helper | Returns |
|---|---|
| `top_level_pages(includeGated = false, order = null)` | Live first-level pages for the main menu (skips `nav-hidden`, `unlisted`) |
| `nav_pages('/path', includeGated = false, order = null)` | Live children for a submenu (same skips) |
| `child_pages('/path', includeUnlisted = false, includeGated = false, order = null)` | Live children in the parent's `ChildOrder` (skips `unlisted`) — listings, streams |
| `page('/path')` | A live page or `null` |
| `page_fields(page)` | Typed page fields of any page (e.g. children in a listing) |
| `collection('name')` | Live items of a collection, sorted by `Sort`, then title |
| `collection_item('name', 'slug')` / `collection_item('name/slug')` | One live item or `null` |
| `render_collection_item(item)` | Item body as HTML |
| `src\|thumb(w, h = 0, fit = 'contain')` | Resized image URL (`fit: 'cover'` crops); never upscales |
| `src\|thumb_srcset([400, 800])` | `srcset` string |
| `text\|markdown(page = current)` | Markdown → HTML like a text block (page-local images, thumbnails) *(≥ 0.10.3)*; alias `markdown_to_html`; `\|markdown(base, format, tools)` limits the formatting *(≥ 0.43 / 0.48)*, `\|markdown(typography: false)` skips the site's typography *(≥ 0.55)* |
| `image_meta(src, own)` / `src\|image_meta(own)` | A file's `alt`, `title`, `caption`, `copyright` from `_media.yaml` in the current language; non-empty values of `own` (e.g. the gallery row) win *(≥ 0.49)* |
| `image_info(src)` | `{size, sizeLabel, width, height}` of a `/media/…` image (`null` for anything else; an SVG has no width / height) *(≥ 0.46)* |
| `block_sizes({content: '…', wide: '…'}, 'content')` | A `sizes` attribute for the block's size — or its column's width inside a Layout block *(≥ 0.60)* |
| `feeds(page)` | The feeds that list the page (`feed` plugin only — a compile error when it is off) *(≥ 0.58)* |
| `action_state('name')` | Flash / state of a site action — read **once** per render |
| `t('key', {name: …}, 'fallback')` | Site string from `site/lang/<lang>.yaml`; falls back to the default language, the third argument, the key *(≥ 0.11)* |
| `url(page)` / `url('/path')` | Public URL in the current language *(≥ 0.11)* — use for **every** internal link, never `page.urlPath` |
| `translations(page)` | Languages the page is live in (`code`, `label`, `url`, `current`) — switcher, `hreflang` *(≥ 0.11)* |
| `pages({parent, template, where, sort, limit, page})` | Content query → iterable result (`total`, `page`, `pageCount`, `hasNext`, `hasPrevious`); also `deep`, `offset`, `includeUnlisted`, `includeGated`, `references`, `via`; `count: true`, `facets: [fields]` → `.facets` / `.facet(field, value)` *(≥ 0.30)*. Live, current language, access-aware, reads no content file *(≥ 0.18)* |
| `collection('name', {where, sort, limit, page, references})` | The same over a collection's live items; without options the plain list *(≥ 0.18)* |
| `referrers(target, {kind, template, collection, via, sort, limit})` | Live pages / items whose `options_from` selects point at `target` (page, item, `/path`, `coll/slug`) *(≥ 0.18)* |
| `search(query.q, {limit, offset, kinds, collections})` | Full-text search → `{total, results}` (`title`, `titleHtml`, `url`, `snippet`, `page` / `item`); live, current language, access-aware; items only from collections with `search: true` *(≥ 0.17)* |
| `text\|typo` | Plain string with the site's typography (quotes, non-breaking spaces, dashes) — titles and fields; unchanged unless `"typography"` is configured *(≥ 0.32)* |

Page helpers take an optional argument `includeGated = true` to keep
members-only pages for anonymous visitors (teaser lists).
`order` *(≥ 0.18)* overrides the parent's `ChildOrder` for one call:
`child_pages(page.urlPath, order: 'title-asc')` (named or positional; an
unknown value falls back to the parent's order).

Query options *(≥ 0.18)*: `where: {field: value | [any, of] | {'>=': 10, contains: 'x', exists: true}}`
(operators `=` `!=` `<` `<=` `>` `>=` `in` `not in` `contains` `exists`;
fields = lower-cased front-matter keys + `title`, `slug`, `template`,
`parent`; case-insensitive, numeric-aware, list fields match any value).
`sort: '-publishedat'` / `['category', 'title']` / a child order mode
(`date-desc` …); default = the parent's order. Relations come from
`select` fields with `options_from` in page fields, collection fields and
blocks (also in lists), stored in `writable/cache/relations.sqlite`
(`php vendor/bin/console relations:rebuild`). Reference:
`vendor/lexislav/station0/docs/content-query.md`; demo `/blog`,
`/blog/categories`, `/guide/queries`.

## Blocks (page builder)

A block type is a directory `site/templates/blocks/<type>/`:

```yaml
# schema.yaml
label: Quote
fields:
  text:   { type: textarea, label: Quote }
  author: { type: text, label: Author }
  photo:  { type: image, label: Photo }
```

```twig
{# template.twig — values under `block`; image fields arrive as /media/… URLs #}
<blockquote>{{ block.text|nl2br }}
  {% if block.photo %}<img src="{{ block.photo|thumb(120, 120, 'cover') }}" alt="">{% endif %}
  <cite>{{ block.author }}</cite></blockquote>
```

Optional `icon:` in `schema.yaml` *(≥ 0.16)*: inline `<svg>` with
`stroke="currentColor"` (follows light / dark admin) or an emoji, shown in
the "Add block" list and the block header — every demo block has one.

`text` is built in (Markdown). For rich text in your own block, use a
`markdown` field *(≥ 0.33)* — edited like a text block, `{{ block.body }}`
is already HTML — see `blocks/callout/`. Before 0.33: a `textarea` printed
with `{{ block.body|markdown }}` (still works). A block whose template throws renders as
`<!-- block:<type> render error -->` and is logged to `writable/logs/app.log`.
So does a block whose `schema.yaml` has a YAML error *(≥ 0.60.15; before, the
whole page answered 500)*.
A new block directory shows up in the admin's "+ Add block" bar immediately.
**Deleting a block directory** leaves the stored blocks of that type in the
content *(≥ 0.60.17)*: not shown, not searched, kept by every save, a locked
**Unknown block** in the page form. Admins list them and remove them for good
(no undo) at *Settings → Block types → Unknown blocks in content*; putting the
directory back brings them back.
*(≥ 0.59)* **Insert block** in a text block's header splits the text at the
cursor and puts the picked block between the halves — no need to write a
"text before / text after" pair of fields into a block type.
**Hard line breaks** (`\` or two spaces at a line's end) in a `text` block or
`markdown` field work in the WYSIWYG editor *(≥ 0.60.9)*: shown as line
breaks, saved as `\`, Shift+Enter makes one. (0.60.8 opened such a text in
Markdown mode.) Before 0.60.8 any save of the page in the admin dropped them
and joined the words (`first.second`) — update before editors touch imported
content.
In a **table cell** a line break is `<br>` *(≥ 0.60.13)*, the only HTML that is
not escaped; the editor writes it on Enter in a cell.
Editors may paste from Word / Google Docs / web pages into `text` blocks and
collection bodies: the admin stores clean Markdown (no styles or Office
markup), uploads pasted embedded images next to the page *(≥ 0.22)* — into a
text block only with `textBlock: { images: true }` *(≥ 0.43.1)*.
Pictures stored next to the page show in the editor and can be moved by cut
and paste between the page's texts, also where text images are off
*(≥ 0.63)*; one copied from another page never brings its bare file name.
*(≥ 0.45)* An article pasted into an empty text block can be split into
text and image blocks (**Split into blocks** in the paste notice): the
block type that takes the photos says `paste: images` in its
`schema.yaml` (demo: `gallery`; long form `paste: {images: <list>, src,
alt, caption}`). Remote images of a paste can be imported from the notice
(SSRF-guarded server download; `'admin' => ['pasteImport' => false]` turns
it off).

**Layout block** *(≥ 0.60)*: the core block `columns` puts blocks side by
side (layouts `1-1`, `1-2`, `2-1`, `1-1-1`, `1-1-1-1`; one level, no
layout in a layout). Offered only when the manifest's `allowedBlocks` lists
`columns`; `columns: {allowedBlocks: [...], layouts: [...]}` narrows what a
column takes. Body:

```yaml
- type: columns
  layout: 1-2
  stack: reverse        # optional, 2 columns: column 2 first on phones
  columns:
    - blocks: [{type: image, src: photo.jpg, alt: Photo}]
    - blocks: [{type: text, body: Beside the photo.}]
```

The core prints bare markup (`.columns.columns--1-2` > `.columns__col`) and
**no CSS** — the layout is `site.css` (rules "Layout block"); a
`site/templates/blocks/columns/template.twig` of your own replaces the
markup (`columns[].html|raw`, `.span12`, `.fraction`, `.empty`,
`block.layout`, `block.stack`). Inside a column a block's template gets
`container` (`layout`, `column`, `count`, `fraction`; `null` at top level).
Images: `sizes="{{ block_sizes({content: '…', wide: '…'}, 'content') }}"`
gives the column's width there (config `"blocks" => ["contentWidth" =>
1040, "gap" => 32, "stackBelow" => 720]` — keep it equal to `site.css`);
`columns: false` on a field (the image / video `size`) hides it in a column
and drops its value there. A nested block of a type the manifest doesn't
allow in columns is kept in the file and not rendered. Demo:
`/guide/page-builder`, `topic.blocks.yaml`.

## Template manifest (`<template>.blocks.yaml`)

All keys optional:

```yaml
label: Product     # the template's name in the admin (≥ 0.62); display only, content keeps the file name
fields:            # page fields, edited above the builder, stored in front matter
  subtitle: { type: text, label: Subtitle }
  price:    { type: number, label: Price, step: 0.01 }
  hero:     { type: image, label: Hero image }
blocks: false      # no builder at all (form-style page)
allowedBlocks: [text, gallery]   # palette, in this order
defaultBlocks: [gallery]         # pre-inserted into NEW pages (must be allowed)
textBlock: { images: true }      # image button in text blocks (≥ 0.43.1; default off)
columns: { allowedBlocks: [text, image] }   # Layout block's columns (≥ 0.60; needs `columns` in allowedBlocks)
# textBlock: { format: basic, tools: [heading, bold, italic, link, quote, ul, ol] }  # its buttons (≥ 0.48)
```

Text blocks have **no image button** by default *(≥ 0.43.1)*: dropped or
pasted image files are ignored, stored images still render. Put pictures in
an image or gallery block or an `image` field; `textBlock: { images: true }` turns the
button back on per template, `"textBlock" => ["images" => true]` in
`site/config.php` for the whole site (the template wins).
`textBlock: { format, tools }` *(≥ 0.48)* chooses the text block's buttons
the same way as a markdown field's `format:` / `tools:` (config default
`"textBlock" => ["tools" => [...]]`, the manifest wins key by key); the
rendered page and clean paste follow (a dropped `table` renders as
paragraphs, `~~x~~` as text).

Editor layout *(≥ 0.16)*, all optional — only the form changes, never the
stored content:

```yaml
tabs:                      # replaces the single "Content" tab; "SEO & sharing" stays last
  content: { label: Product, blocks: true }       # builder on the first tab with blocks: true
  details: { label: Details, fields: [specs] }
fields:
  howto: { type: info, label: How to fill in, text: "Markdown **hint**" }  # never stored
  subtitle: { type: text, label: Subtitle, width: 2/3 }   # 1/2 1/3 2/3 1/4 3/4
  price: { type: number, label: Price, section: meta }    # right column
  teaser: { type: text, label: Teaser, tab: seo }         # on the SEO & sharing tab
```

Placement: `section: meta` → own `tab:` → the tab listing it in `fields:` →
first tab. `_collection.yaml` takes `tabs:` / `tab:` / `section: meta` too
(`body: true` marks the tab with the item body). Demo:
`product.blocks.yaml`, `collections/people/_collection.yaml`,
`/guide/editor-layout`.

In the template: `{{ fields.subtitle }}`, `{{ fields.hero }}` (a `/media/…`
URL), `{% for f in fields.features %}`. For other pages:
`page_fields(child).price`. Field names must not be reserved page keys
(`title`, `template`, `status`, `sort`, `body`, `group`, `listing`, …) —
such fields are dropped.

## Field types

Used in block `schema.yaml`, manifest `fields`, collection `_collection.yaml`
and task `params`:

| Type | Value in Twig | Options |
|---|---|---|
| `text` | string | `default` |
| `textarea` | string | `default`; grows with its text in the admin, `rows: N` = fixed height of N lines *(≥ 0.26.1)* |
| `markdown` | HTML (rich text) | *(≥ 0.33)* edited like a `text` block (ToastUI; one editor, headings from a text style menu Paragraph / Heading 2–4 *(≥ 0.45.1)*); stored as Markdown; `{{ fields.x }}` prints HTML (own `<p>` — wrap in a `<div>`), `fields.x.markdown` = source, `fields.x.text` = plain text, empty = `''`; any page field (perex, intro) — demo `article` perex, `product` story; `format: inline \| basic \| full` *(≥ 0.43)*: toolbar + rendered HTML (`inline` = bold, italic, strike, inline code *(≥ 0.43.1)*, link; `basic` + lists, quote; disallowed Markdown renders as text, source unchanged); `tools: [bold, italic, link]` *(≥ 0.48)* keeps only those buttons of the format (never widens it; names `heading` `bold` `italic` `strike` `code` `quote` `ul` `ol` `task` `indent` `outdent` `table` `link` `codeblock` `hr` `image`), render and paste follow; no image button unless `images: true` (full only) *(≥ 0.43)* — pictures go in an `image` field / gallery block; stored images still render; collections: `item.extra.x\|markdown(item)` (`\|markdown(item, 'inline')`); in list rows the same editor *(≥ 0.44.2; before a plain textarea)*, built when the row is clicked |
| `number` | number | `min`, `max`, `step` (decimals allowed by default) |
| `boolean` | `true` / `false` | |
| `select` | stored value | `options` or `options_from` (below), `placeholder`; `multiple: true` *(≥ 0.23)* = pick several (chips; the "+ Add…" field filters as you type, case and diacritics ignored *(≥ 0.54)*), value = list of values, `required` / `min: N` count them; in a collection's computed `title:` the values joined with ", " *(≥ 0.54)* |
| `color` | `#rrggbb` | |
| `image` | `/media/…` URL (stored: bare filename) | `max_size: 20MB`, `accept: [jpg, png]` *(≥ 0.29)*; admin: drop zone, preview with size / pixel dimensions, enlarge (lightbox, ← / → in galleries) *(≥ 0.46)*; per-file defaults in `_media.yaml`, Twig `image_meta()` *(≥ 0.49)*; `shrink: false \| true \| {maxWidth: …}` *(≥ 0.51)* |
| `file` | `/media/…` URL | `max_size: 45MB`, `accept: [mp4, webm]` *(≥ 0.29)*; collections take `file` too |
| `list` | array of rows | `item:` = sub-fields (an `image` sub-field enables multi-upload); `min: N` rows to publish *(≥ 0.19)* |
| `info` | — (never stored) | `label`, `text` (Markdown hint for editors) *(≥ 0.16)* |

Every field takes `width: 1/2 | 1/3 | 2/3 | 1/4 | 3/4` *(≥ 0.16)* (side by
side on a 12-column grid; on list sub-fields the share of the row).

`required: true` *(≥ 0.19)* on any input field (also list `item:` sub-fields;
on a `list` = at least one row) makes it mandatory **to publish**: a save
with status Published (scheduled too) that leaves it empty gets 422 and a
list of the gaps; drafts and archived entries save incomplete. A required
`boolean` must be checked. On a translation tab `translate: false` fields
are checked in the default language only. Content written by hand, by a
task or before a field became required is not checked on save — list it with
`php vendor/bin/console fields:check [--template=a,b] [--collection=c]`
*(≥ 0.19.1)*: published pages and items in every language with empty
required fields, exit code 1 when something is missing. Demo: `product` price + spec labels, `article` perex +
categories, gallery `alt`, people names. See
`vendor/lexislav/station0/docs/required-fields.md`.

Select options:

```yaml
options: [s, m, l]                    # or {s: Small} or [{value, label, group}]
options_from: collection:products     # value = item slug → collection_item('products', value)
options_from: collections:a,b         # editor picks across collections; value = "a/slug"
options_from: pages:/blog             # value = URL path → page(value)
template: article                     #   (pages: only these templates)
group_by: category                    # <optgroup> by a field
sort_by: -price                       # "-" = descending
option_label: "{title} ({price} €)"   # {title}, {slug}, {<field>}, {collection}
```

Several relations: a `select` with `multiple: true` *(≥ 0.23)* — chips in one
field, stored as a YAML list (`Categories:` / `  - news`), in Twig
`{% for slug in fields.categories %}`; `where` / `references` / `referrers()`
match any value. Demo: the blog's `categories`. A `list` whose item has one
`select` (rows) is for picks that carry more fields or a meaningful order.
Switching a field to `multiple: true` keeps stored content (a single value
or one-select rows are read as values); update the templates to iterate values.
The picker filters as you type *(≥ 0.54)*: `cest` finds *Cestování*; ↓ / ↑,
Enter adds, Esc closes, Backspace in the empty field removes the last chip.

## Collections (headless content)

```
site/content/collections/<name>/
  _collection.yaml          ← optional: label, fields, group, title
  <slug>/item.txt           ← same front-matter format as pages
  <slug>/bg.jpg             ← the item's files
```

```yaml
label: People
group: Team                       # optional admin tab
title: "{name} {surname}"         # optional computed title (≥ 0.10)
fields:
  name:    { type: text, label: Name }
  surname: { type: text, label: Surname }
```

- Twig: `collection('people')`, `item.title`, `item.slug`,
  `item.extra.<field>`, `render_collection_item(item)` for the body.
- Items have `Status` / `PublishAt` / `ExpireAt` like pages; only live items
  are returned.
- Multilingual sites *(≥ 0.12)*: translations in `<slug>/item.en.txt`; mark
  language-independent fields `translate: false` (see Languages).
- **Admin list columns** *(≥ 0.47)*: `list: {columns: [title, position, publishAt, expireAt, status], sort: -publishAt}` —
  own fields + built-ins `title`, `slug`, `status`, `sort`, `publishAt`,
  `expireAt`, `updated`; every header sorts (a view only, never writes
  `Sort:`); long form `{field: x, label: …, sortable: false}`. Demo:
  `banners`, `/guide/collections`. The same `list:` (no `sort`) in a
  stream's child-template manifest sets the stream's records columns
  *(≥ 0.50)*, + page built-ins `template`, `publishedAt`, `author`; headers
  sort date / title streams, custom streams keep dragging. Demo:
  `article.blocks.yaml`, `/guide/streams`.
- **Search, filters, paging of the admin list** *(≥ 0.62)*: automatic above
  10 items — title / slug search, state, the collection's `select` fields (so
  declare categories as `select`, not `text`), 25 / 50 / 100 per page, all in
  the URL.
- **Computed title** *(≥ 0.10)*: `title: {from: "{brand} – {model}", input: readonly | editable | hidden}`.
  Placeholders = fields, `{slug}`, `{collection}`; separators next to empty
  fields are dropped. The result is stored in `Title:` on save. After adding
  or changing a pattern: `php vendor/bin/console collections:retitle <name> --dry-run`, then without `--dry-run`.

## Media

- Files live **next to their page** (`site/content/pages/about/team.jpg`) or
  item. Content stores the **bare filename** (`team.jpg`), never a
  `/media/…` URL, so pages can move. Station0 resolves it to
  `/media/<page-path>/<file>` (homepage: `/media/~/<file>`; collections:
  `/media/_collections/<name>/<slug>/<file>`).
- Uploads: jpg, png, gif, webp, svg (8 MB); documents via `file` fields
  (32 MB) — defaults from `"media" => ["maxImageSize", "maxSize"]`. A field's
  own `max_size` / `accept` *(≥ 0.29)* applies to uploads into that field
  (checked on the server from the schema). Large files go up in chunks, so
  PHP's limits don't cap them; the web server must accept one chunk
  (`media.chunkSize`, nginx `client_max_body_size`). `/media` serves Range
  requests (video seeking). See `vendor/lexislav/station0/docs/media.md`.
  `.txt` files can't be uploaded to pages (the `.txt` is the content file).
- **Shrinking uploads** *(≥ 0.51, off by default)*: `"media" => ["shrink"
  => true]` (or `["maxWidth" => 2560, "maxHeight" => 2560, "quality" => 85]`)
  shrinks uploaded JPEG / PNG / WebP images larger than the box **after** the
  upload has answered, one at a time — same file name, format and mtime (no
  content change, `|thumb` URLs stay valid), EXIF orientation applied, never
  upscaled, GIF / SVG untouched, failures keep the original (`app.log`).
  Image cap 20 MB when on and `maxImageSize` is unset. Per field:
  `shrink: false` (keep originals) or `shrink: {maxWidth: 4000}`; `file`
  fields never. WebP for visitors stays `thumbs.format`. Stored files:
  `php vendor/bin/console assets:shrink --dry-run`, then without it (site
  settings only — it ignores per-field `shrink:`).
- **Image defaults** *(≥ 0.49)*: a file's `alt`, `title`, `caption`,
  `copyright` can live once in `_media.yaml` in its folder (keyed by file
  name; a plain value = every language, a map = per language code,
  `copyright` shared). The admin edits it in the image's **Enlarge** view
  and fills a usage's *empty* fields from it (gallery sub-fields named
  `alt` / `title` / `caption` / `copyright`; `hero_alt` … next to an image
  field `hero`). Templates opt in to the fallback:
  `{% set m = image.src|image_meta(image) %}` → `m.alt`, `m.caption`,
  `m.title`, `m.copyright` (the row's own non-empty values win). Demo:
  `guide/media/_media.yaml` + `blocks/gallery/template.twig`.
- SVG uploads are sanitized *(≥ 0.11)*: scripts, `on*` handlers, embeds,
  external links and external CSS are stripped; a file that isn't valid SVG
  or declares DOCTYPE entities is rejected. SVGs placed by hand (or stored
  before 0.11) are not checked — run
  `php vendor/bin/console assets:sanitize-svg --dry-run`, then without it.
- Absolute URLs (`https://…`, `/…`) pass through unchanged.
- Use `|thumb` on every image you show at a fixed size. Markdown images are
  thumbnailed automatically.

## Streams and admin menu groups

- **Stream** = a page with `AllowedChildTemplates: article`; its template
  lists `child_pages(page.urlPath)`. New children may only use the listed
  templates.
- **Child order** *(≥ 0.18)*: `ChildOrder:` on the parent orders its
  children everywhere (admin, menus, `child_pages()`). A stream defaults to
  `date-desc`, newest first (date = `PublishedAt` → `PublishAt` → `Updated`
  → file mtime; undated last); other pages to `custom` (`Sort:`, then
  title). On the homepage it orders the top level. A hand-ordered stream
  needs `ChildOrder: custom` — `/guide` and `/catalog` have it. The order is
  part of the stream's definition, set in its front matter like
  `AllowedChildTemplates`: the admin's stream panel only shows it (date and
  title orders let an editor flip the direction of their own view, *≥ 0.18.3*), and
  editors can drag records **only with `ChildOrder: custom`** (the first drag
  writes `Sort:` 10, 20…). The panel is one page of records rendered by the
  server, filtered by state, template, select fields (e.g. category) and
  title in the URL; in a custom stream an editor drags within the page or
  uses *Move to position…* *(≥ 0.20)*. It is a structure key (default-language file only). See
  `vendor/lexislav/station0/docs/ordering.md`.
- **Admin menu groups** (tabs in the admin sidebar, not the site menu): `Group: Catalog` (page front matter, whole subtree) and
  `group: Catalog` (`_collection.yaml`) share one admin tab. Optional
  `site/content/_groups.yaml`:
  ```yaml
  catalog: { label: Catalog, icon: "🗂️", roles: [editor] }
  ```
  `roles` limit the group's pages and collections for every admin action
  (edit, save, move, delete, upload, preview → 403; left out of the tree,
  search and lists) *(≥ 0.26; before, only the tab was hidden for pages)*.
  On top of the group: `Roles: chief-editor` in a page's front matter
  (whole subtree, nearest wins) and `roles: [chief-editor]` in
  `_collection.yaml` — both must pass.
  **A YAML error in a file with `roles` closes, not opens** *(≥ 0.60.16)*: a
  broken `_collection.yaml` leaves its collection, a broken `_groups.yaml` all
  grouped pages and collections, to admins only until it is repaired;
  `app.log` names the file. Check both after editing them by hand. See
  `vendor/lexislav/station0/docs/admin-access.md`.

## Admin dashboard *(≥ 0.65)*

Cards on top, boxes below. A section gives itself a card: `NewLabel: New
article` in a page's front matter (usually a stream), `new_label: New banner`
in a `_collection.yaml`; a map gives one per admin language
(`NewLabel:` / `  cs: Nový článek` / `  en: New article`). When you build a stream
or a collection editors add to often, set it. `newlabel` is a reserved field name.

Everything else goes in `site/content/_dashboard.yaml`, or admins do it with
**Adjust** on the dashboard:

```yaml
actions:                    # exactly these cards, in this order
  - page: /blog
  - collection: banners
  - new-page                # built in: new-page, page-count, users
  - link: https://example.com/manual
    label: Manual
boxes:                      # exactly these boxes, in this order
  - core:review             # core:review, core:drafts, core:recent, core:upcoming
  - core:recent
  - box: analytics:most-read
    size: third             # third | half | full
    settings: { stream: /blog, period: 30d, count: 5 }
  - analytics:traffic
hidden: ['core:upcoming']   # left out on purpose; a box in neither list is offered as "new"
roles:
  contributor: { boxes: ['core:drafts'] }   # for people with this highest role
may_adjust: [editor]        # roles that may keep a version of their own
```

No file = the default dashboard. The file only chooses among what each user
may do; it grants nothing. Moves and renames in the admin rewrite its paths;
after a move by hand, change them yourself. On a site deployed from Git, *Adjust*
on the live site changes this file there. See
`vendor/lexislav/station0/docs/dashboard.md`.

## Admin roles

`admin` ⊃ `chief-editor` *(≥ 0.25)* ⊃ `editor` ⊃ `contributor` *(≥ 0.52)*,
plus `member` (public site only). A check for a role passes for the roles above it: `roles: [editor]`
on a task or menu group, plugin pages for `editor` and `admin.roles` also
admit chief editors. A chief editor adds **Users** (never admins), every
redirect rule and clearing the search log; settings stay with admins.
`php vendor/bin/console user:create <user> <email> chief-editor`.

Contributors *(≥ 0.52)* write but never publish: they create pages and
collection items as drafts and **Submit for review** (`Status: pending` —
in review, never live, like a draft); editors and above **Publish** or
**Return to author** with a note, from *Waiting for review* on the
dashboard (count in the sidebar) and an e-mail. A contributor edits only
their own entries (`CreatedBy:` = account id, written on create; content
without it is nobody's) while every language is draft / in review; live
content is read-only to them, other people's drafts hidden, no
reordering. `CreatedBy` / `ReviewNote` are reserved keys — don't name page
fields so. Events `page.submitted|approved|returned` (+
`collection.item.…`) for tasks. A site with its own `admin.roles` list
must add `contributor`. See `vendor/lexislav/station0/docs/admin-access.md`
→ "Contributors and review".

Pending revisions *(≥ 0.57)*: a contributor's save of their own **live**
entry is stored as a proposal next to it — `<content file>.pending.txt`
(`page.pending.en.txt`, `item.pending.txt` …) — and the live file stays
as it is until an editor publishes it from the form's diff card (or
returns / discards it). Proposal files are never content files: the
index, search, relations, sitemap and `/media` skip them. Don't create or
edit them by hand, and don't name a template `pending`.

Content history *(≥ 0.61)*: every save that changes the text of a page or
item keeps the version it replaced — *History* on the edit form compares
field by field, inside blocks too *(≥ 0.66)*, and restores (never status,
dates, address, template or order; a restore can be undone the same way). On by default, 20 versions per entry and language:
`"history" => ["keep" => 20]` in `site/config.php`, `false` = off. A save that
changes nothing makes no version. Tasks saving through the repositories are
recorded; a file edited by hand only with the next save that changes it — for
hand edits rely on Git. Stored in `writable/history/`: back it up, keep it on
deploys, don't edit it. Deleting a page deletes its history; images have
none. See `vendor/lexislav/station0/docs/content-history.md`.

Accounts *(≥ 0.68)*: a name in *Users* opens the account — name, e-mail, role,
**suspend** / restore (no sign-in anywhere, nothing deleted; console
`user:suspend|user:restore <user>`), delete. Prefer suspending. An admin can
**sign in as** another user (never another admin): the admin as an editor, or the
site as a member for up to an hour; what is saved is saved under that user's
name. In a site action or template such a member visit is
`$ctx->visitor()->isImpersonated()` / `visitor.impersonated`. Event
`user.deleted` (`user_id`, `email`, `username`, `roles`, `by`): when a site keeps
data about people (form entries…), add a task that erases it. See
`vendor/lexislav/station0/docs/admin-access.md` → "Managing accounts".

Two-factor sign-in *(≥ 0.41)*: each admin account can add an
authenticator-app code (TOTP) on its profile, with one-time recovery codes.
`ADMIN_REQUIRE_2FA=true` (or roles: `admin,chief-editor`) in the production
`.env` makes it mandatory (`"admin" => ["require2fa" => …]` in `site/config.php`) (those accounts reach only their profile until it's on). A locked-out
user: *Two-factor sign-in → Turn off* on the account's screen in *Users*, or
`php vendor/bin/console user:2fa-reset <user>`. Accounts with 2FA can't sign in
at the public `loginPath` (`login.error` = `two_factor`). *(≥ 0.42)* The
secrets are stored encrypted: key `TWO_FACTOR_KEY` in `.env`, else
`writable/2fa.key` (generated) — move it with the site, keep it out of
database backups; without it only recovery codes sign in. The profile also
makes new recovery codes, the owner is e-mailed when 2FA changes, and a
password change signs out other devices. *(≥ 0.44)* The code step offers
*Trust this device for 30 days*: that browser then asks the account for the
password only (`"admin" => ["trustDays" => 30]`, 0 = off). A password
change, 2FA off / reset or new recovery codes end it; the profile lists
trusted browsers with *Forget*. See
`vendor/lexislav/station0/docs/admin-access.md`.

## Members-only access *(≥ 0.9)*

Off by default. In `site/config.php`:

```php
'access' => [
    'mode'      => 'members',        // or 'public' + `Access: members` on a section
    'public'    => ['/', '/info/*'],
    'redirect'  => '/',
    'loginPath' => '/login',         // member sign-in routes; template site/templates/login.twig
],
```

Per page / section: `Access: members` or `Access: public` in front matter
(inherited by subpages). Templates get `visitor` (`authenticated`, `member`,
`staff`, `label`, `email`) and `access` (`loginPath`, `logoutPath`, …).
Sign-out is a POST with the `csrf` fields. Member accounts:
`php vendor/bin/console user:create <user> <email> member`.
*(≥ 0.68)* Members delete their own account with a POST to `access.deletePath`;
`login.twig` shows the form when `login.canDelete` (password field when
`login.deleteNeedsPassword`). A site made earlier copies the form and the new
`login.error` / `login.notice` texts from the skeleton's `login.twig`.
*(≥ 0.68.2)* They change their own e-mail address the same way
(`access.emailPath`, `login.canChangeEmail`, `login.emailNeedsPassword`): the new
address gets a link to a page with a confirm button, the old one a notice. Copy
**both** the form and the `login.confirmEmail` part; without the second the link
opens a page with nothing to confirm. Own mail texts:
`site/templates/emails/email-change.twig`, `email-changed.twig`.

## Site actions — handling forms *(≥ 0.9)*

`site/actions/<name>.php` returns `['path', 'methods', 'access', 'handler']`;
see `site/actions/_example.php`. Every POST form must include the CSRF
fields:

```twig
<form method="post" action="/contact/send">
  <input type="hidden" name="{{ csrf.nameKey }}" value="{{ csrf.name }}">
  <input type="hidden" name="{{ csrf.valueKey }}" value="{{ csrf.value }}">
  …
</form>
{% set st = action_state('contact') %}{% if st.sent ?? false %}Thanks!{% endif %}
```

The handler gets `ActionContext`: `input()`, `state()->flash()`,
`throttle()->hit(key, max, seconds)`, `mail()`, `pages()`, `collections()`,
`visitor()`, `redirect('/path')`, `back()`, `render()`, `json()`.

## Site tasks — scripts and hooks *(≥ 0.8)*

`site/tasks/<name>.php` returns `['label', 'roles', 'params', 'on', 'run']`;
see `site/tasks/_example.php` and README → *Site tasks & hooks*. Keep the
file's top level free of side effects (it is loaded for every admin page);
do the work in `run`. Save content through `$task->collections()->save()` /
`$task->pages()` so computed titles and the cache stay right.

```bash
php vendor/bin/console task:list
php vendor/bin/console task:run <name> --param=value --flag
```

Hooks: `'on' => ['page.saved:/blog', 'collection.item.*:products']`.
Scheduled publishing / expiry: `'on' => ['visibility.changed']` *(≥ 0.15.6)*
(`$task->event('pages')`, `$task->event('items')`).
Multilingual sites: `$task->event('lang')` is set only when the event is about
a translation *(≥ 0.60.5, pages and items alike)* — no `lang` = the default
language; don't compare it with the default language's code.

## Languages *(≥ 0.11)*

`"languages" => ["cs" => [...], "en" => [...]]` in `site/config.php` (first =
default, no prefix; others under `/en/…`). A translation is
`<content file>.<code>.txt` next to the page (`page.en.txt`), merged over the
default file; `Slug:` there gives the page its own URL segment. Link with
`url(page)` / `url('/path')` — `page.urlPath` is the folder path, the same in
every language, so use it for lookups and comparisons only. Editor-typed
link fields go through `url()` too *(≥ 0.11.1)*: external URLs, `/media`,
`/thumb`, admin paths, relative links and `#…` are returned unchanged. Globals: `lang`,
`languages`; site strings: `t('key')` from `site/lang/<code>.yaml`. See
`vendor/lexislav/station0/docs/multilingual.md`.

- Structure keys (`Template`, `Sort`, `ChildOrder`, `AllowedChildTemplates`, `Group`,
  `Listing`, `Cascade`, `Access`) always come from the default file;
  `Status` and the publish dates can differ per translation.
- Manifest fields with `translate: false` (price, image) are edited on the
  default tab and read from the default file in every language.
- Untranslated page: `"languageFallback" => "404"` (default) → 404 in that
  language and left out of its listings; `"content"` → default text,
  `page.translated` false.
- Redirect rules without `lang` match the folder path in every language;
  `lang: en` scopes a rule to English requests (`from` / `to` are then
  English public paths without the prefix; not with `force`).
- Collections *(≥ 0.12)*: `item.en.txt` next to `item.txt`, merged the same
  way; `Sort` and `_collection.yaml` fields with `translate: false` come from
  `item.txt`. `collection()` / `collection_item()` follow the current
  language ("404" fallback leaves untranslated items out). In tasks:
  `$task->collections()->in('en')`.
- Blocks *(≥ 0.13)*: `translate: false` in `schema.yaml` — taken from the
  default body's block at the same index and type; a list with a shared
  subfield follows the default list (gallery: shared `src`, translated
  `alt` / `caption`). Keep block order equal across languages.
- `"languageDetect" => true` *(≥ 0.13)*: `/` → 302 to the best
  `Accept-Language` match (not for clicks from the site itself).
- Translation tabs in the admin have **Show original** *(≥ 0.44.3)*: each
  translatable input shows the default-language value under it, read-only
  (blocks paired by position and type, list rows by index).

## Plugins *(≥ 0.10, experimental)*

Optional features are enabled in `site/config.php` under `"plugins"`: a short
name loads a plugin bundled with Station0, a class name one from a Composer
package; unlisted plugins are never loaded. Don't write a plugin for a single
site — site actions, tasks and templates cover that; plugins are for features
shared between sites. `php vendor/bin/console plugins:list` shows what is
enabled; failures are in `writable/logs/app.log` (`Plugin '…' skipped`).

Keep `{{ head_tags() }}` in the `<head>` of `layout.twig` *(≥ 0.14)*: plugins
print their tags there (empty without them). Plugins may add their own field
sections to the page form, stored in front matter under their prefix
(`Seo_description`); don't name template page fields with a plugin prefix.
Such a section stands on the *SEO & sharing* tab unless the plugin places it
elsewhere *(≥ 0.68.4)*: `pageFields(…, placement: 'meta')` = right column,
`'content'` = first content tab (older versions skip a plugin that uses it).
A plugin can also prefill a template's own page field on the form of a **new**
page, depending on who is signed in *(≥ 0.67, `Registrar::fieldDefault()`)*,
e.g. the editor's author page; for the same value for everybody use the
field's `default`. See `vendor/lexislav/station0/docs/plugins.md` → "Field
defaults".

Admin CSP *(≥ 0.27)*: the admin runs inline scripts only with the request's
nonce (`script-src 'self' 'nonce-…'`). A third-party plugin's admin
template needs `<script nonce="{{ csp_nonce() }}">` and listeners instead of
`onclick=` / `onsubmit=` (or `data-confirm` on a form); without them its
panel or settings form silently stops working (CSP error in the browser
console). Site templates and public pages are not affected. See
`vendor/lexislav/station0/docs/plugins.md` → "Scripts in admin templates".

Plugin settings *(≥ 0.15.9)*: a plugin may let admins change some of its
options at `/admin/<plugin>/settings` (listed under **Settings → Plugins**).
The values are stored in `site/content/_plugins/<plugin>.yaml` (only those
that differ from the defaults). Precedence: plugin defaults ← saved settings
← `site/config.php` — a key set in the config wins and shows read-only in
the form, so leave an option out of the config when editors should own it.

Bundled `"seo" => [...]` *(≥ 0.15)* writes `<title>`, description, canonical,
OG / X cards and hreflang for pages, serves `/sitemap.xml` and `/robots.txt`
(AI policy `ai.training` / `ai.search`, also switchable at
`/admin/seo/settings` *(≥ 0.15.9)* unless `ai` is set in the config). `layout.twig` prints its own
`<title>` / hreflang only where the plugin doesn't (`seoPage`); keep the
`{% block title %}` in templates as that fallback. Page SEO values are the
`Seo_*` front-matter keys (form section "Search & sharing"); `Metatitle:`
stays the search title. Under the section a preview panel *(≥ 0.15.10)*
shows the search result and share card, puts the value used for each empty
field in as an "Auto: …" placeholder and measures Meta title / description
(≈580 / 920 px) — all from `{adminPath}/seo/resolve`, the same code as the
head tags. Don't add a static `public/robots.txt` — it hides
the generated one. `"indexnow" => true` *(≥ 0.15.6)* pings IndexNow
(Seznam, Bing …) on page saves / renames / moves / deletes and scheduled
publishing; key from env `INDEXNOW_KEY` or `writable/indexnow.key` (served
at `/<key>.txt`), never from local hosts; `console seo:indexnow --all`. See
`vendor/lexislav/station0/docs/seo.md`.

Bundled: `"redirects" => []` *(≥ 0.10.1)* — automatic 301s on slug change /
move, rules in `site/content/_redirects.yaml` (exact, `{slug}` / `{path*}`
patterns, regex, 410; `lang:` per language *(≥ 0.11)*), 404 log — with a
daily trend chart, referrers (links from your own site point to the page to
fix), folder clusters, bulk "Redirect selected" and CSV export *(≥ 0.17.2)*,
history kept `logDays` (90). *(≥ 0.65)* The log, its dashboard widget and
`redirects:404` show the misses of people; search engines and bots have filters
of their own (`--kind=people|engines|bots|all`). Rule list *(≥ 0.24)*: search, kind filter,
50 per page, hits + last hit of every rule (`countAll`, default true; *≥ 0.25.2*
per rule: *Count hits* in the form, `count: false`). A drag & drop move to
another parent asks the editor whether to add the redirect *(≥ 0.28.1,
`askOnMove`, default true)*; slug changes add it without asking.
Deleting a live page asks what its address does *(≥ 0.53, `askOnDelete`,
default true)*: redirect to the parent page (one 301 rule for the page and
everything below it), answer 410 Gone, or keep a 404; rules that led to the
page follow the choice. `"onDelete" => "gone"` changes the highlighted
choice (or, with `askOnDelete: false`, the one applied). Drafts are never
asked about.
Redirect old URLs with a rule there rather
than with a page or a site action. See
`vendor/lexislav/station0/docs/redirects.md`.

Bundled: `"analytics" => []` *(≥ 0.21)* — cookieless visitor statistics
that need no consent banner: page views counted on the server after the
response (no cookies, no storage API, no IP or user agent stored; a daily
salted hash tells visitors apart within a day). Bots, prefetches,
`Sec-GPC` / `DNT`, signed-in editors and `excludePaths` are not counted.
`collect: server` (default, no script) | `beacon` (script only — HTML served
from a CDN / proxy cache) | `both` (+ time on page); the script comes through
`{{ head_tags() }}`. Admin **Tools → Traffic** (periods with comparison,
click-to-filter, CSV), a "Traffic" dashboard widget, a *Most read* box per
section *(≥ 0.65, added with Adjust)*, a "Traffic (30 days)"
panel on the page form, optional tree badges (`badges: true`). Data in
`writable/analytics.sqlite` (raw hits `rawDays` 30, daily rollups
`retentionMonths` 25); console `analytics:rollup|stats|export|purge`. When
you turn it on, add the privacy-policy text (CZ / EN) from
`vendor/lexislav/station0/docs/analytics.md` to the site. Demo topic
`/guide/analytics`. *(≥ 0.37)* With `both` the reports count only views the
script confirmed (bots posing as browsers don't run it; the rest is one
"probably bots" line, `?views=all` includes them); `server` / `beacon`
*(≥ 0.38)* leave out visits at a machine's pace (20+ pages at an even,
few-second rhythm) the same way. The beacon `/_s0/a` takes at most 120
requests a minute and 5 000 beacon views a day per network *(≥ 0.39)*. Behind a proxy set the
core `"proxy"` key (recipe below); the Traffic page warns when it's missing.
The analytics `ipHeader` option is deprecated.

Bundled: `"feed" => []` *(≥ 0.58)* — RSS 2.0 / Atom feeds: every live
stream gets `<stream>/feed.xml` (per language under its prefix), `/feed.xml`
the newest entries of all; entries are the anonymous view (live, listed, no
members-only), newest first, with summary (`perex` / `summary` field, else
the text's start) or `fullContent`, author, image enclosure. Autodiscovery
`<link rel="alternate">` via `{{ head_tags() }}`, Twig `feeds(page)` (a
compile error when the plugin is off — remove such loops with it), ETag /
304, console `feed:list` / `feed:show`. A stream that also allows an
overview template lists it too: name the feed instead —
`"feeds" => [["source" => "/blog", "template" => "article"]]` (the demo).
For a WordPress move, redirect `/feed` to the new feed with a rule. See
`vendor/lexislav/station0/docs/feed.md`.

## Recipes

- **New page type:** `site/templates/<t>.twig` (+ optional `<t>.blocks.yaml`
  with `fields`), then create the page in the admin or as
  `site/content/pages/<slug>/<t>.txt`.
- **Blog / news:** a parent page with `AllowedChildTemplates: article`, a
  `blog.twig` listing `child_pages(page.urlPath)`, an `article.twig`.
- **Perex / intro with formatting** *(≥ 0.33)*: `type: markdown` page field
  (demo: `article.blocks.yaml` perex) — print `{{ fields.perex }}` in a
  `<div>` (it brings its own `<p>`); `.text` where plain text is needed.
  `format: inline` *(≥ 0.43)* for bold / italic / `code` / link only (no headings,
  lists, images), `tools: [bold, italic, link]` *(≥ 0.48)* for fewer
  buttons still (the demo perex). Keep a `textarea` for text that must
  stay plain (meta description, attributes).
- **Reusable snippets / banners:** a collection + `collection()` in
  `layout.twig` or a block.
- **Pick a related item in a block:** a `select` with
  `options_from: collection:<name>`, then `collection_item('<name>', block.field)`.
- **Contact form:** a site action + a form with `csrf` fields +
  `action_state()`.
- **Gate a section:** `Access: members` on the section's root page and
  `access.loginPath` in config.
- **Paged / filtered listings** *(≥ 0.18)*: `pages({parent: page, template:
  'article', sort: '-publishedat', limit: 10, page: query.page ?? 1})`, pager
  from `.page` / `.pageCount` / `.hasNext`; filters with `where`. Don't load
  `child_pages()` and filter in Twig for large sections.
- **Filter with counts** *(≥ 0.30)*: add `facets: ['category', 'tags']` to
  the listing's `pages({...})` and print `articles.facet('category', value)`
  ("Reviews (382)") — one query, each facet counted under the other
  filters only. `count: true` = `.total` without items. Never run one
  `pages()` per filter value. Recipe: `docs/content-query.md` → "Filter
  with counts".
- **"Articles in this category" / "what links here"** *(≥ 0.18)*:
  `referrers(item, {kind: 'page', template: 'article'})` or
  `pages({references: item, via: 'categories'})` — no hand-kept lists.
  Editors see the same as a **Used by** card on the edit form (and a
  warning before deleting a referenced page / item).
- **Site search** *(≥ 0.17)*: a page with a `search.twig` calling
  `search(query.q, {limit, offset})` (`query` = GET parameters) and a GET
  form with `name="q"`; print `r.titleHtml` / `r.snippet` as they are
  (escaped, `<mark>`). `search: false` on a schema field leaves it out;
  `search: true` in `_collection.yaml` makes its items searchable.
  `php vendor/bin/console search:rebuild` in deploy scripts of large sites.
  `"search" => ["log" => true]` *(≥ 0.17.1)* counts visitors' queries (words
  only) for the admin's **Tools → Search log**; `{log: false}` skips a call.
  *(≥ 0.60.18)* Bots and tools (`curl`, uptime monitors, Lighthouse, headless
  browsers), requests without `Accept-Language`, prefetches and signed-in
  admin users are not counted — to test the log, search signed out in a
  normal browser.
- **Typography** *(≥ 0.32)*: `"typography" => true` (or `"cs"`, or per
  language `["cs" => ["numbers" => true], "en" => false]`) gives rendered
  Markdown the language's quotes, non-breaking spaces and dashes; print
  titles and plain fields with `|typo`. Output only — never "fix" stored
  content by hand or in a task. `vendor/lexislav/station0/docs/typography.md`.
  A lone word on a paragraph's last line depends on the screen width, so it
  is CSS, not a typography option: `body { text-wrap-style: pretty; }` in
  `site.css` (the longhand, so `white-space: nowrap` keeps working).
  Text that must stay as typed (figures, part numbers) *(≥ 0.55)*:
  `typography: false` on a `markdown` field (block schema, manifest, list
  sub-field), `textBlock: { typography: false }` in a template manifest for
  its text blocks, `{{ x|markdown(typography: false) }}` for one call
  (collection fields: `|markdown(item, typography: false)`).
- **Behind a proxy** *(≥ 0.37)* (shared hosting such as Forpsi / Wedos,
  Cloudflare, a load balancer): `"proxy" => ["trusted" => "auto"]` in
  `site/config.php` (private / loopback proxies; or a list of CIDRs, e.g.
  Cloudflare's ranges with `"ipHeader" => "CF-Connecting-IP"`; `"*"` only
  when the site is reachable through the proxy alone). The client address
  is then read from `X-Forwarded-For` right to left — never trust the
  header's first value yourself; in site actions use `$ctx->ip()`, in PHP
  `\Station0\Support\ClientIp::fromRequest($request)`. https comes from
  `X-Forwarded-Proto`. See `vendor/lexislav/station0/docs/routing.md` →
  "Behind a proxy".
- **Shared hosting / network storage** *(≥ 0.40)*: when `app.log` shows
  `disk I/O error`, `database is locked` or `file is not a database` for
  `relations.sqlite` / `search.sqlite` / `analytics.sqlite` /
  `redirects.sqlite` (usually in
  bursts of parallel crawler requests), the web root is likely on network
  storage, where SQLite's WAL mode does not work: set
  `"sqlite" => ["journal" => "delete"]` (optionally `"busyMs" => 2000`).
  Visitors never get a 500 from it — a busy store answers empty for that
  request — but relations and search miss results meanwhile. See
  `vendor/lexislav/station0/README.md` → "Shared hosting / network storage".
  `php vendor/bin/console sqlite:check` *(≥ 0.41.2)* tests WAL on the
  site's storage, names its file system and counts those errors in
  `app.log` — run it on the server and use the setting it prints.
  Before 0.60.18 every full rebuild of the search index (an update that
  changes its format, an edited schema) left a larger file, which made
  searches for common words slower on such storage; after updating, run
  `php vendor/bin/console search:rebuild` once to shrink it.
  *(≥ 0.64)* Damaged `analytics.sqlite`, `redirects.sqlite` and
  `search-log.sqlite` are found by a daily check and repaired after a response;
  the file as it was stays as `<file>.before-repair-<date>` or
  `<file>.damaged-<date>`, with a line in `app.log`. Statistics that can't be
  repaired safely are kept and counting stops (the Traffic page says so) —
  never delete that file, repair a copy. `journal: delete` does not replace
  working file locks. `writable/db.sqlite` (accounts) is only checked, never
  repaired: back it up. Check every database with `sqlite:check` or in the
  admin at *Settings → Databases*.
  *(≥ 0.68.1)* While other processes still write to the file, or on network
  storage, the repair pauses the writes for a minute or more (views, misses and
  searches of that time are not counted) and the next write does it. A repair
  that fails comes back after 5 and 30 minutes; after the third failure nothing is
  written for up to 24 hours, and the admin and `app.log` say so. By hand: pause
  the writes, download the file, `php vendor/bin/console sqlite:repair
  <copy.sqlite>` (it refuses the site's own files), upload — steps in
  `vendor/lexislav/station0/docs/analytics.md` → "Repair by hand".
- **Links:** build them with `url(page)` — every page has one canonical URL
  (lower-case, no trailing slash) and other spellings cost a 301 *(≥ 0.15.4)*.
- **Forms and caching:** printing `csrf.name` / `csrf.value` starts a session
  and makes the page `private, no-store` *(≥ 0.15.5)*. Fine on a form page;
  in `layout.twig` wrap such a form in `{% if visitor.authenticated %}`.
  Output that changes without a content change (time, outside data) needs
  `"httpCache" => false` in `site/config.php`.
- **Content index** *(≥ 0.16)*: listings come from
  `writable/cache/content-index.php` (front matter only; bodies are read on
  use). Default `"index" => ["check" => "mtime"]` sees hand edits on the next
  request; with `"version"` run `php vendor/bin/console cache:clear` after
  editing files by hand and in deploy scripts. `index:rebuild` re-reads
  everything. See `vendor/lexislav/station0/docs/content-index.md`.

## Verify your work

1. `php vendor/bin/console cache:clear`
2. Start the server (above) and request the pages you touched — expect 200,
   or the 404 / 410 you intended.
3. Open the admin (`/admin`) and open the edit form of an affected page or
   item: the fields / blocks you declared must appear. A YAML error in a
   template manifest makes its fields disappear without a message on the
   page — re-check the indentation. One in a block's `schema.yaml` locks that
   block in the form and leaves it out of the page; `app.log` names the file
   *(≥ 0.60.15)*.
4. After making a field `required` or importing content:
   `php vendor/bin/console fields:check` *(≥ 0.19.1)* lists published
   content that misses it.
5. Errors: `writable/logs/app.log`; set `DEBUG=true` in `.env` for details.

## Further reading

- [README.md](README.md) — full, human-oriented guide (same topics, more examples).
- `vendor/lexislav/station0/docs/visibility.md` — publication, scheduling, inheritance.
- `vendor/lexislav/station0/docs/ordering.md` — `ChildOrder`, dragging in the admin, the `order` argument *(≥ 0.18)*.
- `vendor/lexislav/station0/docs/routing.md` — canonical URLs (301s), host / HTTPS rules, HTTP caching and sessions.
- `vendor/lexislav/station0/docs/content-index.md` — the content index, `index.check`, deploy step.
- `vendor/lexislav/station0/docs/plugins.md` — plugin config and API.
- `vendor/lexislav/station0/docs/redirects.md` — the redirect manager.
- `vendor/lexislav/station0/docs/seo.md` — the SEO plugin.
- `vendor/lexislav/station0/docs/analytics.md` — the analytics plugin, privacy-policy texts *(≥ 0.21)*.
- `vendor/lexislav/station0/docs/feed.md` — RSS / Atom feeds *(≥ 0.58)*.
- `vendor/lexislav/station0/docs/multilingual.md` — languages, translations, slugs.
- `vendor/lexislav/station0/docs/media.md` — uploads, limits, the image field, shrinking, `_media.yaml`.
- `vendor/lexislav/station0/docs/admin-access.md` — roles, contributors and review, two-factor sign-in, trusted devices.
- `vendor/lexislav/station0/docs/dashboard.md` — dashboard cards, boxes, *Adjust* *(≥ 0.65)*.
- `vendor/lexislav/station0/docs/content-history.md` — previous versions: what makes one, restoring, storage *(≥ 0.61)*.
- `vendor/lexislav/station0/docs/content-query.md` — `pages()`, `where`, facets, relations.
- `vendor/lexislav/station0/docs/search.md` — full-text search, the search log.
- `vendor/lexislav/station0/docs/required-fields.md` — `required` / `min` and `fields:check`.
- `vendor/lexislav/station0/docs/editor-paste.md` — clean paste, paste as blocks, importing remote images.
- `vendor/lexislav/station0/docs/typography.md` — typography rules and opting out.
- `vendor/lexislav/station0/README.md` — library README (select options, thumbnails, access, actions in depth).
- `vendor/lexislav/station0/CHANGELOG.md` — what each version added.
- `vendor/lexislav/station0/CLAUDE.md` — core internals; only needed when a
  question can't be answered from the files above.

## Developing against a local Station0 clone

To test unreleased core changes, point Composer at a local clone (don't
commit this):

```json
"repositories": [{"type": "path", "url": "../station0"}],
"require": {"lexislav/station0": "*@dev"}
```

then `composer update lexislav/station0`.
