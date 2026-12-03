---
title: README — link station0 docs/routing.md (www/https redirects, cacheable public pages)
status: open
priority: low
area: docs
created: 2026-12-03
related: [README.md, AGENTS.md, vendor/lexislav/station0/docs/routing.md]
---

## Problem

station0 0.15.4 and 0.15.5 changed two things a site owner should know when
deploying, and the skeleton README doesn't mention either of them:

- **One URL per page (0.15.4).** `/guide/`, `/GUIDE` and similar forms now
  get a 301 to the canonical form. Host and scheme (www → non-www,
  http → https) are still the web server's job.
  `docs/routing.md` → "Host and scheme" has nginx and `.htaccess` rules.
- **Cacheable public pages (0.15.5).** Sessions start lazily. Anonymous page
  responses get `Cache-Control: public, max-age=0, must-revalidate`, a
  `Last-Modified` header and a 304 when it still matches
  (`docs/routing.md` → "HTTP caching"). A CDN or reverse proxy in front of
  the site can now cache them.

The README's server-setup section (Apache vhost, nginx block, security
headers) is where people look, but it doesn't link the routing doc.

## Why it matters / why deferred

Without the host/scheme redirect, a site still answers on both `www` and
non-`www` (and on http), which duplicates every URL. That is the gap 0.15.4
leaves to the server. This was found at the end of the 0.15.5 work. It is
skeleton docs only, so it wasn't part of the library PRs.

## Proposed fix

- Next to the Apache / nginx snippets in README.md, add a short "One host,
  https" paragraph: the redirect rules (or a link to
  `docs/routing.md#host-and-scheme`), and a note that the app already
  normalizes paths.
- Add one line on HTTP caching: anonymous pages are cacheable since 0.15.5,
  and a page that renders a form or a signed-in page stays `private,
  no-store`.
- Add a pointer in AGENTS.md's docs list:
  `vendor/lexislav/station0/docs/routing.md`.
- Optionally, add the https / no-www rules (commented) to
  `public/.htaccess`.

## Done when

- The README links `docs/routing.md` and shows or links the host/scheme
  rules. AGENTS.md lists the doc.
- Bundled with the next skeleton change (no release of its own needed).
