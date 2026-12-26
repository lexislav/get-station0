# Admin screenshots of the /guide

Dev-only (`scripts/` is `export-ignore`, so new sites never get this). The
images themselves are demo content: page-local files next to each topic,
listed in the wipe-demo manifest, so a blank site loses them.

## Re-take them

```bash
python3 scripts/screenshots/shoot.py              # all shots
python3 scripts/screenshots/shoot.py seo 404      # only names containing "seo" or "404"
php site/tasks/_wipe-demo/build-manifest.php      # after adding or renaming a shot
```

Needs PHP, Google Chrome (or `CHROME=/path/to/chrome`) and `cwebp`
(`brew install webp`). Python 3, standard library only — the script talks to
Chrome over the DevTools protocol itself.

What it does, so the repo stays untouched apart from the `.webp` files:

1. Copies the repo (with `vendor/`) to a temp dir; a fresh `writable/`.
2. `.env` from `.env.example` with `ADMIN_LOCALE=en`, `DEBUG=false`,
   `BASE_URL=http://localhost:8097`; the search log switched on in the copy's
   `site/config.php`.
3. Creates one test account: `admin` / `admin@example.test`, a random
   password that is never printed or stored.
4. Seeds demo data: 29 public searches (two without results), then runs the
   demo's own `demo-stats` task (`--replace`) — two years of traffic and a
   404 log with folder clusters, referrers and daily history, the same data a
   new demo site gets from `create-project`.
5. Starts `php -S localhost:8097` and headless Chrome (port 9337;
   `SHOT_PORT` / `SHOT_CDP_PORT` change them), signs in, takes the shots,
   converts them with `cwebp -q 80`, deletes the temp dir.

Window: **1440 × 900 CSS px, light theme**, English admin, Mac shortcut
labels (⌘K). Full-window shots are 1440 px wide; clipped shots are taken at
up to 2× and kept ≤ 1600 px. The guide shows them through Markdown, so
Station0 thumbnails them to 1200 px.

Known quirk: the empty date inputs show the placeholder in the OS locale
(`dd.mm.rrrr` on a Czech Mac) — Chrome takes it from macOS, not from the
page locale.

## Shot list

The list lives in `SHOTS` at the top of `shoot.py` (name, topic folder, URL,
options). Options: `clip` (CSS selectors; the shot is their bounding box),
`do` (a setup step), `scroll`, `top`, `wait`.

| File | Topic | URL | Setup |
|---|---|---|---|
| `admin-dashboard.webp` | admin | `/admin` | two pages saved first, for *Continue where you left off* |
| `admin-dashboard-adjust.webp` | admin | `/admin/dashboard/edit?for=everyone` | *Most read* added for the blog, not saved |
| `admin-page-tree.webp` | admin | `/admin/pages` | — |
| `admin-page-editor.webp` | admin | `/admin/pages/catalog/desk-lamp/edit` | — |
| `admin-files-used-by.webp` | admin | same | clip `#page-files`, `#used-by` |
| `admin-quick-search.webp` | admin | `/admin/pages` | ⌘K dialog opened, query "lamp" |
| `admin-edit-conflict.webp` | admin | `/admin/pages/guide/typography/edit` | the copy's `topic.txt` is changed on disk after the form opened, then Save |
| `admin-profile-dark.webp` | admin | `/admin/profile` | Appearance → Dark (set back to System afterwards) |
| `editor-layout-product.webp` | editor-layout | `/admin/pages/catalog/desk-lamp/edit` | — |
| `editor-layout-details.webp` | editor-layout | same `#tab-details` | — |
| `editor-layout-add-block.webp` | editor-layout | `/admin/pages/work/edit` | header *Add block* opened, clipped to `.builder-head` + menu |
| `page-builder-layout.webp` | page-builder | `/admin/pages/guide/page-builder/edit` | clip `.block-item.is-layout` |
| `editor-layout-person.webp` | editor-layout | `/admin/collections/people/ada-novak/edit` | — |
| `streams-records.webp` | streams | `/admin/pages?view=streams&stream=%2Fblog` | — |
| `streams-categories-picker.webp` | streams | `/admin/pages/blog/editing-basics/edit` | "be" typed into the Categories picker (≥ 0.54), clip `fieldset.page-fields` + `.chip-listbox` |
| `admin-menu-group.webp` | admin-menu-groups | `/admin/groups/catalog` | — |
| `collections-list.webp` | collections | `/admin/collections/people` | — |
| `seo-preview.webp` | seo | desk lamp `#tab-seo` | clip Search & sharing + preview |
| `search-log.webp` | search | `/admin/search-log?days=30` | seeded searches |
| `queries-used-by.webp` | queries | `/admin/collections/blog-categories/news/edit` | — |
| `redirects-rules.webp` | redirects | `/admin/redirects` | — |
| `redirects-rule-form.webp` | redirects | `/admin/redirects?edit=93aa1952cd` (the `/docs/{path*}` rule) | clip `#rule-form` |
| `redirects-404.webp` | redirects | `/admin/redirects/404` | `demo-stats` 404 log |
| `redirects-404-path.webp` | redirects | `/admin/redirects/404?q=/blog/editing-basic` | log filtered to one path (linked from the site), clip `.redirects-filter` + `.r404-scroll` |
| `analytics-traffic.webp` | analytics | `/admin/analytics?period=90d` | `demo-stats` traffic |
| `analytics-widget.webp` | analytics | `/admin` | clip `#widget-analytics-traffic` |
| `tasks-run.webp` | tasks | `/admin/tasks/content-report` | Run clicked, waits for the output |
| `plugins-settings.webp` | plugins | `/admin/seo/settings` | — |
| `media-image-defaults.webp` | media | `/admin/pages/guide/media/edit` | *Enlarge* on the first gallery row: lightbox + `_media.yaml` defaults panel |
| `admin-history.webp` | admin | `/admin/pages/blog/editing-basics/edit` | saved twice with another title, then *History*; last, because it changes the page |

A new shot: add a row to `SHOTS`, run the script for it, put
`![meaningful alt](name.webp)` and an italic caption into the topic's text
block, rebuild the manifest. Keep alt text a description of what the image
shows, not its file name.
