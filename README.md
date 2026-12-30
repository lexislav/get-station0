# get-station0

Starter kit for **[Station0](https://github.com/lexislav/station0)**, a lightweight flat-file CMS for PHP 8.4+.

Your pages are plain text files in `site/content/`. There are no database migrations and the whole site is Git-friendly. A small SQLite file holds what isn't content: user accounts, member sign-ins, rate limits and — with the redirects plugin — the 404 log (see [What's in the database](#whats-in-the-database)). Editors get a friendly admin with a block-based page builder, and web designers work with plain Twig templates and a few YAML files.

This repository is the **project skeleton**. The CMS itself (`lexislav/station0`) is installed into `vendor/` and updated independently, so your site files are never touched by an update.

---

- [Why PHP?](#why-php)
- [Quick start](#quick-start)
- [What's inside](#whats-inside)
- [Content: pages](#content-pages)
- [Templates](#templates)
- [Blocks (the page builder)](#blocks-the-page-builder)
- [Template manifest: fields, blocks, restrictions](#template-manifest-fields-blocks-restrictions)
- [Streams (blogs, news, listings)](#streams-blogs-news-listings)
- [Collections (headless content)](#collections-headless-content)
- [Media & uploads](#media--uploads)
- [Field types reference](#field-types-reference)
- [Twig reference](#twig-reference)
- [Users & roles](#users--roles)
- [Members-only access](#members-only-access)
- [Site actions (forms)](#site-actions-forms)
- [Site tasks & hooks](#site-tasks--hooks)
- [Configuration](#configuration)
- [Command line](#command-line)
- [Deployment](#deployment)
- [Updating Station0](#updating-station0)

---

## Why PHP?

For a site made of content that editors change, PHP is still the simplest thing to run:

- **Runs on ordinary hosting.** Any host with PHP 8.4.1+ and SQLite will do, from cheap shared hosting to your own server. There is no Node process to keep alive and no platform to be tied to.
- **No build step.** Edit a template or save a page, reload, and it's live. There is no bundler and no redeploy to fix a typo.
- **The disk stays.** Station0 keeps content, uploads and SQLite as files next to the code. Serverless platforms such as Vercel don't keep files written at runtime, so the same site there needs a database, file storage and often a hosted CMS, each a separate service.
- **Little to maintain.** One `composer update`, no `node_modules`. Each request starts clean, so a failed one doesn't take the site down.

**Choose Node.js / Next.js on Vercel or similar instead** when you build an application rather than a site: a rich client-side interface, realtime features, traffic that needs scaling on demand or rendering close to users worldwide, or a team that already works in React. You can still use JavaScript here: add any script or bundled front end to `public/assets/`.

---

## Quick start

**Requirements:** PHP ≥ 8.4.1 with the `pdo_sqlite` extension, and Composer.

```bash
composer create-project lexislav/get-station0 mysite
cd mysite
php -S localhost:8080 -t public public/index.php
```

1. Open <http://localhost:8080>. The demo site is there.
2. Open <http://localhost:8080/admin>. The first visit shows a **setup form** that creates the first admin account. Once a user exists, the form disables itself.
3. Edit a page in the admin, save it, and reload the site.

`composer create-project` copies `.env.example` to `.env` for you. Start the dev server from the project root.

### Demo site or a blank one

At the end of `composer create-project` you're asked: *Start with a blank site
instead? [y/N]*. Keep the demo for a first look — it documents itself. Without
a terminal (`--no-interaction`, CI) the demo stays. To skip the question:

```bash
STATION0_BLANK=1 composer create-project lexislav/get-station0 mysite   # blank site
STATION0_BLANK=0 composer create-project lexislav/get-station0 mysite   # demo, no question
```

A demo install also gets **fictional statistics**, so the analytics and
redirects plugins have something to show: two years of traffic (Tools →
Traffic, the dashboard widget, each page's Traffic panel) and a 404 log with
a trend, referrers and folder clusters. They come from the **`demo-stats`**
task, written through the plugins' own storage (no IPs or user agents).
Seed again, or start over, at any time:

```bash
php vendor/bin/console task:run demo-stats --dry_run
php vendor/bin/console task:run demo-stats --replace   # deletes ALL statistics and the 404 log first
```

Without `--replace` existing data is left alone. `STATION0_DEMO_STATS=0` skips
the seed at install; a blank site never gets it.

Once you know the system, remove the demo with the **`wipe-demo`** task
(admin → *Tasks* → *Wipe the demo*, or the console). Try a dry run first:

```bash
php vendor/bin/console task:run wipe-demo --dry_run
php vendor/bin/console task:run wipe-demo --confirm=WIPE --remove_tool
```

It removes the demo pages, collections, block types (all but `text`, `image` and `video`), page
templates, the contact action, the demo task `log-blog-saves`, the redirect
rules and menu groups, the `demo-stats` task; empties the traffic statistics
(`writable/analytics.sqlite`) and the 404 log (`writable/redirects.sqlite`;
seeded or not — they describe the demo pages); drops the content history of
the removed pages; resets `layout.twig`, `404.twig`, `410.twig` and
`site.css` to plain versions; creates a one-line homepage
(`site/content/pages/page.txt`); turns the demo's `/login` page off in
`site/config.php` and clears the cache. User accounts, `.env`, `vendor/`, the
plugins and `content-report` stay. Demo files you changed are kept (`--force`
removes them too) and files you added are never touched — the list of demo
files with their original hashes is `site/tasks/_wipe-demo/manifest.php`.
`--remove_tool` deletes the task itself afterwards (a blank site from
`create-project` comes without it).

---

## What's inside

```
mysite/
├── public/                 ← web root (index.php, .htaccess, assets/)
│   └── assets/site.css
├── site/
│   ├── config.php          ← app configuration
│   ├── content/
│   │   ├── pages/          ← the page tree (one directory per page)
│   │   └── collections/    ← headless content (banners, shared blocks…)
│   └── templates/
│       ├── layout.twig     ← base layout
│       ├── page.twig       ← one file per page template
│       ├── blog.twig, article.twig, …
│       └── blocks/         ← page-builder block types
│           ├── text/, image/, video/, gallery/, callout/, quote/, faq/
│           └── features/, person/, related/, shared/   (the Layout block `columns` is built in)
├── writable/               ← cache, sessions, logs, history, db.sqlite (created automatically)
├── vendor/                 ← Station0 core + dependencies
└── .env                    ← environment settings
```

**Demo content** explains itself: every page describes the feature it is
built with, and **`/guide`** walks through all of them in order.

| URL | Template | Shows |
|---|---|---|
| `/` | `home` | Hero from **page fields** (claim, picture, requirements), Markdown body, a map of the demo |
| `/guide` | `guide` | A stream of `topic` pages, one per feature; lists them with `page_fields()` |
| `/guide/admin` | `topic` | A tour of the admin: sidebar, page tree, page editor and its right column (page files, Used by), edit conflicts, ⌘K, profile and dark mode |
| `/guide/editor-layout` | `topic` | Arranging the edit form: `tabs:`, `section: meta`, `width:`, `type: info`, block `icon:` |
| `/guide/visibility/…` | `page` | Draft, scheduled, expired, archived, unlisted, nav-hidden pages, `Cascade: false` |
| `/guide/media` | `topic` | Page-local images, `thumb` / `thumb_srcset`, Markdown images, the image field, shrinking uploads, alt / caption / copyright per file (`_media.yaml`, `image_meta()`) |
| `/guide/plugins` | `topic` | Turning plugins on, `head_tags()`, plugin fields, plugin settings in the admin, `plugins:list` |
| `/guide/seo` | `topic` | The SEO plugin: head tags, page fields and previews, sitemap, robots.txt / AI policy, IndexNow |
| `/guide/multilingual` | `topic` | Translations, `translate: false`, translated slugs, `t()`, per-language redirects |
| `/work` | `blocks` | The page builder — one block of each type, the Layout block (`columns`) included |
| `/catalog`, `/catalog/…` | `catalog`, `product` | **Page fields** of every type, an arranged editor (tabs, right column, widths, an info box), a stream, `Group: Catalog` |
| `/blog`, `/blog/…` | `blog`, `article` | A **stream**; `PublishedAt`, `Author`, a perex field, a scheduled article, **categories** (`blog-categories` collection, `/blog/categories`) |
| `/studio` | `showcase` | Content pulled from **collections** (`people`, `shared-blocks`, `categories`) |
| `/members` | `page` | `Access: members` — sign-in at `/login` (`login.twig`) |
| `/contact` | `contact` | A **site action** form (`site/actions/contact.php`), `blocks: false` |

**The admin** (`/admin`) edits the same files. Beyond the page tree and the edit forms it has a *Waiting for review* queue on the dashboard for editors (*station0 ≥ 0.52*), **⌘K / Ctrl+K** quick search over every page and item (drafts and all languages included), a **Files** card in the page editor's right column (upload, copy a file's bare name), a **Used by** card on pages and items that others point at, a guard against **edit conflicts** (a save over someone else's newer change is refused, with *Overwrite* or *Reload*), and a **profile** page (your name at the bottom of the sidebar) with password change and **Appearance: System / Dark / Light**, and two-factor sign-in (*station0 ≥ 0.41*). On a wide monitor the admin grows with the window (*station0 ≥ 0.60*). `/guide/admin` is the tour.

Also: the banner bar above the header (`banners` collection), two site tasks
(`content-report`, the hook `log-blog-saves`), and the redirects plugin with
example rules in `site/content/_redirects.yaml` (try `/history`, `/old-offer`).

---

## Content: pages

Every page is a directory under `site/content/pages/`. The directory name is the URL slug, and the page tree is the directory tree:

```
site/content/pages/
├── home.txt                  → /             (template "home")
├── guide/
│   ├── guide.txt             → /guide         (template "guide")
│   └── media/
│       ├── topic.txt         → /guide/media   (template "topic")
│       └── lake.jpg          ← an image that belongs to this page
└── blog/
    ├── blog.txt              → /blog          (template "blog")
    └── editing-basics/
        └── article.txt       → /blog/editing-basics
```

The content file is named after the page's **template** (`page.txt`, `blog.txt`, `article.txt`…), and `site/templates/<template>.twig` renders it.

A content file is **front matter**, then `---`, then the **body**:

```
Title: Editing content the flat-file way
Status: published
PublishedAt: 2026-05-10 09:00
Author: Station0 Team
Sort: 10
---

The body: Markdown, or a YAML list of blocks (see below).
```

| Key | Meaning |
|---|---|
| `Title` | Page title (required) |
| `Metatitle` | Optional `<title>` override |
| `Template` | Template name (also implied by the file name) |
| `Status` | `draft` / `pending` (in review, never live, *station0 ≥ 0.52*) / `published` / `archived` (older files: `Published: true/false`). Drafts and pages in review are 404 on the site, archived pages 410 Gone; all stay in the admin. |
| `PublishAt` / `ExpireAt` | `Y-m-d H:i` in the site `timezone`. A published page is scheduled until `PublishAt` and gone (410) from `ExpireAt`. |
| `PublishedAt` | `Y-m-d H:i`. The date shown to readers (and used for sorting). In older files without `PublishAt`, a future date still schedules the page. |
| `Listing` | `listed` (default) / `nav-hidden` (live, not in menus) / `unlisted` (live, URL only — not in menus or `child_pages()`) |
| `Cascade` | `false` = when this page is not live, its subpages stay live. By default a hidden page hides its whole subtree. |
| `Author`, `Updated` | Informational; `Updated` is set on save |
| `Sort` | Order among siblings (lower first; otherwise alphabetical) when the parent's order is `custom`. Drag & drop in the admin sets it. |
| `AllowedChildTemplates` | Turns the page into a **stream** (see below) |
| `ChildOrder` | *(station0 ≥ 0.18)* Order of this page's children: `date-desc` / `date-asc` / `title-asc` / `title-desc` / `custom` (`Sort`, then title). Default: `date-desc` for a stream, `custom` otherwise. On the homepage it orders the main menu. See [ordering](#ordering-the-children). |

Any other key you add (for example `Subtitle: …`) is kept and available in Twig as `page.extra.subtitle`. Keys are case-insensitive and lower-cased on read. For fields that editors should manage, use [page fields](#page-fields).

You can edit these files by hand, commit them, or deploy them with Git. The admin reads and writes the same files. If a file changes while someone has its edit form open (a hand edit, a `git pull`, a task, another editor), their save is refused instead of overwriting it: the form comes back with their input and offers **Overwrite with my version** or **Reload** *(station0 ≥ 0.15.7)*.

**One URL per page** *(station0 ≥ 0.15.4)*: a page answers on one address only — lower-case, no trailing slash (except `/`), no `//`, on multilingual sites the translated slug. Other spellings (`/Guide/`, `/en/o-nas`) get a single 301 to it, query kept. `/page.html` and `/index.php` are not aliases (404). Templates that link with `url(page)` are already canonical. Details: [docs/routing.md](https://github.com/lexislav/station0/blob/main/docs/routing.md).

Signed-in editors can open pages that are not public yet: they render with a "not public" bar on top. The full visibility reference lives in the library: [docs/visibility.md](https://github.com/lexislav/station0/blob/main/docs/visibility.md).

Deleting a page in the admin deletes its sub-pages too *(station0 ≥ 0.56)*; the confirm says how many. Earlier versions left them on disk, unreachable — `php vendor/bin/console pages:orphans` lists such leftovers and `--delete` removes them.

---

## Templates

Page templates are Twig files in `site/templates/`. They usually extend `layout.twig`:

```twig
{# site/templates/page.twig #}
{% extends 'layout.twig' %}

{% block title %}{{ page.metatitle ?? page.title }} · {{ app.name }}{% endblock %}

{% block body %}
<article>
    <h1>{{ page.title }}</h1>
    <div class="content">{{ content|raw }}</div>
</article>
{% endblock %}
```

`layout.twig` also has a `hero` block — full width, above the content column. The homepage (`home.twig`) fills it with a hero built from page fields: claim, picture and a list of requirements (plus an optional intro), all editable in the admin.

Every page template receives:

| Variable | Content |
|---|---|
| `page` | The page: `title`, `metatitle`, `urlPath`, `slug`, `template`, `status`, `state`, `isLive`, `inNav`, `listing`, `publishedAt`, `publishAt`, `expireAt`, `author`, `updated`, `sort`, `extra` |
| `preview` | `true` while a signed-in editor views a page that is not public |
| `content` | The rendered body as HTML (Markdown or blocks), printed with `|raw` |
| `fields` | The template's [page fields](#page-fields): typed, with image URLs resolved |
| `app` | `app.name`, `app.version` (installed Station0, e.g. `v0.19.2`), `app.baseUrl`, `app.adminPath` |

**Adding a template:** create `site/templates/<name>.twig`. It then appears in the admin's *Template* dropdown. `layout.twig` is never offered as a page template.

See the [Twig reference](#twig-reference) for the helper functions (`child_pages()`, `collection()`, …).

---

## Blocks (the page builder)

The admin edits a page body as an ordered list of **blocks**. On disk, the body is a YAML list:

```yaml
- type: text
  body: |
    # About us
    Some **Markdown**.
- type: gallery
  columns: 3
  images:
    - src: photo.jpg
      alt: Photo
```

A plain Markdown body also works: it's treated as a single `text` block.

The built-in `text` block is a Markdown editor. Every other block type is a directory in `site/templates/blocks/` with two files:

```
site/templates/blocks/gallery/
├── schema.yaml     ← the fields the admin shows
└── template.twig   ← how the block renders
```

```yaml
# schema.yaml
label: Gallery
fields:
  columns:
    type: number
    label: Columns
    default: 3
  images:
    type: list
    label: Images
    item:
      src:
        type: image
        label: Image
      alt:
        type: text
        label: Alt text
```

```twig
{# template.twig — block values are under `block` #}
<div class="gallery gallery--cols-{{ block.columns|default(3) }}">
    {% for image in block.images|default([]) %}
        <a href="{{ image.src }}">
            <img src="{{ image.src|thumb(800) }}"
                 srcset="{{ image.src|thumb_srcset([400, 800, 1200, 1600]) }}"
                 sizes="(min-width: 720px) 213px, 33vw"
                 alt="{{ image.alt|default('') }}" loading="lazy">
        </a>
    {% endfor %}
</div>
```

**Adding a block type:** create the directory with both files. It appears in the admin's "+ Add block" bar immediately — and in the *Insert block* menu of every text block (station0 ≥ 0.59), which splits the text at the cursor and puts the block between the two halves. Image values are stored as bare file names and arrive in `template.twig` as full `/media/…` URLs.

**Blocks side by side** *(station0 ≥ 0.60)*: the core **Layout** block (`type: columns`) holds two to four columns of ordinary blocks — a photo beside text, three boxes in a row. A template offers it when its manifest lists `columns` in `allowedBlocks` (`columns: {allowedBlocks: […], layouts: […]}` narrows the columns); Station0 prints only the markup (`.columns.columns--1-2` › `.columns__col`) and this skeleton's `public/assets/site.css` lays it out — replace either with `site/templates/blocks/columns/template.twig` and your own CSS (Bootstrap: `col-md-{{ col.span12 }}`). Image templates ask for column-wide thumbnails with `block_sizes()`; `columns: false` keeps the image's *Size* out of a column. See [/guide/page-builder](/guide/page-builder) and `vendor/lexislav/station0/README.md` → "Layout block".

All field types are listed in the [field types reference](#field-types-reference).

---

## Template manifest: fields, blocks, restrictions

Each page template can have an optional **manifest** next to it, `site/templates/<template>.blocks.yaml`, which shapes the editor for pages that use that template. All keys are optional:

```yaml
# site/templates/product.blocks.yaml
label: Product        # the template's name in the admin (station0 ≥ 0.62)
fields:               # page fields: single values edited above the builder
  subtitle:
    type: text
    label: Subtitle
blocks: false         # hide the page builder completely
allowedBlocks:        # limit the "+ Add block" bar (in this order)
  - text
  - gallery
defaultBlocks:        # blocks pre-inserted into a NEW page
  - gallery
textBlock:            # image button in text blocks (station0 ≥ 0.43.1, default off)
  images: true
  # tools: [heading, bold, italic, link, quote, ul, ol]   # its buttons (≥ 0.48)
```

Without a manifest, a template gets the full block palette and a new page starts with one empty `text` block.

### Page fields

*(station0 ≥ 0.7.5)* Page fields suit **structured single values** such as a subtitle, price, hero image, dates or a list of features. They sit on the page itself, above the builder, and templates read them directly:

```yaml
# site/templates/product.blocks.yaml
fields:
  subtitle:
    type: text
    label: Subtitle
  price:
    type: number
    label: Price
  featured:
    type: boolean
    label: Featured
  hero:
    type: image
    label: Hero image
  features:
    type: list
    label: Features
    item:
      title:
        type: text
        label: Title
      text:
        type: textarea
        label: Text
```

```twig
{# site/templates/product.twig #}
{% extends 'layout.twig' %}
{% block body %}
<article>
    {% if fields.hero %}<img src="{{ fields.hero }}" alt="">{% endif %}
    <h1>{{ page.title }}</h1>
    <p class="lead">{{ fields.subtitle }}</p>
    {% if fields.featured %}<span class="badge">Featured</span>{% endif %}
    <p class="price">{{ fields.price }} €</p>
    <ul>
        {% for f in fields.features %}<li><strong>{{ f.title }}</strong> {{ f.text }}</li>{% endfor %}
    </ul>
    {{ content|raw }}   {# the builder, if the template keeps it #}
</article>
{% endblock %}
```

Three combinations are possible:

| Manifest | Editor shows |
|---|---|
| no `fields` | the page builder only (default) |
| `fields` | page fields **and** the builder |
| `fields` + `blocks: false` | page fields only (a "form-style" page) |

Details:

- Field values are stored in the page's front matter. Multi-line text and lists are written as indented YAML, so the files stay readable:
  ```
  Subtitle: Light and fast
  Features:
    - title: Grip
      text: Sticky sole
  ---
  ```
- `fields` in Twig are **typed**: booleans are `true`/`false`, numbers are numbers, and `image`/`file` values are ready-to-use `/media/…` URLs (also inside list items).
- For *another* page, such as children in a listing, use `page_fields(child)`:
  ```twig
  {% for child in child_pages(page.urlPath) %}
      {{ child.title }}: {{ page_fields(child).price }} €
  {% endfor %}
  ```
- A new page starts from the schema `default` values.
- Field names must not clash with built-in keys (`title`, `template`, `published`, `sort`, `body`, …); such fields are ignored. Keys are case-insensitive on disk, so prefer `snake_case` names.

### Allowed and default blocks

- `allowedBlocks` limits the palette, in the order you list. Unknown names are ignored.
- `defaultBlocks` pre-inserts blocks, with their schema defaults, into a **new** page. Each must be part of `allowedBlocks` if you set it.

### Images in text blocks

Since station0 0.43.1 the `text` block's editor has **no image button**: an image file dropped or pasted into it is ignored, and a paste from Word leaves images out with a notice. Pictures go in an **image block**, a **gallery block** or an `image` field (like the desk lamp's *Hero image*), which have alt text, captions and sizes. Images a text block already holds keep rendering, show in the editor and can be moved within the page by cut and paste *(station0 ≥ 0.63)*.

To offer images in text blocks again — button, upload, drop and paste — set it per template in the manifest, or for the whole site in `site/config.php` (a template's setting wins):

```yaml
# site/templates/article.blocks.yaml
textBlock:
  images: true
```

```php
"textBlock" => ["images" => true],
```

The same key chooses the text block's **buttons** *(station0 ≥ 0.48)*, like
a markdown field's `format:` and `tools:`: a magazine that needs neither
tables, task lists nor code blocks writes

```yaml
textBlock:
  tools: [heading, bold, italic, link, quote, ul, ol]
```

(or `"textBlock" => ["tools" => [...]]` for the whole site; the manifest
wins key by key). The page renders with the same set — a table becomes
paragraphs, `~~x~~` plain text — and a paste is cleaned to it; the stored
Markdown is not changed.

> Changing the *Template* dropdown asks first, then reloads the form with that template's fields and palette — nothing is saved until you press *Save*.

### Editor layout: tabs, right column, widths *(station0 ≥ 0.16)*

The manifest also arranges the form. All keys are optional; without them the form is one *Content* tab with the fields above the builder.

```yaml
# site/templates/product.blocks.yaml
tabs:                                   # content tabs in this order; "SEO & sharing" is always last
  content: { label: Product, blocks: true }          # the page builder sits here
  details: { label: Details, fields: [specs, datasheet, related] }
fields:
  howto:
    type: info                          # Markdown instructions for editors, never stored
    label: How to fill in a product
    text: Price and stock are in the **right column**.
  subtitle:  { type: text, label: Subtitle, width: 2/3 }
  accent:    { type: color, label: Accent colour, width: 1/3 }
  price:     { type: number, label: Price (€), section: meta }   # the right column
  teaser:    { type: text, label: Teaser, tab: seo }            # on the SEO & sharing tab
```

- A field goes to `section: meta` (right column, under Visibility and Address & template), else to its own `tab:`, else to the tab whose `fields:` lists it, else to the first tab. The builder sits on the first tab with `blocks: true`. Empty tabs are hidden.
- `width:` — `1/2`, `1/3`, `2/3`, `1/4`, `3/4` — on a 12-column grid, in page fields, block schemas, collection schemas, plugin settings and task params; on a list's sub-fields it is the share of the row. Narrow screens and the right column use full width.
- Block schemas take `icon:` — inline `<svg>` (use `currentColor`) or an emoji — for the *Add block* list and the block header.
- `_collection.yaml` takes the same `tabs:`, `tab:` and `section: meta`; a tab holds the item body with `body: true`.

The desk lamp (`/catalog/desk-lamp`) and the `people` collection use these keys; `/guide/editor-layout` explains them.

---

## Streams (blogs, news, listings)

A **stream** is a page that holds a list of child entries, such as a blog, news or projects. Add `AllowedChildTemplates` to the parent page:

```
Title: Blog
Template: blog
AllowedChildTemplates: article
---
```

- New children of `/blog` can only use the `article` template (several templates: `article, event`).
- The admin gets a **Streams** tab for quick access to stream entries (a stream put into a [admin menu group](#admin-menu-groups) shows up in its group's tab instead).
- The parent template lists its children:

```twig
{% for child in child_pages(page.urlPath) %}
    <a href="{{ child.urlPath }}">{{ child.title }}</a>
    {% if child.publishedAt %}{{ child.publishedAt|date('j. n. Y') }}{% endif %}
{% endfor %}
```

`child_pages()` returns only live pages (published, not scheduled or expired, under live parents) in the parent's order (below), including `nav-hidden` ones but not `unlisted` ones (`child_pages(path, true)` includes those too).

### Ordering the children

*(station0 ≥ 0.18)* A stream lists its entries **newest first**. The date is `PublishedAt`, else `PublishAt`, else `Updated`, else the file's modification time; pages without a date go last, and ties break on title. Other pages keep the `Sort` order. `ChildOrder:` on the parent changes it:

```
Title: Guide
AllowedChildTemplates: topic
ChildOrder: custom      # date-desc (stream default) | date-asc | title-asc | title-desc | custom
---
```

- The order is part of the stream's definition: you set `ChildOrder:` in the stream page's front matter, like `AllowedChildTemplates`, and editors can't change it in the admin. The stream's records panel shows it (e.g. *Newest first* / *Oldest first*); for a date or title order an editor can flip the direction of the list they see (*station0 ≥ 0.18.3*, remembered in their browser, the site's order stays). Entries can be dragged **only with `ChildOrder: custom`**; until the first drag, entries without `Sort:` follow their titles, and the drag then writes `Sort:` 10, 20, 30…. Since *station0 0.20* the panel shows one page of records (25, rendered by the server, so streams of thousands stay light) with filters for state, template, select fields such as a category, and title — all in the URL; in a custom stream an editor drags within the page or moves a record with *Move to position…*.
- A stream with a hand-made order (chapters, products) needs `ChildOrder: custom`. In the demo, `/guide` and `/catalog` have it; `/blog` stays on the date default.
- `ChildOrder` is a structure key like `Sort`: it is read from the default-language file only.
- A template can override the order for one call with the `order` argument (named or positional; an unknown value falls back to the parent's order):

```twig
{% for child in child_pages(page.urlPath, order: 'title-asc') %}…{% endfor %}
{% for p in nav_pages('/docs', order: 'custom') %}…{% endfor %}
{% for p in top_level_pages(order: 'title-asc') %}…{% endfor %}
```

Upgrading from before 0.18: streams used to follow `Sort`. Add `ChildOrder: custom` to any stream whose order is made by hand. Full reference: [docs/ordering.md](https://github.com/lexislav/station0/blob/main/docs/ordering.md).

### Queries, paging and relations *(station0 ≥ 0.18)*

When a template needs *some* entries — newest first, one category, ten per page — ask with a query. `pages()` and `collection(name, {...})` filter, sort and page over the content index (no file reads) and keep the listing rules (live only, current language, members-only pages for signed-in visitors):

```twig
{% set posts = pages({parent: page, template: 'article', where: {category: 'news'},
                      sort: '-publishedat', limit: 10, page: query.page ?? 1}) %}
{% for p in posts %}<a href="{{ url(p) }}">{{ p.title }}</a>{% endfor %}
{% if posts.hasNext %}<a href="?page={{ posts.page + 1 }}">Older</a>{% endif %}
Page {{ posts.page }} of {{ posts.pageCount }} · {{ posts.total }} posts
```

`where` takes a value (equal, letter case ignored), a list (any of) or operators — `{price: {'>=': 10, '<': 100}}`, `{subtitle: {exists: true}}` (`=` `!=` `<` `<=` `>` `>=` `in` `not in` `contains` `exists`); numbers compare as numbers, list fields match any value. `sort` takes a field, `-field`, a list of them or a child order mode (`date-desc`, `title-asc`, `custom`…).

**Filter counts** *(station0 ≥ 0.30)*. `facets: ['category']` in the same `pages({...})` counts the values of a field over the matches — `articles.facet('category', 'news')` for "News (12)" — each facet under every other filter but its own, so one query feeds the whole filter menu; `count: true` returns `.total` only. See "Filter with counts" in [docs/content-query.md](https://github.com/lexislav/station0/blob/main/docs/content-query.md).

**Relations.** A `select` with `options_from` points at an item or a page; Station0 also keeps the other direction (`writable/cache/relations.sqlite`, from page fields, collection fields and block fields, also inside lists). `referrers(item)` lists the live pages and items that point at it — "articles in this category", "what links here"; `pages({references: item, via: 'categories'})` uses it as a filter. The admin shows a **Used by** card on every edit form. The demo: `/blog` (paging, `?category=how-to`), `/blog/categories`, "Linked from" under each article, and `/guide/queries`. Reference: [docs/content-query.md](https://github.com/lexislav/station0/blob/main/docs/content-query.md).

---

## Collections (headless content)

**Collections** are content with **no URL** of their own, such as banners, testimonials, team members or reusable snippets. Editors manage them in the admin, and templates pull them in wherever needed.

```
site/content/collections/
└── banners/
    ├── _collection.yaml         ← optional schema
    └── summer-sale/
        ├── item.txt             ← same format as a page
        └── bg.jpg
```

```yaml
# _collection.yaml
label: Banners
group: Marketing          # optional: own admin menu tab
fields:
  subtitle:
    type: text
    label: Subtitle
  cta_url:
    type: text
    label: CTA URL
  color:
    type: color
    label: Accent color
```

Without a schema, items are free-form (title + body).

```twig
{% for banner in collection('banners') %}          {# published items, in Sort order #}
    <div style="border-color: {{ banner.extra.color }}">
        <strong>{{ banner.title }}</strong> {{ banner.extra.subtitle }}
    </div>
{% endfor %}

{% set cta = collection_item('shared-blocks', 'intro-cta') %}
{% if cta %}{{ render_collection_item(cta) }}{% endif %}   {# renders the body #}
```

Collection field values are available as `item.extra.<field>`.

### Columns in the admin list

*(station0 ≥ 0.47)* The admin list of a collection's items shows title, status and sort order. `list:` picks other columns — the collection's own fields and the built-ins `title`, `slug`, `status`, `sort`, `publishAt`, `expireAt`, `updated` — and an optional default order:

```yaml
# banners/_collection.yaml
list:
  columns: [title, position, publishAt, expireAt, status, color]
  sort: -publishAt                   # "-" = descending; omitted = Sort, then title
```

Cells follow the field type (select labels, dates, ✓, colour swatches, thumbnails, short plain text). Every header sorts by a click, empty values last; it only changes the view, never the items' `Sort:`. Long form for one column: `{field: position, label: Placement, sortable: false, align: right}`. Without `list:` the list stays as it was.

*(station0 ≥ 0.50)* Streams: the same `list:` in the manifest of the stream's child template (`site/templates/article.blocks.yaml`) sets the columns of the stream's records panel — page fields plus `template`, `publishedAt` and `author`. In a stream ordered by date or title each header sorts the whole stream; a `custom` stream shows the columns and keeps dragging. The demo blog shows categories, date, author and state.

### Computed titles

*(station0 ≥ 0.10)* Instead of typing every item's title, a collection can build it from its fields. Any text around the placeholders is kept:

```yaml
# _collection.yaml
label: People
title: "{name} {surname}"            # the title input is filled in and locked
fields:
  name:    { type: text, label: Name }
  surname: { type: text, label: Surname }
```

```yaml
title:
  from: "{brand} – {model} ({year})"
  input: editable                    # readonly (default) | editable | hidden
```

| `input` | What the editor sees |
|---|---|
| `readonly` | The title fills itself in while the fields are typed, and can't be changed. |
| `hidden` | No title input, only a line showing the result. |
| `editable` | The title fills itself in until the editor types their own. A typed title is kept even when the fields change later; clearing it (or the *Use built title* button) makes it follow the fields again. |

- Placeholders are field names, plus `{slug}` and `{collection}`.
- If a field is empty, the separator next to it is dropped: `{brand} - {model}` without a model gives `Škoda`, and an empty `({year})` disappears.
- A select field gives its stored value (the item slug or page path), an image its filename.
- The title is saved into the item like a typed one, so `item.title` works everywhere as before. New items get their slug from it.
- Existing items get the built title on their next save, or all at once with `php vendor/bin/console collections:retitle [name] [--dry-run]`.

### Admin menu groups

*(station0 ≥ 0.8.2 for pages)* A group is an own tab in the admin menu. It can hold collections, page sections, or both:

- **Collections:** `group: <Name>` in `_collection.yaml` moves the collection out of the generic *Collections* tab into the group's tab.
- **Pages:** `Group: <Name>` in a page's front matter puts that page **and everything below it** into the group's tab. The tab shows the subtree (drag & drop works as in the page tree; a stream shows all its entries). The pages stay in the page tree too, marked with a group badge. A page further down with its own `Group:` starts a separate group.

```
# site/content/pages/studio/showcase.txt
Title: Studio
Group: Marketing
---
```

In this starter kit the **Marketing** tab holds the `/studio` page and the `banners` and `shared-blocks` collections; the **Catalog** tab holds the `/catalog` subtree and the `categories` collection.

The optional `site/content/_groups.yaml` sets each group's label, icon, the roles that can see it, and the tab order:

```yaml
marketing:            # group id = slug of the group name
  label: Marketing
  icon: "📣"
  roles: [admin]      # admins always have access
```

`roles` is enforced for everything in the group *(station0 ≥ 0.26)*: other users get a 403 on its collections and pages (edit, save, move, delete, upload, preview), and those pages drop out of their page tree, search and lists. A page can narrow it further with `Roles: chief-editor` in its front matter (inherited by its sub-pages), a collection with `roles: [chief-editor]` in `_collection.yaml`; both the group's and the own roles must pass. If `_groups.yaml` or a `_collection.yaml` has a YAML error, what it limits is open to admins only until the file is repaired, and `writable/logs/app.log` names it *(station0 ≥ 0.60.16)* — look there when an editor suddenly misses a tab or a collection. Reference: `vendor/lexislav/station0/docs/admin-access.md`.

---

## Media & uploads

Uploaded files are stored **next to the page** they belong to, in the page's directory, and content refers to them by bare file name (`team.jpg`). Moving or renaming a page takes its files along, and the references keep working.

- Public URL: `/media/<page-path>/<file>` (the homepage uses `/media/~/<file>`). Station0 builds these URLs for you in blocks, page fields and Markdown images.
- Images: jpg, png, gif, webp, svg (default max 8 MB). Documents (`file` fields): pdf, office formats, archives, audio/video… (default max 32 MB).
- **Limits per field** *(station0 ≥ 0.29)*: an `image` / `file` field may set `max_size: 45MB` and `accept: [mp4, webm]` (also on list `item:` sub-fields and in `_collection.yaml`); the admin shows the limit under the field and refuses a larger or wrong file before uploading. Site-wide defaults: `"media" => ["maxImageSize" => "8MB", "maxSize" => "32MB"]` in `site/config.php`.
- **Large files** *(≥ 0.29)*: the admin uploads videos and archives of hundreds of MB in chunks (progress, Cancel), so PHP's `upload_max_filesize` / `post_max_size` don't limit them. The web server must accept one chunk (8 MB, or less when PHP's limit is lower): on nginx set `client_max_body_size 16m;`, or lower `"media" => ["chunkSize" => "900KB"]`. `/media` answers Range requests, so `<video src="{{ fields.video }}">` seeks.
- Collection items store their files in their own directories: `/media/_collections/<collection>/<item>/<file>`.
- A new page must be **saved once** before files can be uploaded to it.
- Absolute URLs (`https://…`, `/…`) are left untouched, so external images work too.
- **Shrinking uploaded images** *(station0 ≥ 0.51, off by default)*: `"media" => ["shrink" => true]` (or `["maxWidth" => 2560, "maxHeight" => 2560, "quality" => 85]`) in `site/config.php` shrinks uploaded JPEG / PNG / WebP photos larger than the box **after** the upload has answered — one at a time, keeping the file name, format and date, so nothing in the content changes. Orientation is applied, nothing is upscaled, GIF / SVG stay as they are, and an image that can't be shrunk keeps its original (a line in `writable/logs/app.log`). With it on, the image upload limit is 20 MB unless `maxImageSize` says otherwise. An image field can opt out with `shrink: false` or use its own box (`shrink: {maxWidth: 4000}`). Files already stored: `php vendor/bin/console assets:shrink --dry-run`, then without `--dry-run`. WebP for visitors: `"thumbs" => ["format" => "webp"]`. See `vendor/lexislav/station0/docs/media.md`.
- **Alt text, captions and copyright once per file** *(station0 ≥ 0.49)*: open an image with **Enlarge** in the admin and fill in "Defaults for this file". They are stored in `_media.yaml` next to the file (per language; copyright shared) and fill the *empty* `alt` / `title` / `caption` / `copyright` fields wherever the file is used (for an image field `hero`: `hero_alt`, …). Templates fall back to them with `{% set m = image.src|image_meta(image) %}` — the gallery block does. See `vendor/lexislav/station0/docs/media.md`.

**SVG files are cleaned on upload** *(station0 ≥ 0.11)*. An SVG can carry scripts, so before an uploaded SVG is stored Station0 strips scripts, `on*` event handlers, embedded HTML (`<foreignObject>`, `<iframe>`, …), links that aren't a `#fragment` or a raster `data:image/…`, external `url()` / `@import` in CSS, and animations that rewrite links. A file that isn't a valid SVG (say, HTML renamed to `.svg`) or that declares entities in a DOCTYPE is refused with an error in the admin. Clean files are stored byte for byte. A direct link to `/media/…/logo.svg` now shows the image instead of downloading it, still under a sandbox CSP.

Files copied into `site/content/` by hand, or uploaded before 0.11, were never checked. Clean them once:

```bash
php vendor/bin/console assets:sanitize-svg --dry-run   # list what would change
php vendor/bin/console assets:sanitize-svg             # clean them
```

### Thumbnails

*(station0 ≥ 0.7.8)* Don't send a 5 MB photo into a 200px gallery cell. The `thumb` filter turns a `/media/…` URL into a resized copy, which is generated on the first request and cached:

```twig
<img src="{{ image.src|thumb(600) }}">                        {# at most 600px wide #}
<img src="{{ image.src|thumb(300, 300, 'cover') }}">          {# cropped to fill 300×300 #}
<img src="{{ image.src|thumb(800) }}"
     srcset="{{ image.src|thumb_srcset([400, 800, 1200]) }}"
     sizes="(min-width: 720px) 720px, 100vw">                {# browser picks the size #}
```

- Images are never enlarged. SVG, GIF and external URLs come back unchanged, so the filter is safe on any image value.
- Markdown images in text blocks are thumbnailed automatically (at most 1200px wide), and the admin shows small previews.
- Options in `site/config.php` (all optional):

  ```php
  'thumbs' => [
      'format'   => 'webp', // serve thumbnails as WebP
      'markdown' => 1200,   // max width of Markdown images; 0 = originals
      'static'   => true,   // save thumbnails to public/thumb/ for the web server
  ],
  ```

- `php vendor/bin/console thumbs:warm` generates thumbnails for all published pages in advance (the site must be running). `thumbs:clear` deletes the generated thumbnails.

---

## Field types reference

Used in block `schema.yaml`, page `fields:` and collection `_collection.yaml`:

| Type | Editor | Value in Twig |
|---|---|---|
| `text` | one-line input | string |
| `textarea` | multi-line input; grows with its text, `rows: N` keeps it N lines high *(station0 ≥ 0.26.1)* | string (use `|nl2br` to keep line breaks) |
| `markdown` | rich-text editor, the same as a text block — headings, bold, lists, links, tables *(station0 ≥ 0.33)*; headings come from the *Paragraph* menu (Heading 2–4) *(≥ 0.45.1)*; `format: inline \| basic \| full` limits the toolbar, images only with `images: true` *(≥ 0.43)*; `tools: [bold, italic, link]` keeps only those buttons *(≥ 0.48)*; also in list rows *(≥ 0.44.2)* — a preview until the row is clicked | HTML (`{{ fields.story }}`); the Markdown in `.markdown`, plain text in `.text`; collections: `item.extra.story\|markdown(item)` (with a format: `\|markdown(item, 'inline')`) |
| `number` | number input (`min`, `max` optional) | number |
| `boolean` | checkbox | `true` / `false` |
| `select` | dropdown | the selected value |
| `color` | color picker + hex input | `#rrggbb` |
| `image` | drop zone + preview with size and dimensions, Replace / Enlarge / Remove *(≥ 0.46)*, per-file defaults *(≥ 0.49)*; `max_size`, `accept` *(≥ 0.29)* | `/media/…` URL |
| `file` | upload button (documents, video, archives); `max_size`, `accept` *(≥ 0.29)* | `/media/…` URL |
| `list` | repeatable rows of `item:` sub-fields | array of rows |
| `info` | Markdown instructions (`text`), no input *(≥ 0.16)* | — (never stored) |

Common options: `label`, `default`, `width` (`1/2`, `1/3`, `2/3`, `1/4`, `3/4`) *(≥ 0.16)*, `required` *(≥ 0.19)*.

**Rich text in a page field** — a perex, an intro, a product story: make it
`type: markdown` (the demo's article `perex` and product `story` are). The
editor gets the text-block editor (bold, links, lists; no images by default); the value is
stored as Markdown in the front matter, so switching an existing `textarea`
keeps its content. In Twig `{{ fields.perex }}` is HTML with its own `<p>` —
wrap it in a `<div>`, not a `<p>`, and don't add `|raw`, `|nl2br` or
`|markdown`. `{{ fields.perex.markdown }}` is the source,
`{{ fields.perex.text }}` plain text (for an attribute or a short teaser:
`{{ fields.perex.text|slice(0, 160) }}…`). Prefer a `textarea` when the text must stay plain — a
meta description, a one-line card teaser — or is printed into an attribute.

**Less formatting** *(station0 ≥ 0.43)*: `format:` decides what the editor
offers. `inline` = bold, italic, strikethrough, inline code *(≥ 0.43.1)* and
link (the demo's perex); `basic` adds quotes and lists; `full` (default) is the text block's toolbar
without the image button — put pictures in an `image` field or a gallery
block, or set `images: true` to get it back. A paste keeps only what the
field allows (a heading from Word becomes a paragraph in `inline`, images
are left out). Images a field already holds are still shown. The page renders the same
way whatever the Markdown holds — hand edits, the editor's Markdown tab,
older content: headings and list items become paragraphs, images are left
out, no text is lost and the stored Markdown is not changed.

```yaml
perex: { type: markdown, label: Perex, format: inline }
```

`tools:` *(station0 ≥ 0.48)* keeps only some of the format's buttons —
`format: inline, tools: [bold, italic, link]` is a perex without
strikethrough and inline code (the demo article's). Names: `heading`,
`bold`, `italic`, `strike`, `code`, `quote`, `ul`, `ol`, `task`, `indent`,
`outdent`, `table`, `link`, `codeblock`, `hr`, `image`. The list narrows
the format and never widens it, unknown names are ignored, `image` also
needs `images: true`. The page and a paste follow the same set: `~~x~~`
and `` `x` `` are shown as plain text.

**Required fields** *(≥ 0.19)*: `required: true` makes a field mandatory for
publishing — the editor can save a draft with it empty, but not publish
(the admin marks it with `*`, the browser and then the server stop the save
and list what is missing). It works on list `item:` sub-fields too (every
row), `required: true` on a `list` means at least one row and `min: 3` at
least three. A required checkbox must be checked. Fields with
`translate: false` are checked in the default language only.

```yaml
perex: { type: markdown, label: Perex, required: true }
categories: { type: select, multiple: true, min: 1, options_from: collection:blog-categories }
specs:
  type: list
  min: 1
  item:
    label: { type: text, required: true }
```

A list whose items contain an `image` field gets drag & drop multi-upload, like the gallery block.

**Select options** can be static:

```yaml
size:
  type: select
  options: [s, m, l]            # or {s: Small, m: Medium} or [{value, label, group}]
```

…or come from a collection (value = item slug):

```yaml
product:
  type: select
  options_from: collection:products
  group_by: category            # optional <optgroup> by an item field
  sort_by: -price               # optional; "-" = descending
  option_label: "{title} ({price} €)"
  placeholder: "— choose —"
```

**Several options** *(station0 ≥ 0.23)*: `multiple: true` on a `select` lets
the editor pick any number of options as chips in one field — no list rows,
nothing to drag. The value is a list of option values (YAML list in the
front matter), `required` / `min: N` count the picks when publishing, and
relations (`referrers()`, `references` / `via`, **Used by**) and `where`
match any of them. *(≥ 0.54)* The "+ Add…" field filters as you type
(case and diacritics ignored — `cest` finds *Cestování*; option groups stay
as headings): ↓ / ↑ move, Enter adds, Esc closes, Backspace in the empty
field removes the last chip, and screen readers hear each change. In a
collection's computed `title:` a multiple select fills in its values
joined with ", ". The blog's categories use it:

```yaml
categories:
  type: select
  label: Categories
  multiple: true
  min: 1
  options_from: collection:blog-categories
```

```twig
{% for slug in fields.categories %}
  {% set c = collection_item('blog-categories', slug) %}
  {% if c %}<a href="{{ url('/blog/categories#' ~ c.slug) }}">{{ c.title }}</a>{% endif %}
{% endfor %}
```

Switching an existing field (a single `select`, or a `list` whose item is
one `select`) to `multiple: true` keeps its content: the old values are
read and written as the list on the next save. Change the templates to
iterate values instead of rows.

---

## Twig reference

| Function | Returns |
|---|---|
| `top_level_pages()` | Live first-level pages for the main navigation (skips `nav-hidden` / `unlisted`); same as `nav_pages('/')`. Full signature: `top_level_pages(includeGated = false, order = null)` |
| `nav_pages('/services')` | Live children for a submenu (skips `nav-hidden` / `unlisted`). Full signature: `nav_pages(url, includeGated = false, order = null)` |
| `child_pages('/blog')` | Live direct children of a page in its `ChildOrder` (skips `unlisted`; `child_pages('/blog', true)` includes them). Full signature: `child_pages(url, includeUnlisted = false, includeGated = false, order = null)`; `order` *(≥ 0.18)* overrides the parent's order, e.g. `child_pages('/blog', order: 'title-asc')` |
| `page('/path')` | A live page by path, or `null` |
| `page_fields(page)` | Typed, resolved page fields of any page |
| `collection('name')` | Live items of a collection (published, not scheduled / expired) |
| `pages({parent, template, where, sort, limit, page})` | A content query over pages: an iterable result with `total`, `page`, `pageCount`, `hasNext`, `hasPrevious`; also `deep`, `offset`, `includeUnlisted`, `includeGated`, `references`, `via`; `count: true` and `facets: [fields]` for filter counts (`.facet(field, value)`, station0 ≥ 0.30) *(station0 ≥ 0.18, see [Queries](#queries-paging-and-relations-station0--018))* |
| `collection('name', {where, sort, limit, page})` | The same query over a collection's live items (without options: the plain list as before) *(≥ 0.18)* |
| `referrers(target, {kind, template, collection, via, sort, limit})` | Live pages and items whose `select` fields point at `target` (a page, an item, `/path` or `collection/slug`) — "what links here" *(≥ 0.18)* |
| `collection_item('name', 'slug')` | One live item, or `null` |
| `render_collection_item(item)` | The item body as HTML |
| `action_state('name')` | State / flash messages of a [site action](#site-actions-forms) — read once per render |
| `t('key', {name: …}, 'fallback')` | An interface string from `site/lang/<lang>.yaml` *(station0 ≥ 0.11, see [Languages](#languages))* |
| `url(page)`, `url('/path')` | The public URL of a page or path in the current language *(station0 ≥ 0.11)*. On a one-language site it is the path itself. Use it for every internal link (see [Languages](#languages)) |
| `translations(page)` | Languages the page is live in: `[{code, label, url, current}]`, for a language switcher and `hreflang` *(station0 ≥ 0.11)* |
| `search(query.q, {limit, offset, kinds, collections})` | Full-text search: `{total, results: [{title, titleHtml, url, snippet, page, item}]}` — live pages in the current language, members-only pages for signed-in visitors, items of collections with `search: true`; `snippet` / `titleHtml` are escaped with matches in `<mark>` *(station0 ≥ 0.17, see `/guide/search` and `templates/search.twig`)*. With `"search" => ["log" => true]` in `site/config.php` *(≥ 0.17.1)* queries are counted (words only, no visitor data) for the admin's **Tools → Search log**: top queries and those without results; `{log: false}` skips a call. Bots, tools such as `curl` or Lighthouse, and signed-in admin users are not counted *(≥ 0.60.18)* |

| Filter | Returns |
|---|---|
| `src\|thumb(w, h = 0, fit = 'contain')`, `src\|thumb_srcset([400, 800])` | Resized image URL / `srcset` (see [Thumbnails](#thumbnails)) |
| `text\|markdown` | Markdown → HTML, like a text block: page-local images resolved, thumbnails *(station0 ≥ 0.10.3)*. Pass a page or collection item to resolve images against it: `item.extra.intro\|markdown(item)`. Alias `markdown_to_html`. |
| `text\|typo` | The site's typography for a plain string — quotes, non-breaking spaces, dashes: `{{ page.title\|typo }}`. Unchanged unless `"typography"` is set in `site/config.php` *(station0 ≥ 0.32, see [Typography](#typography))* |

Pasting from Word, Google Docs or a web page into a `text` block or a collection item body stores clean Markdown — headings, emphasis, lists, links, tables and quotes stay, styles and Office / Docs markup go, pasted embedded images are uploaded next to the page (station0 ≥ 0.22) — in a text block only with `textBlock: {images: true}` (≥ 0.43.1, [Images in text blocks](#images-in-text-blocks)), else they are left out with a notice (see `vendor/lexislav/station0/docs/editor-paste.md`). Since station0 0.45 an article pasted into an empty text block can be split into text blocks and gallery blocks (*Split into blocks* in the notice; the gallery's `schema.yaml` has `paste: images`), and images that still point to another website can be imported from the notice (`'admin' => ['pasteImport' => false]` turns that off).

For rich text in your own block types use a `markdown` field (station0 ≥ 0.33): editors get the text-block editor and `{{ block.body }}` prints HTML (see `blocks/callout/`). Older sites: a `textarea` printed with `{{ block.body|markdown }}` — still works. A block template that throws renders as `<!-- block:<type> render error -->` and the error is logged to `writable/logs/app.log`; a block with a YAML error in its `schema.yaml` does the same *(station0 ≥ 0.60.15)*.

When you delete a block type's folder, its blocks stay in the content: they are not shown or searched, the page form shows each as a locked **Unknown block**, and saving keeps them. *Settings → Block types → Unknown blocks in content* lists them for admins and removes them where you choose; that can't be undone *(station0 ≥ 0.60.17)*.

### Typography

`"typography" => true` in `site/config.php` *(station0 ≥ 0.32)* fixes the typography of rendered text in each site language: typographic quotes (`„…“` in Czech, `« … »` in French, `“…”` in English), non-breaking spaces after one-letter words (`v Praze`), between a number and its unit (`5 kg`, `100 Kč`) and in dates (`1. 1. 2026`), a spaced dash that never starts a line, and `…`. It applies to text blocks, Markdown bodies, collection items and `|markdown`; for titles and plain fields use `{{ page.title|typo }}`. Stored content keeps what the editor typed, code and URLs are never touched, and rendered pages stay cached. A one-language site names its language: `"typography" => "cs"`. Rules can be switched per language (`["cs" => ["numbers" => true], "en" => false]`); 16 languages are built in — see `vendor/lexislav/station0/docs/typography.md`. Run `php vendor/bin/console cache:clear` after turning it on. Text that must stay exactly as typed (a table of figures, part numbers) opts out *(station0 ≥ 0.55)*: `typography: false` on a `markdown` field in a block schema or manifest, `textBlock: { typography: false }` in a template manifest for its text blocks, or `{{ text|markdown(typography: false) }}` for one call. A lone word on the last line of a paragraph is a matter of screen width, so it is left to CSS: the skeleton's `site.css` sets `text-wrap-style: pretty` on `body`.

Page templates get `page`, `content` (print with `|raw`), `fields` (typed page fields), `query` (the request's GET parameters, *station0 ≥ 0.17*) and `preview` (an editor viewing a page that isn't live). Globals: `app` (`name`, `baseUrl`, `adminPath`), `csrf` (for POST forms), `visitor` and `access` (see [Members-only access](#members-only-access)), and `lang` / `languages` (see [Languages](#languages)).

Rendered page and block HTML is cached in `writable/cache/`. The cache is cleared automatically whenever content is saved in the admin, and when a scheduled `PublishAt` / `ExpireAt` passes. After editing files by hand, run `php vendor/bin/console cache:clear`.

---

## Users & roles

Five fixed roles; an account has exactly one:

| Role | Can |
|---|---|
| `admin` | everything, including **Users** and **Settings** |
| `chief-editor` | what an editor can, plus **Users** (editors, chief editors and members — never admins), every redirect rule and clearing the search log *(station0 ≥ 0.25)* |
| `editor` | all pages, streams, collections and uploads (except those in groups or sections restricted by `roles`), tasks that list `editor`, exact redirect rules |
| `contributor` | writes new pages and collection items as drafts and **submits them for review**; edits only its own entries that are not live, proposes changes to its own live ones *(≥ 0.57)*; never publishes, reorders or sees other people's drafts *(station0 ≥ 0.52)* |
| `member` | no admin access — signs in on the public site to see [members-only pages](#members-only-access) |

The only finer controls are `roles` on [admin menu groups](#admin-menu-groups) (and `Roles:` on a page subtree or collection, *station0 ≥ 0.26*) and on [tasks](#site-tasks--hooks), and `admin.roles` in `site/config.php` (who may enter the admin, default `admin` + `chief-editor` + `editor` + `contributor`; a list of your own must name `contributor`). The admin roles are a ladder — admin ⊃ chief editor ⊃ editor ⊃ contributor: anything open to `editor` (task / group `roles`, `admin.roles`) is open to the roles above it. Roles can lock a section *up* the ladder (e.g. chief editors only), but there are no per-person permissions: an editor can publish, move or delete any page they may open.

**Review** *(station0 ≥ 0.52)*: a contributor's *Submit for review* sets `Status: pending` (in review, never live). Editors see it under *Waiting for review* on the dashboard (count in the sidebar) and by e-mail, and *Publish* it or *Return to author* with a note (the author gets an e-mail). Events `page.submitted`, `page.approved`, `page.returned` (+ `collection.item.…`) let a task react. A contributor's change to their own **live** entry is saved as a proposal next to it (`page.pending.txt`) and the site keeps the live version until an editor publishes it — the edit form shows the changes field by field, with *Publish changes*, *Return to author* and *Discard proposal* *(station0 ≥ 0.57)*. Reference: `vendor/lexislav/station0/docs/admin-access.md` → "Contributors and review".

Create users in the admin (*Users*, admins and chief editors) or with `php vendor/bin/console user:create <username> <email> [admin|chief-editor|editor|contributor|member]`. *(station0 ≥ 0.68)* A name in *Users* opens the account: change its name, e-mail or role, **suspend** it (it keeps everything but can't sign in anywhere, until you restore access) or delete it. An admin can also **sign in as** another user to see the admin or the site as they do; a bar leads back and `app.log` records it. You can't suspend or delete your own account or the last admin. Password reset by e-mail needs working SMTP settings. Since station0 0.28 *Users* can mail an account a one-time link (*Send link*: a password-reset link for admin accounts, a sign-in link for members), and the *New user* form can send an invitation instead of setting a password (the person chooses their own within 72 hours). The demo's `/guide/users-and-roles` page has the full permission table.

**Content history** *(station0 ≥ 0.61)*: every save that changes the text of a page or collection item keeps the version it replaced. *History* on the edit form lists the versions with author and time, compares them with the current text field by field, inside blocks too *(station0 ≥ 0.66)*, and restores one — never its status, dates, address, template or order, and a restore can be undone the same way. A save that changes nothing makes no version. On by default with 20 versions per entry and language; `"history" => ["keep" => 50]` in `site/config.php` changes that, `false` turns it off. Files have no history, and deleting a page deletes its versions. Reference: [docs/content-history.md](https://github.com/lexislav/station0/blob/main/docs/content-history.md).

**Two-factor sign-in** *(station0 ≥ 0.41)*: on *Your profile* every admin account can turn on a code from an authenticator app (scan the QR code, save the six one-time recovery codes); the sign-in then asks for the code after the password. `ADMIN_REQUIRE_2FA=true` (or a list of roles, e.g. `admin,chief-editor`) in `.env` makes it mandatory — set it in production only, so local copies and staging keep it optional (`site/config.php` reads it into `"admin" => ["require2fa" => …]`). Someone who lost their phone and codes: turn it off on the account's screen in *Users* or `php vendor/bin/console user:2fa-reset <username|email>`. Accounts with 2FA can't use the public member sign-in. *(station0 ≥ 0.42)* The secrets are stored encrypted with `TWO_FACTOR_KEY` from `.env`, else `writable/2fa.key` (generated on first use) — take the key along when moving the site and keep it apart from database backups; a lost key leaves only the recovery codes. Profiles can also make new recovery codes, the account owner gets an e-mail whenever 2FA is turned on or off, and a password change signs out other devices. *(station0 ≥ 0.44)* After the code, *Trust this device for 30 days* lets that browser sign the account in with the password only; a password change, turning 2FA off or a reset, and new recovery codes end it, and *Your profile* lists trusted browsers with *Forget* / *Forget all*. `"admin" => ["trustDays" => 30]` in `site/config.php` changes the days (0 = no such option). Reference: `vendor/lexislav/station0/docs/admin-access.md`.

---

### The dashboard *(station0 ≥ 0.65)*

The admin's first screen has cards on top and boxes below. Give a section its own card: `NewLabel: New article` in the front matter of a page (a stream, see `site/content/pages/blog/blog.txt`), or `new_label: New banner` in a collection's `_collection.yaml`. A map (`cs: …`, `en: …`) sets one label per admin language.

Admins arrange cards and boxes with **Adjust**, for everyone or per role, and choose which roles may keep a version of their own (none at first). The layout is stored in `site/content/_dashboard.yaml`; without the file you get the default dashboard. Everyone sees only the cards and boxes for what they may do. If you deploy from Git, remember that *Adjust* on the live site changes that file there. Reference: `vendor/lexislav/station0/docs/dashboard.md`.

## Members-only access

*(station0 ≥ 0.9)* Off by default. Gate one section or the whole site in `site/config.php`:

```php
'access' => [
    'mode'      => 'public',    // 'members' = the whole site needs a sign-in
    'public'    => ['/'],       // always public in members mode; `*` = prefix
    'redirect'  => '/login',    // where anonymous visitors of gated pages go
    'loginPath' => '/login',    // member sign-in page (template site/templates/login.twig)
],
```

`Access: members` in a page's front matter gates it and its subpages (`Access: public` opens a page of a closed site). Its media files are gated too. Members sign in at `loginPath` with a password or a one-time link by e-mail; admins and editors signed into the admin count as members. For anonymous visitors, `top_level_pages()`, `child_pages()` and `page()` leave gated pages out (pass `true` as the last argument for teaser lists). Templates get `visitor` (`authenticated`, `member`, `staff`, `label`, `email`) and `access` (`loginPath`, `logoutPath`, …). A signed-in member can change their e-mail address *(station0 ≥ 0.68.2)*, confirmed by a link sent to the new one, and delete their own account there *(station0 ≥ 0.68)*; a task with `'on' => ['user.deleted']` can then erase what your site keeps about them. The demo's `/members` page and `site/templates/login.twig` show it working.

---

## Site actions (forms)

*(station0 ≥ 0.9)* Your own request handlers — one PHP file per action in `site/actions/` (files starting with `_` are ignored; see `site/actions/_example.php` and the demo's `contact.php`):

```php
return [
    'path'    => '/contact/send',
    'methods' => ['POST'],
    'handler' => function (ActionContext $ctx) {
        if (!$ctx->throttle()->hit('contact:' . $ctx->ip(), 5, 3600)['allowed']) {
            $ctx->state()->flash('error', 'throttled');
            return $ctx->back();
        }
        $ctx->state()->flash('sent', true);
        return $ctx->redirect('/contact');
    },
];
```

Every POST form needs the CSRF fields (`csrf.nameKey` / `csrf.name`, `csrf.valueKey` / `csrf.value`). The template reads the result with `action_state('contact')`. The handler also gets `input()`, `mail()`, `log()`, `pages()`, `collections()`, `visitor()` and `members()`, and `'access' => 'members'` limits an action to signed-in visitors.

---

## Site tasks & hooks

Your own scripts — imports, syncs, exports — live in `site/tasks/`, one PHP
file per task (the file name is the task name; files starting with `_` are
ignored, see `site/tasks/_example.php`). They run from the command line and
from the admin (**Tasks** tab: parameter form, file upload, live output,
run history).

```php
<?php // site/tasks/import-products.php
use Station0\Service\TaskContext;

return [
    'label'  => 'Import products',
    'roles'  => ['editor'],            // who may run it in the admin; admins always may
    'params' => [
        'file'    => ['type' => 'file', 'label' => 'CSV', 'required' => true],
        'dry_run' => ['type' => 'boolean', 'label' => 'Dry run'],
    ],
    'run' => function (TaskContext $task): int {
        foreach (file($task->param('file')) as $line) {
            // … $task->collections()->save($item);
        }
        $task->success('Done.');        // info / warn / error; plain echo works too
        return 0;
    },
];
```

```bash
php vendor/bin/console task:list
php vendor/bin/console task:run import-products --file=products.csv --dry_run
```

- Param types: `text`, `textarea`, `number`, `boolean`, `select` (incl. `options_from`), `file`.
- `$task` gives you `param()`, `pages()`, `collections()`, `cache()`, `config()`, `event()`.
- Admin runs start **in the background** and the page shows the output as it
  comes. Configure how in `site/config.php` → `tasks` (`runner`, `php`); on
  hosting without `exec()` it falls back to running within the request.
- A task never runs twice at once. Runs are logged in `writable/logs/tasks/`.

**Hooks** — a task can run automatically when content changes in the admin:

```php
'on' => ['page.saved:/blog', 'collection.item.*:products'],
'run' => function (TaskContext $task) {
    $task->event('event');   // e.g. 'collection.item.saved'
    $task->event('slug');    // payload: path / collection / slug / title / created …
},
```

Events: `page.saved`, `page.moved`, `page.deleted`, `collection.item.saved`,
`collection.item.deleted`. The filter after `:` is a page path (the page and
everything below it) or a collection name; `*` wildcards work (`page.*`).
`visibility.changed` *(station0 ≥ 0.15.6)* fires on the first request after a
scheduled `PublishAt` / `ExpireAt` passed, with `pages` and `items` in the
payload.

---

## Configuration

`.env` (copied from `.env.example`):

| Variable | Default | Meaning |
|---|---|---|
| `BASE_URL` | `http://localhost:8080` | Public URL of the site |
| `DEBUG` | `true` | Error details and no Twig cache. **Set `false` in production.** |
| `ADMIN_PATH` | `/admin` | Where the admin lives |
| `HTTPS` | `false` | `true` marks the admin session cookie as secure. Set it when serving over HTTPS. |
| `ADMIN_LOCALE` | `cs` | Admin language: `en` or `cs` |
| `TIMEZONE` | `Europe/Prague` | Site timezone for `PublishAt`, `ExpireAt` and other front-matter dates |
| `ADMIN_BLOCK_COLLAPSE` | `remember` | Initial block state in the editor: `remember`, `expanded`, `collapsed` |
| `SITE_PATH` | `./site` | Move `site/` elsewhere (absolute path) |
| `MAIL_*` | | SMTP for password resets, member sign-in links, links sent from *Users* and your own actions' e-mail; `MAIL_TRANSPORT=log` writes mail to `writable/logs/mail.log` instead (development, *station0 ≥ 0.28*). Without SMTP (`MAIL_HOST=localhost`, or empty with *station0 ≥ 0.68.3*, and no `MAIL_USERNAME`) mail goes through PHP `mail()`; `MAIL_FROM` must be a real address. *Site Settings → E-mail* shows the way mail is sent and sends a test e-mail, also `console mail:test <email>` (*station0 ≥ 0.36*) |
| `ADMIN_REQUIRE_2FA` | | `true` or a list of roles (`admin,chief-editor`): two-factor sign-in is mandatory for them — set it in production only *(station0 ≥ 0.41)* |
| `TWO_FACTOR_KEY` | | Key of the encrypted 2FA secrets; unset = `writable/2fa.key`, generated *(station0 ≥ 0.42)* |
| `TASKS_RUNNER` | `auto` | How site tasks run in the background: `auto`, `spawn`, `fastcgi`, `inline` |
| `TASKS_PHP` | | PHP CLI binary for `spawn` (detected when empty) |

The site name (`name`), paths, session settings, `httpCache` (see [Deployment](#deployment)), [`access`](#members-only-access) and [`plugins`](#plugins) are set in `site/config.php`.

### Languages

*(station0 ≥ 0.11)* One content tree can be served in several languages. Turn it on in `site/config.php`:

```php
"languages" => [
    "cs" => ["label" => "Čeština"],                      // first = default, no prefix: /o-nas
    "en" => ["label" => "English", "locale" => "en_GB"], // /en/…
],
```

A translation is a file next to the page: `site/content/pages/o-nas/page.en.txt` holds the English title, fields and body. Anything it leaves out comes from `page.txt`, and assets and sub-pages are shared. `Slug: about-us` in the translation gives the page its own English URL (`/en/about-us`). In the admin, each page gets a tab per language.

Templates need two things:

- **Link with `url()`**, never with `page.urlPath`: `<a href="{{ url(p) }}">`, `<a href="{{ url('/guide') }}">`. `url()` adds the language prefix and translated slugs. `page.urlPath` stays the folder path that identifies a page in every language (`page('/o-nas')`, comparisons).
- **Say which language a page is in:** `<html lang="{{ lang|default('en') }}">`, plus a switcher from `translations(page)`. The skeleton's `layout.twig` has both; they appear only once `languages` is set.

Interface text that isn't content goes in `site/lang/<code>.yaml` and is printed with `{{ t('nav.menu') }}`. Links that editors type into fields can go through `url()` as well *(station0 ≥ 0.11.1)*: a page path like `/catalog` gets the language, while external URLs, `/media/…` files and `#anchors` come back unchanged.

```yaml
# site/lang/en.yaml
nav:
  menu: Menu
greeting: Hello {name}
```

`{{ t('greeting', {name: visitor.label}) }}` fills the placeholder. A missing key falls back to the default language, then to the third argument of `t()`, then to the key itself.

**What is shared and what isn't.** The page's structure — `Template`, `Sort`, `ChildOrder`, `AllowedChildTemplates`, `Group`, `Listing`, `Cascade`, `Access` — always comes from the default file, so the tree is the same in every language. `Status` and the publish dates can differ, so a translation can stay a draft while the original is live. Values that shouldn't be translated, such as a price or a product photo, get `translate: false` in the template manifest; they are edited on the default tab only:

```yaml
fields:
  subtitle: { type: text, label: Subtitle }                     # translated
  price:    { type: number, label: Price, translate: false }    # one value for all
```

**Untranslated pages.** With `"languageFallback" => "404"` (the default) a page without an English file is a 404 under `/en/…` and doesn't appear in English menus or listings. With `"content"` it is served with the default text, and `page.translated` is `false` so the template can say so.

**Redirects.** A rule in `_redirects.yaml` without `lang` matches in every language and sends visitors to the target in their own language. `lang: en` limits a rule to English requests; its `from` and `to` are then English public paths without the prefix. Changing a translated slug in the admin adds such a rule automatically, and the 404 log keeps each miss's language prefix.

**Collections** *(station0 ≥ 0.12)* translate the same way: `site/content/collections/people/ada-novak/item.en.txt` next to `item.txt`, and a tab per language on the item form. `collection()`, `collection_item()` and `render_collection_item()` return the current language with no template changes. Fields that are the same in every language get `translate: false` in `_collection.yaml`; `Sort` is always shared. In `"404"` fallback mode an item without a translation is left out of `collection()` in that language.

```yaml
# _collection.yaml
fields:
  role:  { type: text, label: Role }                          # translated
  photo: { type: image, label: Photo, translate: false }      # one value for all
```

**Blocks** *(station0 ≥ 0.13)* can share fields too: `translate: false` in a block's `schema.yaml`. A translated block takes those fields from the default page's block at the same position (same type). In a list, a `translate: false` subfield makes the list follow the default — the demo's gallery shares its photos and translates only captions and alt text; a photo added later appears in every language. On a translation tab these fields are read-only. Keep the block order of a translation the same as the original.

```yaml
# site/templates/blocks/gallery/schema.yaml
images:
  type: list
  item:
    src: { type: image, label: Image, translate: false }    # shared photos
    alt: { type: text, label: Alt text }                    # per language
```

**Browser language** *(station0 ≥ 0.13)*: `"languageDetect" => true` sends a first visit of `/` to the home page in the visitor's preferred language (302, `Vary: Accept-Language`). Clicks from the site's own language switcher are never redirected. Off by default; a cache in front of the site must respect `Vary`.

Translators get a "Not translated: <language>" filter above the page tree and "Start from the default text" on a translated tab. The demo's `/guide/multilingual` walks through all of it. Details: [docs/multilingual.md](https://github.com/lexislav/station0/blob/main/docs/multilingual.md).

### Plugins

*(station0 ≥ 0.10, experimental)* Optional features are turned on in `site/config.php`. A plugin that is not listed is never loaded:

```php
"plugins" => [
    "redirects" => [],                            // bundled with Station0
    "seo" => [],                                  // bundled with Station0
    "analytics" => [],                            // bundled, station0 >= 0.21
    "feed" => [],                                 // bundled, station0 >= 0.58
    \Acme\Station0Sitemap\Plugin::class => [],   // from a Composer package
],
```

**Redirects** *(station0 ≥ 0.10.1)*: `"redirects" => []` turns on the bundled redirect manager. When an editor renames a page's slug, the old URL and every URL below it get a 301 to the new place automatically; when they drag a page under another parent in the tree, the admin first asks whether to add that redirect (*station0 ≥ 0.28.1*, `"askOnMove" => false` adds it without asking). Deleting a live page asks what its address should do — redirect to the parent page, answer *410 Gone* or stay a 404 — and the rules that led to it follow the choice (*station0 ≥ 0.53*, `"askOnDelete"` / `"onDelete"`). You can add your own rules in `site/content/_redirects.yaml` or in the admin's **Redirects** tab. The tab also has a log of 404s (stored in SQLite) with filters and a suggested target for each path *(station0 ≥ 0.10.2)*, so fixing broken links is one click. Since station0 0.17.2 it also charts misses per day (still open vs. fixed), shows each path's recent trend and referrers — a miss linked from your own site points to the page with the broken link — groups misses that share a folder into one `{path*}` rule, redirects several selected paths at once and exports CSV. Since station0 0.24 the rule list has search, a kind filter and paging, an *Add a rule* button above it, and shows each rule's hits and last hit (every rule is counted unless its *Count hits* box is unticked, since station0 0.25.2; `"countAll" => false` makes not counting the default). Each page's edit form lists the old URLs that lead to it. Details: [docs/redirects.md](https://github.com/lexislav/station0/blob/main/docs/redirects.md).

**SEO** *(station0 ≥ 0.15)*: `"seo" => [...]` writes the page's `<title>`, meta description, canonical URL, Open Graph / X cards and `hreflang` through `{{ head_tags() }}`, and serves `/sitemap.xml` and `/robots.txt`. Editors get a **Search & sharing** section in the page form (description, share title and image, noindex). The sitemap lists only pages search engines may index — no drafts, members-only pages or noindex pages. robots.txt carries an AI crawler policy with two switches: `ai.training` (crawlers that collect pages for model training) and `ai.search` (AI answers that link to the site). Admins can switch the AI policy at **Settings → Plugins → seo** (`/admin/seo/settings`) *(≥ 0.15.9)* unless `ai` is set in `site/config.php`. Under the form section, a **Search & sharing preview** *(≥ 0.15.10)* shows the search result and the share card as you type, fills every empty field with the value that will be used ("Auto: …") and measures Meta title and Meta description in characters and pixels. Set `indexing` to false on staging. `"indexnow" => true` *(≥ 0.15.6)* tells Seznam, Bing and the other IndexNow engines about published, changed, moved and deleted pages right away (key from `INDEXNOW_KEY` or a generated `writable/indexnow.key`). The layout prints its own `<title>` only where the plugin doesn't (error and sign-in pages, or with the plugin off). Details: [docs/seo.md](https://github.com/lexislav/station0/blob/main/docs/seo.md).

**Analytics** *(station0 ≥ 0.21)*: `"analytics" => []` counts visitors without cookies and without a consent banner. Page views are counted on the server from the page request, after the response is sent; no cookies, nothing in the browser's storage, no IP address or user agent stored — visitors are told apart within one day by a hash with a random daily key that is deleted the next day. Bots, prefetches, browsers sending Global Privacy Control / Do Not Track and signed-in editors are not counted. The report is in the admin under **Tools → Traffic**: a period compared with the previous one, visitors / visits / page views / bounce rate (its change in percentage points), a chart of visitors and page views, views per visit or bounce rate *(≥ 0.35)*, and tables of pages, entry and exit pages, channels, sources, campaigns (UTM), devices, browsers, OS and languages — click a row to filter the whole report, export CSV. The dashboard gets a **Traffic** widget and each page's edit form a **Traffic (30 days)** panel. `"collect" => "beacon"` counts with a small script instead (for HTML served from a CDN or proxy cache), `"both"` adds time on page; the script comes through `{{ head_tags() }}`. Data lives in `writable/analytics.sqlite` (single views 30 days, daily summaries 25 months). Mention the measurement in your privacy policy — the docs have a ready Czech and English text. With `"both"` the report counts only views the script confirmed and shows bots posing as browsers as one line *(≥ 0.37)*; in `server` / `beacon` mode visits at a machine's pace (20+ pages at an even, few-second rhythm) are left out the same way *(≥ 0.38)*. The script's endpoint is rate-limited per network *(≥ 0.39)*. Details: [docs/analytics.md](https://github.com/lexislav/station0/blob/main/docs/analytics.md), demo topic `/guide/analytics`.

**Feeds** *(station0 ≥ 0.58)*: `"feed" => []` publishes every stream as an RSS 2.0 feed at `<stream>/feed.xml` (on a multilingual site per language, `/en/news/feed.xml`), and `/feed.xml` lists the newest entries of all of them — for feed readers, aggregators and RSS campaigns of newsletter tools (Ecomail, Mailchimp). Entries are what an anonymous visitor may see: live, listed, never members-only; scheduled pages join on their date. Each has the page URL, date, author, a summary (the `perex` / `summary` field, else the start of the text) and the article image; `"fullContent" => true` puts in the whole text, `"format" => "atom"` writes Atom, `"limit"` sets the number (20). Pages announce their feeds in `<head>` through `{{ head_tags() }}`, and `feeds(page)` gives templates a visible link. Own feeds: `"feeds" => [["source" => "/blog", "template" => "article"]]` (also `path`, `deep`, `title`, `format` per feed) — this demo lists only the blog's articles. Details: [docs/feed.md](https://github.com/lexislav/station0/blob/main/docs/feed.md), demo `/blog/feed.xml`, topic `/guide/streams`.

**Behind a proxy** *(station0 ≥ 0.37)*: on shared hosting behind a proxy (Forpsi, Wedos), Cloudflare or a load balancer PHP sees the proxy's address for everyone. Add `"proxy" => ["trusted" => "auto"]` to `site/config.php` (or a list of the proxy's CIDRs; `"*"` only when the site can't be reached past the proxy): the visitor's address is then read from `X-Forwarded-For` from the right, so a browser can't fake it — rate limits and analytics tell visitors apart again — and https from `X-Forwarded-Proto`. The analytics report warns when this is missing. Details: [docs/routing.md → Behind a proxy](https://github.com/lexislav/station0/blob/main/docs/routing.md#behind-a-proxy-037).

**Shared hosting / network storage** *(station0 ≥ 0.40)*: the relation and search indexes, the search log, the 404 log and the analytics statistics are SQLite files in WAL mode, which does not work when the web root sits on network storage shared between web nodes. Symptoms in `writable/logs/app.log`, mostly while a crawler sends many requests at once: `disk I/O error`, `database is locked`, `file is not a database`. Set `"sqlite" => ["journal" => "delete"]` in `site/config.php` (and ask the host whether the storage is NFS / shared). `php vendor/bin/console sqlite:check` *(station0 ≥ 0.41.2)* run on the server tests WAL there, names the file system and counts those errors in the log, then prints the setting to use. Pages never fail because of it — a busy store answers empty for that request — but "related" lists and search miss results meanwhile. Before station0 0.60.18 the search index file also grew with every full rebuild (after some updates, or an edited schema), which slowed down searches for common words on such storage; after updating, run `php vendor/bin/console search:rebuild` once to shrink it. Since station0 0.64 a damaged statistics, 404 log or search log file is found by a daily check and repaired by itself; the file as it was is kept next to it (`….before-repair-<date>`, `….damaged-<date>`). Statistics that can't be repaired safely are kept too: counting stops and the Traffic page says so. The accounts in `writable/db.sqlite` are only checked, never repaired, so back that file up regularly. *Settings → Databases* in the admin checks all of them. Details: [station0 README → Shared hosting / network storage](https://github.com/lexislav/station0/blob/main/README.md#shared-hosting--network-storage-sqlite).

A short name loads a plugin bundled with Station0. Plugins can add admin tabs, routes, console commands, panels on the page edit form and *(station0 ≥ 0.14)* their own fields in it, saved with the page. *(station0 ≥ 0.67)* They can also prefill a template's own page field on a new page for whoever is signed in, for example the editor's author page.

**Plugin settings** *(station0 ≥ 0.15.9)*: a plugin may let admins change some of its options in the admin. **Settings → Plugins** lists the enabled plugins (bundled or Composer package, with its version) and links to each one's settings form at `/admin/<plugin>/settings`. Saved values go to `site/content/_plugins/<plugin>.yaml` — only those that differ from the defaults, so commit and deploy the file with the rest of `site/content/`. The order of precedence is plugin defaults ← saved settings ← `site/config.php`: an option set in the config wins and shows read-only in the form. Leave an option out of the config when the people running the site should own it.

`{{ head_tags() }}` in `site/templates/layout.twig` *(station0 ≥ 0.14)* prints the `<head>` tags plugins contribute (meta, link, JSON-LD). Without such a plugin it prints nothing, so keep it in your layout: a plugin turned on later works without template changes. `php vendor/bin/console plugins:list` shows what is enabled. Since station0 0.27 the admin runs inline scripts only with a per-request nonce: a plugin from a Composer package whose admin templates have inline `<script>` blocks needs a release that adds `nonce="{{ csp_nonce() }}"` (the bundled plugins already do). Details: [docs/plugins.md](https://github.com/lexislav/station0/blob/main/docs/plugins.md).

---

## Command line

Run from the project root:

```bash
php vendor/bin/console user:create <username> <email> [admin|chief-editor|editor|contributor|member]   # role defaults to editor
php vendor/bin/console user:reset-password <email>
php vendor/bin/console user:2fa-reset <username|email>   # turn off someone's two-factor sign-in (station0 >= 0.41)
php vendor/bin/console mail:test <email>   # send a test e-mail with the MAIL_* settings (station0 >= 0.36)
php vendor/bin/console cache:clear
php vendor/bin/console index:rebuild             # re-read all content into the content index (station0 ≥ 0.16)
php vendor/bin/console search:rebuild            # build the full-text search index in one go (station0 ≥ 0.17)
php vendor/bin/console relations:rebuild         # build the reverse-relation store in one go (station0 ≥ 0.18)
php vendor/bin/console sqlite:check              # are the databases sound (≥ 0.64), does SQLite's WAL work on this storage? (station0 ≥ 0.41.2)
php vendor/bin/console assets:relink --dry-run   # deprecated, goes in the next minor release: old absolute /media links → page-local names
php vendor/bin/console assets:sanitize-svg [--dry-run]   # clean SVGs stored by hand or before 0.11 (station0 ≥ 0.11)
php vendor/bin/console assets:shrink [--dry-run]  # shrink stored images with the media.shrink settings (station0 ≥ 0.51)
php vendor/bin/console pages:orphans [--delete]   # sub-pages left on disk by deletes before 0.56 (station0 ≥ 0.56)
php vendor/bin/console fields:check [--template=a,b] [--collection=c]   # published content missing required fields (station0 ≥ 0.19.1)
php vendor/bin/console thumbs:warm [baseUrl]      # pre-generate thumbnails, every language (site must be running)
php vendor/bin/console thumbs:clear              # delete generated thumbnails
php vendor/bin/console collections:retitle [name] [--dry-run]   # rebuild computed collection titles (station0 ≥ 0.10)
php vendor/bin/console task:list                 # site tasks (site/tasks/)
php vendor/bin/console task:run <name> [--param=value]
php vendor/bin/console plugins:list              # enabled plugins, their commands (station0 ≥ 0.10)
php vendor/bin/console redirects:list            # redirects plugin: rules, test a URL, 404 log
php vendor/bin/console redirects:test /old/path
php vendor/bin/console redirects:404
php vendor/bin/console seo:sitemap               # seo plugin: also seo:robots, seo:llms [--full]
php vendor/bin/console seo:indexnow --all [--dry-run]   # submit every indexable URL to IndexNow (station0 ≥ 0.15.6)
php vendor/bin/console feed:list                 # feed plugin: the feeds and their URLs; feed:show <path> prints one (station0 ≥ 0.58)
php vendor/bin/console analytics:stats           # analytics plugin: also analytics:export, analytics:rollup, analytics:purge
```

---

## Deployment

1. Upload the project (or `git pull` it) and run `composer install --no-dev`.
2. Point the web server's **document root at `public/`**. Nothing outside it should be publicly reachable.
   A host with a fixed document root name (often `www/` on shared hosting) *(station0 ≥ 0.31)*: rename the folder — `mv public www` — and Station0 finds it by its `index.php` (or set `PUBLIC_DIR=www` in `.env`, or `paths.public` in `site/config.php`). Everything this guide says about `public/` then applies to `www/`; the dev server runs with `php -S localhost:8080 -t www www/index.php`, and `wipe-demo` resets `www/assets/` instead.
3. Make `writable/` and `site/content/` writable by the web server (the admin writes content files and uploads).
4. In `.env`: set `DEBUG=false`, the real `BASE_URL`, and `HTTPS=true` if applicable.
5. Visit `/admin` to create the first admin, or use `user:create`.

**Apache:** `public/.htaccess` already contains the rewrite rules. Enable `mod_rewrite` and `AllowOverride All`:

```apache
<VirtualHost *:80>
    ServerName mysite.local
    DocumentRoot "/path/to/mysite/public"
    <Directory "/path/to/mysite/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

If Apache shows its own "Not Found" page on `/admin`, the rewrite isn't applied. Check `mod_rewrite` and `AllowOverride`.

**nginx:**

```nginx
root /path/to/mysite/public;
location / {
    try_files $uri /index.php$is_args$args;
}
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
}
```

**One host, HTTPS:** Station0 already sends one 301 for other spellings of a page path (case, trailing slash, `//`). Choosing `www` or not and redirecting `http` → `https` is the web server's job, before PHP runs — otherwise every page answers on several origins. `public/.htaccess` has the Apache rules commented out; for nginx and proxies that terminate TLS see [docs/routing.md → Host and scheme](https://github.com/lexislav/station0/blob/main/docs/routing.md#host-and-scheme). Keep `BASE_URL` (and the SEO plugin's `canonicalBase`) on the same host and scheme.

**HTTP caching** *(station0 ≥ 0.15.5)*: anonymous page views start no PHP session and are cacheable — `Cache-Control: public, max-age=0, must-revalidate`, `Vary: Cookie`, a `Last-Modified` header and an empty 304 when the page is unchanged, so a CDN or reverse proxy in front of the site revalidates cheaply. Pages with a form (they print `csrf.name` / `csrf.value`) and signed-in visitors get `private, no-store`; in `layout.twig` keep a form inside `{% if visitor.authenticated %}` (as the demo's sign-out button is), or every page turns private. Templates that show the time or outside data: set `"httpCache" => false` in `site/config.php`. Details: [docs/routing.md → HTTP caching](https://github.com/lexislav/station0/blob/main/docs/routing.md#http-caching-0155).

**Content index** *(station0 ≥ 0.16)*: menus, `child_pages()`, `collection()` and the admin lists read a compiled index (`writable/cache/content-index.php`) instead of parsing every content file per request. By default (`"index" => ["check" => "mtime"]`) files changed by hand, by `git pull` or rsync are noticed on the next request. Large sites can set `"check" => "version"` (no per-request file checks); then add `php vendor/bin/console cache:clear` to the deploy script, or listings keep showing the old content. Details: [docs/content-index.md](https://github.com/lexislav/station0/blob/main/docs/content-index.md).

**Security headers:** the admin (`/admin/…`) already sends headers that stop other sites from framing it (`X-Frame-Options`, `Content-Security-Policy: frame-ancestors`, plus `Referrer-Policy` and `X-Content-Type-Options`), and its `Content-Security-Policy` lets admin pages run only scripts from the site itself and inline scripts carrying the request's nonce *(station0 ≥ 0.27)*, so a script injected into content does not run in the admin. Public pages get none from Station0. Add the ones you want in the web server, for example on Apache with `mod_headers`:

```apache
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
```

**Backups:** `site/` holds your content, templates and redirect rules — keeping it in Git is the easiest backup. Back up `writable/db.sqlite` too: it holds the accounts. Previous versions of pages and items *(station0 ≥ 0.61)* are in `writable/history/`; back it up as well if you want to keep them, and keep `writable/` when you deploy.

### What's in the database

Content never goes into the database. `writable/db.sqlite` (created automatically, needs `pdo_sqlite`) holds only runtime data:

| Data | Tables | Since |
|---|---|---|
| Admin, chief editor, editor, contributor and member accounts, password resets, login throttling, two-factor secrets and recovery codes (0.41) | `users*` | always |
| Browsers trusted after the 2FA code (hashed tokens) | `station0_trusted_devices` | 0.44 |
| Member sign-ins (pass cookies) and one-time sign-in links | `station0_passes`, `station0_login_links` | 0.9 |
| Rate limits for sign-ins and site actions | `station0_throttle` | 0.9 |
| Which plugin migrations have run | `station0_migrations` | 0.10 |

The analytics plugin *(station0 ≥ 0.21)* keeps its statistics in a file of its own, `writable/analytics.sqlite` (no IPs or user agents; `cache:clear` keeps it). So does the redirects plugin with its 404 log and hit counts: `writable/redirects.sqlite` *(station0 ≥ 0.60.19)*. Older versions kept them in `db.sqlite`; they move over by themselves on the first use.

Losing it means re-creating accounts, and members sign in again; the content is unaffected. The key of the encrypted 2FA secrets (`writable/2fa.key` or `TWO_FACTOR_KEY`) belongs with the site, not in the same backup as the database.

---

## Updating Station0

The CMS core is a normal Composer dependency:

```bash
composer update lexislav/station0
php vendor/bin/console cache:clear
```

Your `site/` directory is never touched. Update regularly: releases also raise the floors of dependencies with security fixes (station0 0.15.8: PHPMailer, Twig, Symfony YAML), and `composer update lexislav/station0` pulls them in. Check the [Station0 changelog](https://github.com/lexislav/station0/blob/main/CHANGELOG.md) for new features and upgrade notes.

---

## License

MIT
