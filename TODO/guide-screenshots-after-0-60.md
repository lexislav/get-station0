---
title: Re-take /guide screenshots that predate station0 0.51–0.60
status: open
priority: medium
area: guide
created: 2026-12-20
related: scripts/screenshots/README.md, site/content/pages/guide/editor-layout/topic.txt
---

## Problem

Some admin screenshots in `/guide` were taken before later station0
releases changed what they show:

- **`guide/editor-layout/editor-layout-add-block.webp`** (taken on 0.49) —
  the *Add block* list has no **Image** and **Video** block, both added to
  the demo afterwards. The caption in `editor-layout/topic.txt` now says the
  picture predates them; re-take it and drop that remark.
- **Cosmetic, the 1440×900 shots taken on 0.50** — the sidebar footer reads
  `station0 · 0.50.0`: `admin/admin-page-editor`, `admin/admin-page-tree`,
  `admin/admin-profile-dark`, `admin/admin-quick-search`,
  `admin-menu-groups/admin-menu-group`, `collections/collections-list`,
  `editor-layout/editor-layout-product`, `-details`, `-person`,
  `media/media-image-defaults`, `plugins/plugins-settings`,
  `queries/queries-used-by`, `redirects/redirects-404`,
  `redirects/redirects-rules`, `search/search-log`,
  `streams/streams-records`, `tasks/tasks-run`,
  `analytics/analytics-traffic`.

The wider admin of 0.60 starts above ~1460 px, so the 1440 px shots are
not wrong because of it.

## Why it matters / why deferred

The Add block picture contradicts the demo (two block types missing). The
footer version is only cosmetic. Deferred from the 0.41–0.60 docs audit,
which changed text only.

## Proposed fix

Run `scripts/screenshots/shoot.py` against the current station0 (shot list
in `scripts/screenshots/README.md`), at least for `editor-layout-add-block`;
update its caption; rebuild the wipe-demo manifest
(`php site/tasks/_wipe-demo/build-manifest.php`).

## Done when

`editor-layout-add-block.webp` shows every block type of the `blocks`
template (Image and Video included), the caption no longer mentions its
age, and the full-window shots show a current version in the footer.
