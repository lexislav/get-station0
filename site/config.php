<?php

return function (
    string $station0Root,
    string $siteRoot,
    string $projectRoot = "",
): array {
    if ($projectRoot === "") {
        $projectRoot = dirname($siteRoot);
    }

    return [
        "name" => "Station0",
        "baseUrl" => $_ENV["BASE_URL"] ?? "http://localhost:8080",
        "debug" => filter_var($_ENV["DEBUG"] ?? false, FILTER_VALIDATE_BOOLEAN),
        "adminPath" => rtrim($_ENV["ADMIN_PATH"] ?? "/admin", "/"),

        // Languages (station0 >= 0.11). The first one is the default and has no
        // URL prefix; the others are served under /en/… from the same content
        // tree, with translations in page.en.txt next to each page. Templates
        // link with url(page) / url('/path'). See station0 docs/multilingual.md.
        // "languages" => [
        //     "cs" => ["label" => "Čeština"],
        //     "en" => ["label" => "English", "locale" => "en_GB"],
        // ],
        // "languageFallback" => "404",  // '404' | 'content' (untranslated pages show the default text)
        // "languageDetect" => true,     // station0 >= 0.13: send first visits of / to the browser's language

        // Admin UI language (station0 >= 0.5). Shipped translations: 'en', 'cs'.
        // Unknown locales and missing keys fall back to the English base.
        "admin_locale" => $_ENV["ADMIN_LOCALE"] ?? "cs",

        // Site timezone (station0 >= 0.9). Front-matter datetimes (PublishedAt,
        // PublishAt, ExpireAt) are stored and read in this zone.
        "timezone" => $_ENV["TIMEZONE"] ?? "Europe/Prague",

        // HTTP caching of public pages (station0 >= 0.15.5). Anonymous page
        // views get Cache-Control: public, max-age=0, must-revalidate, a
        // Last-Modified header and a 304 when unchanged. Set false when
        // templates show the time or outside data (then: no-cache).
        // "httpCache" => true,

        // Behind a proxy (station0 >= 0.37): shared hosting (Forpsi, Wedos),
        // Cloudflare or a load balancer — PHP then sees the proxy's address.
        // Trust it, and the visitor's address is read from X-Forwarded-For
        // (right to left, so a browser can't fake it): rate limits and
        // analytics tell visitors apart again, https comes from
        // X-Forwarded-Proto. "auto" = private / loopback ranges; or a list of
        // CIDRs; "*" only when the site is reachable through the proxy alone.
        // Tools → Traffic warns when it is missing. See station0 docs/routing.md.
        // "proxy" => ["trusted" => "auto"],

        // SQLite on shared / network storage (station0 >= 0.40): the relation
        // and search indexes, the search log, the 404 log and analytics use WAL, which
        // needs shared memory a web root shared between nodes (NFS) doesn't
        // give. If app.log shows "disk I/O error" / "database is locked" /
        // "file is not a database" during crawler bursts, switch to "delete".
        // busyMs = how long to wait for a lock.
        // "sqlite" => ["journal" => "delete", "busyMs" => 2000],

        // Content index (station0 >= 0.16): listings read
        // writable/cache/content-index.php instead of parsing every content
        // file. 'mtime' (default) notices files edited by hand on the next
        // request; 'version' is faster on large sites but needs
        // `php vendor/bin/console cache:clear` after edits outside the admin
        // (add it to the deploy script).
        // "index" => ["check" => "mtime"],

        // Content history (station0 >= 0.61): every save that changes the text of
        // a page or collection item keeps the version it replaced; *History* on
        // the edit form compares and restores them. On by default, 20 versions
        // per entry and language (1-500), false = off. Stored in
        // writable/history/ — back it up with site/content/.
        // "history" => ["keep" => 20],

        // Search log (station0 >= 0.17.1): count what visitors search for on the
        // site — words only, no IP or visitor — and show top queries and those
        // without results in the admin (Tools → Search log). Off by default.
        // Bots and signed-in admin users don't count (>= 0.60.18).
        // "search" => ["log" => true, "logDays" => 365],

        // Typography per language (station0 >= 0.32): typographic quotes,
        // non-breaking spaces (one-letter words, 5 kg, 1. 1. 2026), dashes and
        // … in rendered text; |typo does the same in templates. Only the output
        // changes. true = every site language (one-language site: "locale");
        // or "cs", or ["cs" => ["numbers" => true], "en" => false].
        // The demo is in English. See /guide/typography and
        // vendor/lexislav/station0/docs/typography.md.
        "typography" => "en",

        // Layout block (station0 >= 0.60): the widths image `sizes` are
        // computed from in a column (block_sizes()). Keep them equal to the
        // ".columns" rules in public/assets/site.css; these are the defaults.
        // "blocks" => ["contentWidth" => 1040, "gap" => 32, "stackBelow" => 720, "edge" => 48],

        // Admin editor preferences (station0 >= 0.7).
        // blockCollapse: 'remember' (default) | 'expanded' | 'collapsed' —
        // initial collapse state of block editors on the page edit screen.
        // require2fa (station0 >= 0.41): true = every admin account must set
        // up two-factor sign-in, or a list of roles (['admin']); false = each
        // person's choice on their profile. Set per environment in .env:
        // ADMIN_REQUIRE_2FA=true | admin,chief-editor (production), unset elsewhere.
        // trustDays (station0 >= 0.44): days a browser ticked "Trust this
        // device" at the 2FA code asks for the password only (default 30,
        // 0 = no such option).
        "admin" => [
            "blockCollapse" => $_ENV["ADMIN_BLOCK_COLLAPSE"] ?? "remember",
            // "trustDays" => 30,
            "require2fa" => match ($r = strtolower(trim($_ENV["ADMIN_REQUIRE_2FA"] ?? ""))) {
                "", "false", "0", "no" => false,
                "true", "1", "yes", "all" => true,
                default => array_values(array_filter(array_map("trim", explode(",", $r)))),
            },
        ],

        // Site tasks (station0 >= 0.8) — scripts in site/tasks/*.php.
        // runner: how admin / hook runs start in the background:
        //   'auto' (default) = spawn → fastcgi → inline
        //   'spawn'   detached `php vendor/bin/console task:worker` (needs exec())
        //   'fastcgi' after the response, in the same PHP-FPM worker
        //   'inline'  synchronously, within the request
        // php: PHP CLI binary for 'spawn' (detected when empty).
        "tasks" => [
            "runner" => $_ENV["TASKS_RUNNER"] ?? "auto",
            "php" => $_ENV["TASKS_PHP"] ?? "",
        ],

        // Members-only access (station0 >= 0.9). The site stays public
        // ('mode' => 'public'); only pages with `Access: members` in their
        // front matter (here /members) need a signed-in visitor. See
        // /guide/members and the station0 README.
        "access" => [
            "mode" => "public",           // 'public' (default) | 'members' = gate the whole site
            "redirect" => "/login",       // anonymous visitors of gated pages go here
            "loginPath" => "/login",      // member sign-in (site template login.twig)
            "rememberDays" => 365,
        ],

        // Upload limits (station0 >= 0.29): site-wide defaults; an image / file
        // field may set its own `max_size` / `accept`. Large files go up in
        // chunks of chunkSize (never above PHP's per-request limit) — the web
        // server must accept one (nginx client_max_body_size). See station0 docs/media.md.
        // "media" => ["maxImageSize" => "8MB", "maxSize" => "32MB", "chunkSize" => "8MB"],
        // Shrink uploaded images (station0 >= 0.51, off by default): JPEG / PNG / WebP
        // larger than the box are shrunk after the upload has answered, one at a
        // time; same file name, format and mtime; failures keep the original. On
        // without "maxImageSize" ⇒ the image upload cap is 20 MB. Existing files:
        // php vendor/bin/console assets:shrink --dry-run. See station0 docs/media.md.
        // "media" => ["shrink" => ["maxWidth" => 2560, "maxHeight" => 2560, "quality" => 85]],

        // Plugins (station0 >= 0.10, experimental) — optional features; a plugin
        // that is not listed is never loaded. Short name = bundled with station0,
        // otherwise the class of a Composer package. Some options can also be
        // changed in the admin (Settings → Plugins, station0 >= 0.15.9); an option
        // set here wins over the saved one. See station0 docs/plugins.md.
        "plugins" => [
            // Redirect manager (station0 >= 0.10.1): 301s when a page is renamed
            // or moved, rules in site/content/_redirects.yaml, 404 log with a
            // trend chart, referrers and bulk tools (>= 0.17.2; daily history
            // kept "logDays" => 90). See /guide/redirects and station0 docs/redirects.md.
            "redirects" => [],
            // SEO (station0 >= 0.15): <title>, meta description, canonical,
            // Open Graph / X cards, hreflang, /sitemap.xml, /robots.txt with an
            // AI crawler policy. Per-page fields in the page form ("Search &
            // sharing"). See /guide/seo and station0 docs/seo.md.
            "seo" => [
                // Production origin for canonical / sitemap URLs (default: baseUrl).
                // "canonicalBase" => "https://example.com",
                // Staging / preview hosts: noindex everything (or env STATION0_NOINDEX=1).
                "indexing" => filter_var($_ENV["SEO_INDEXING"] ?? true, FILTER_VALIDATE_BOOLEAN),
                // "title" => "{title} · {site}",
                // "titleHome" => "{site} — a flat-file CMS",
                // "description" => "Default meta description of the site.",
                // "image" => "/assets/og.jpg",      // default share image (1200×630)
                // "locale" => "en_GB",              // og:locale (single-language sites)
                // "twitter" => "@studio",
                // "verification" => ["google" => "…", "bing" => "…", "seznam" => "…"],
                // "noindexTemplates" => [],
                // "sitemapExclude" => [],
                // AI crawlers: training = model training (GPTBot, ClaudeBot,
                // Google-Extended, CCBot …), search = AI answers with source links
                // (OAI-SearchBot, PerplexityBot …). Both allowed by default.
                // Without "ai" here, admins switch them at Settings → Plugins → seo
                // (station0 >= 0.15.9, saved in site/content/_plugins/seo.yaml);
                // a key set here wins and is shown read-only there.
                // "ai" => ["training" => false, "search" => true],
                // Structured data (JSON-LD, station0 >= 0.15.1): the publisher,
                // social profiles, site search and template ⇒ schema.org types.
                // "organization" => ["type" => "Organization", "name" => "Studio", "logo" => "/assets/logo.png",
                //     "email" => "hello@example.com"],
                // "social" => ["https://github.com/studio", "https://www.linkedin.com/company/studio"],
                // "searchUrl" => "/search?q={query}",
                // "schema" => ["article" => "BlogPosting", "product" => ["type" => "Product",
                //     "image" => "hero", "map" => ["offers.price" => "price", "offers.priceCurrency" => "EUR"]]],
                // "faq" => ["block" => "faq"],     // FAQ blocks ⇒ FAQPage; false = off
                // For AI readers (station0 >= 0.15.2): /llms.txt, /llms-full.txt and
                // /<page>.md. The intro is edited on the home page.
                // "llms" => [
                //     "summary"     => "One sentence about the site.",
                //     "sections"    => ["/guide" => "Guide", "/blog" => "Blog", "/"],
                //     "newestFirst" => ["/blog"],
                //     "fullExclude" => ["login"],
                //     "fullLimit"   => "2MB",
                // ],
                // "markdown" => true,             // /<page>.md + Accept: text/markdown
                // IndexNow (station0 >= 0.15.6): tell Seznam, Bing, Yandex … right away
                // when a page is published, renamed, moved or deleted (Google uses the
                // sitemap). Key: env INDEXNOW_KEY, else generated writable/indexnow.key,
                // served at /<key>.txt. Never sent from localhost / *.test / *.local or
                // while indexing is off. After switching it on: console seo:indexnow --all.
                // "indexnow" => true,             // or ["endpoint" => "https://search.seznam.cz/indexnow"]
            ],
            // Analytics (station0 >= 0.21): cookieless visitor statistics, no
            // consent banner — no cookies, no IPs or user agents stored, a daily
            // salted hash tells visitors apart. Admin Tools → Traffic, a dashboard
            // widget, a "Traffic" panel on the page form. Data in
            // writable/analytics.sqlite. "collect" => "server" (default, no script)
            // | "beacon" (script only — pages served from a CDN / proxy cache)
            // | "both" (server count + script for time on page). Add the privacy
            // policy text from station0 docs/analytics.md. See /guide/analytics.
            "analytics" => [],
            // Feeds (station0 >= 0.58): RSS 2.0 / Atom for feed readers and RSS
            // newsletter campaigns (Ecomail, Mailchimp). Without "feeds" every
            // stream gets <stream>/feed.xml; here only the blog's articles
            // (/blog/feed.xml, /en/… per language) plus /feed.xml. Pages announce
            // them through head_tags(); Twig feeds(page) for a visible link.
            // Options: "format" => "atom", "limit" => 20, "fullContent" => true …
            // See /guide/streams and station0 docs/feed.md.
            "feed" => [
                "feeds" => [["source" => "/blog", "template" => "article"]],
            ],
            // \Acme\Station0Sitemap\Plugin::class => [],
        ],

        "paths" => [
            "content" => $siteRoot . "/content",
            "templates" => $siteRoot . "/templates",
            "adminTemplates" => $station0Root . "/admin/templates",
            "cache" => $projectRoot . "/writable/cache",
            "sessions" => $projectRoot . "/writable/sessions",
            "logs" => $projectRoot . "/writable/logs",
            "db" => $projectRoot . "/writable/db.sqlite",
            // Web root (station0 >= 0.31). Unset = env PUBLIC_DIR, else the first
            // of public/, www/ that holds index.php. Rename the folder to use www/.
            // "public" => $projectRoot . "/www",
            "projectRoot" => $projectRoot,
        ],
        "mail" => [
            "host" => $_ENV["MAIL_HOST"] ?? "localhost",
            "port" => (int) ($_ENV["MAIL_PORT"] ?? 587),
            "username" => $_ENV["MAIL_USERNAME"] ?? "",
            "password" => $_ENV["MAIL_PASSWORD"] ?? "",
            "from" => $_ENV["MAIL_FROM"] ?? "noreply@localhost",
            "fromName" => $_ENV["MAIL_FROM_NAME"] ?? "Station0",
            "encryption" => $_ENV["MAIL_ENCRYPTION"] ?? "tls",
            // "log" (development): mail goes to writable/logs/mail.log instead of SMTP.
            "transport" => $_ENV["MAIL_TRANSPORT"] ?? "smtp",
        ],
        "session" => [
            "name" => "station0",
            "cookieLifetime" => 0,
            "sameSite" => "Lax",
            "secure" => filter_var(
                $_ENV["HTTPS"] ?? false,
                FILTER_VALIDATE_BOOLEAN,
            ),
        ],
    ];
};
