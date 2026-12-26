<?php

/**
 * Fictional traffic and 404 data for the demo — used by the `demo-stats`
 * task (site/tasks/demo-stats.php) and, after `composer create-project`, by
 * the create-project hook. Not a public API; the wipe removes it.
 *
 * Analytics: every page view goes through the plugin's own
 * Station0\Plugin\Analytics\Store::record() with a simulated clock, so the
 * raw hits, visits, daily salts, rollups and pruning are exactly what real
 * visits leave behind (raw hits for the last `rawDays`, rollups before).
 * Hits carry only the classes the plugin keeps (channel, source, device,
 * browser, OS …); the "fingerprint" is a made-up token, never an IP or a
 * user agent.
 *
 * 404 log: the redirects plugin's Log sets up its own file
 * (writable/redirects.sqlite, station0 >= 0.60.19) and first moves in what an
 * older version left in db.sqlite; the rows follow what Log::record404() writes (path, hits, first / last seen,
 * daily counts, referrers without query, internal flag), backdated, and
 * Log::prune() trims them to `logLimit` / `logDays` at the end.
 */

use Station0\Bootstrap;
use Station0\Plugin\Analytics\Detect;
use Station0\Plugin\Analytics\Plugin as AnalyticsPlugin;
use Station0\Plugin\Analytics\Store;
use Station0\Plugin\Redirects\Log;
use Station0\Plugin\Redirects\Rules;
use Station0\Service\ContentRepository;
use Station0\Service\Page;
use Station0\Support\Sqlite;

if (!class_exists('Station0DemoStats', false)) {
    final class Station0DemoStats
    {
        /** Visitors per day at the start of the period (×0.42) and at its end (×1.0). */
        private const BASE_VISITORS = 85;

        /** Monday … Sunday. */
        private const WEEKDAY = [1 => 1.05, 2 => 1.10, 3 => 1.08, 4 => 1.02, 5 => 0.90, 6 => 0.55, 7 => 0.62];

        /** Share of the day's visits per hour (site timezone). */
        private const HOURS = [0.3, 0.2, 0.15, 0.1, 0.1, 0.2, 0.5, 1.0, 1.8, 2.4, 2.6, 2.4,
            2.0, 2.3, 2.5, 2.3, 2.0, 1.6, 1.3, 1.4, 1.6, 1.4, 0.9, 0.5];

        /** Referrer URLs as browsers send them, by channel (the plugin keeps the host only). */
        private const REFERRERS = [
            'search' => ['https://www.google.com/' => 62, 'https://www.google.cz/' => 10, 'https://search.seznam.cz/' => 9,
                'https://www.bing.com/' => 8, 'https://duckduckgo.com/' => 7, 'https://www.ecosia.org/' => 4],
            'social' => ['https://www.linkedin.com/feed/' => 30, 'https://www.reddit.com/r/PHP/' => 22, 'https://t.co/x1Yz' => 14,
                'https://bsky.app/' => 12, 'https://mastodon.social/' => 10, 'https://www.facebook.com/' => 8, 'https://www.youtube.com/' => 4],
            'referral' => ['https://github.com/' => 40, 'https://packagist.org/' => 22, 'https://news.ycombinator.com/' => 14,
                'https://dev.to/' => 12, 'https://stackoverflow.com/' => 12],
        ];

        /** @var \Closure(string, string): void */
        private \Closure $say;

        private string $host;

        private array $stats = [];

        public function __construct(
            private readonly array $config,
            private readonly ContentRepository $pages,
            callable $say,
            private readonly bool $dryRun = false,
            private readonly bool $replace = false,
            private readonly int $days = 730,
            private readonly ?int $seed = null,
        ) {
            $this->say  = \Closure::fromCallable($say);
            $this->host = strtolower((string) (parse_url((string) ($config['baseUrl'] ?? ''), PHP_URL_HOST) ?: 'localhost'));
        }

        /** @return int exit code */
        public function run(): int
        {
            mt_srand($this->seed ?? random_int(1, PHP_INT_MAX));
            $plugins = Bootstrap::plugins($this->config);
            $ok = true;

            $analytics = $plugins->get('analytics');
            if ($analytics === null) {
                ($this->say)('warn', 'The analytics plugin is not enabled in site/config.php — no traffic seeded.');
            } else {
                $ok = $this->seedAnalytics($analytics->config()) && $ok;
            }

            $redirects = $plugins->get('redirects');
            if ($redirects === null) {
                ($this->say)('warn', 'The redirects plugin is not enabled in site/config.php — no 404 log seeded.');
            } elseif (!$redirects->config('log404')) {
                ($this->say)('warn', 'The redirects plugin has log404 off — no 404 log seeded.');
            } else {
                $ok = $this->seed404($redirects->config()) && $ok;
            }
            return $ok ? 0 : 1;
        }

        // ── Analytics ────────────────────────────────────────────────────

        private function seedAnalytics(array $opt): bool
        {
            $file = $opt['db'] !== '' ? $opt['db'] : AnalyticsPlugin::defaultDb($this->config);
            $days = max(7, min($this->days, (int) $opt['retentionMonths'] * 30));

            if (is_file($file) && filesize($file) > 0) {
                $existing = $this->countRows($file, ['hits', 'daily']);
                if ($existing > 0 && !$this->replace) {
                    ($this->say)('warn', "Traffic statistics already hold data ({$existing} rows in " . $this->rel($file)
                        . ') — left alone. Run with replace to start over.');
                    return true;
                }
            }

            $pages = $this->trafficPages();
            if ($pages === []) {
                ($this->say)('warn', 'No live public pages — no traffic seeded.');
                return true;
            }
            $plan = $this->planVisits($days, $pages);
            $views = array_sum(array_map(fn (array $v) => count($v['views']), $plan));
            ($this->say)('info', sprintf('Traffic: %d visits, %d page views over %d days on %d pages → %s',
                count($plan), $views, $days, count($pages), $this->rel($file)));
            if ($this->dryRun) {
                return true;
            }

            $now   = time();
            $clock = $now;
            $store = new Store($file, (int) $opt['rawDays'], (int) $opt['retentionMonths'], function () use (&$clock): int {
                return $clock;
            });
            if ($this->replace) {
                $n = $store->purge();
                $n > 0 && ($this->say)('info', "Traffic: removed {$n} existing rows first (replace).");
            }
            // A seed run, not a live site: no fsync per page view.
            $store->pdo()->exec('PRAGMA synchronous = OFF');

            $hits = [];
            foreach ($plan as $visit) {
                foreach ($visit['views'] as $i => [$ts, $path]) {
                    if ($ts <= $now) {
                        $hits[] = [$ts, $visit, $i, $path];
                    }
                }
            }
            usort($hits, fn (array $a, array $b) => $a[0] <=> $b[0]);

            foreach ($hits as [$ts, $visit, $i, $path]) {
                $clock = $ts;
                $referrer = $i === 0 ? $visit['referrer'] : 'https://' . $this->host . $visit['views'][$i - 1][1];
                [$ref, $source, $channel] = Detect::referrer($referrer, $this->host);
                $store->record([
                    'path' => $path, 'lang' => $visit['lang'],
                    // Stands in for "truncated IP | user agent | host": a made-up token per visitor and day.
                    'fingerprint' => 'demo|' . $visit['visitor'],
                    'ref' => $ref, 'source' => $source, 'channel' => $channel,
                    'utm_source' => $i === 0 ? $visit['utm'][0] : '', 'utm_medium' => $i === 0 ? $visit['utm'][1] : '',
                    'utm_campaign' => $i === 0 ? $visit['utm'][2] : '',
                    'device' => $visit['device'], 'browser' => $visit['browser'], 'os' => $visit['os'],
                    'country' => $visit['country'], 'pv' => bin2hex(random_bytes(8)), 'via' => 's', 'human' => 0,
                ]);
            }
            $clock = $now;
            $store->maintain();
            $store->pdo()->exec('PRAGMA synchronous = NORMAL');
            ($this->say)('ok', 'Traffic: ' . count($hits) . ' page views recorded.');
            return true;
        }

        /**
         * Live pages a visitor can open, with a popularity weight.
         *
         * @return array<string, array{weight: float, since: int, section: string, kind: string}>
         */
        private function trafficPages(): array
        {
            $access = Bootstrap::accessPolicy($this->config, $this->pages);
            $out = [];
            foreach ($this->pages->all(false) as $page) {
                /** @var Page $page */
                if (!$page->isLive() || $access->pageRequiresMember($page->urlPath)) {
                    continue;
                }
                $path = $page->urlPath;
                $section = $path === '/' ? '/' : '/' . explode('/', trim($path, '/'))[0];
                $depth = $path === '/' ? 0 : substr_count($path, '/');
                [$weight, $kind] = match (true) {
                    $path === '/'                                => [22, 'home'],
                    $section === '/guide' && str_starts_with($path, '/guide/visibility/') => [0.4, 'demo'],
                    $section === '/guide' && $depth === 1        => [9, 'index'],
                    $section === '/guide'                        => [2.6, 'article'],
                    $section === '/blog' && $path === '/blog'    => [7, 'index'],
                    $section === '/blog' && $page->template === 'article' => [5, 'article'],
                    $section === '/catalog' && $depth === 1      => [6, 'index'],
                    $section === '/catalog'                      => [4, 'article'],
                    in_array($path, ['/work', '/studio'], true)  => [5, 'index'],
                    $path === '/contact'                         => [3.5, 'index'],
                    $path === '/search'                          => [1.2, 'index'],
                    default                                      => [1, 'index'],
                };
                // Pages get traffic from their publication date on.
                $since = $page->publishedAt !== null ? (int) strtotime($page->publishedAt) : 0;
                $out[$path] = ['weight' => (float) $weight, 'since' => $since ?: 0, 'section' => $section, 'kind' => $kind];
            }
            return $out;
        }

        /** @return list<array{visitor: string, referrer: string, utm: array, device: string, browser: string, os: string, lang: string, country: string, views: list<array{0: int, 1: string}>}> */
        private function planVisits(int $days, array $pages): array
        {
            $languages = array_keys((array) ($this->config['languages'] ?? []));
            $languages = count($languages) > 1 ? $languages : [];
            $countries = !empty($this->config['plugins']['analytics']['countryHeader'])
                || !empty($this->config['plugins']['analytics']['geoip']);

            $today = strtotime('today');
            $visits = [];
            for ($d = $days - 1; $d >= 0; $d--) {
                $day = strtotime("-{$d} days", $today);
                $t = 1 - $d / max(1, $days - 1);                          // 0 … 1 over the period
                $growth = 0.42 + 0.58 * $t + 0.05 * sin($t * 12.6);        // steady growth, a gentle wave
                $n = self::BASE_VISITORS * $growth * self::WEEKDAY[(int) date('N', $day)] * $this->noise(0.14);
                $campaign = $this->campaign($day);
                $spike = $this->spike($d);
                $n *= 1 + ($campaign !== null ? $campaign['lift'] : 0) + ($spike !== null ? $spike['lift'] : 0);
                $daily = [];
                for ($i = 0, $count = (int) round($n); $i < $count; $i++) {
                    $returning = $daily !== [] && mt_rand(1, 100) <= 12;
                    $who = $returning ? $daily[array_rand($daily)] : $this->visitorProfile($day . '-' . $i, $languages, $countries);
                    $daily[] = $who;
                    $visit = $this->visit($day, $pages, $who, $campaign, $spike);
                    if ($visit !== null) {
                        $visits[] = $visit;
                    }
                }
            }
            return $visits;
        }

        private function visitorProfile(string $id, array $languages, bool $countries): array
        {
            $device = $this->pick(['desktop' => 52, 'mobile' => 43, 'tablet' => 5]);
            $os = match ($device) {
                'desktop' => $this->pick(['Windows' => 55, 'macOS' => 34, 'Linux' => 8, 'ChromeOS' => 3]),
                'mobile'  => $this->pick(['Android' => 56, 'iOS' => 44]),
                default   => $this->pick(['iOS' => 68, 'Android' => 32]),
            };
            $browser = match ($os) {
                'Windows'  => $this->pick(['Chrome' => 63, 'Edge' => 22, 'Firefox' => 11, 'Opera' => 4]),
                'macOS'    => $this->pick(['Safari' => 46, 'Chrome' => 41, 'Firefox' => 9, 'Edge' => 4]),
                'Linux'    => $this->pick(['Firefox' => 55, 'Chrome' => 45]),
                'ChromeOS' => 'Chrome',
                'iOS'      => $this->pick(['Safari' => 84, 'Chrome' => 16]),
                default    => $this->pick(['Chrome' => 76, 'Samsung Internet' => 14, 'Firefox' => 6, 'Opera' => 4]),
            };
            return [
                'visitor' => $id, 'device' => $device, 'os' => $os, 'browser' => $browser,
                'lang'    => $languages === [] ? '' : ($this->chance(70) ? $languages[0] : $languages[array_rand($languages)]),
                'country' => $countries ? $this->pick(['CZ' => 46, 'SK' => 12, 'DE' => 10, 'US' => 9, 'PL' => 5, 'GB' => 5,
                    'AT' => 4, 'NL' => 3, 'FR' => 3, 'HU' => 3]) : '',
            ];
        }

        private function visit(int $day, array $pages, array $who, ?array $campaign, ?array $spike): ?array
        {
            $utm = ['', '', ''];
            if ($campaign !== null && $this->chance((int) round(100 * $campaign['lift'] / (1 + $campaign['lift'])))) {
                $channel  = $campaign['channel'];
                $referrer = $campaign['referrer'];
                $utm      = $campaign['utm'];
                $entry    = $campaign['entry'];
            } elseif ($spike !== null && $this->chance((int) round(100 * $spike['lift'] / (1 + $spike['lift'])))) {
                $channel  = 'social';
                $referrer = $spike['referrer'];
                $entry    = $spike['entry'];
            } else {
                $channel  = $this->pick(['search' => 44, 'direct' => 29, 'social' => 11, 'referral' => 12, 'internal' => 4]);
                $referrer = match ($channel) {
                    'direct'   => '',
                    // A tab left open: the next visit starts from a page of the site.
                    'internal' => 'https://' . $this->host . $this->pickPage($pages, $day, 'direct'),
                    default    => $this->pick(self::REFERRERS[$channel]),
                };
                $entry = null;
            }
            $entry ??= $this->pickPage($pages, $day, $channel);
            if ($entry === null || !isset($pages[$entry])) {
                return null;
            }

            $ts = $day + $this->hourOfDay() * 3600 + mt_rand(0, 3599);
            // About half the visits see one page; the rest stay in the section, mostly.
            $length = $this->chance(47) ? 1 : min(8, 2 + (int) floor(-log(max(1e-6, mt_rand() / mt_getrandmax())) * 1.6));
            $views = [[$ts, $entry]];
            for ($i = 1; $i < $length; $i++) {
                $ts += mt_rand(12, 240);
                $prev = $views[array_key_last($views)][1];
                $next = $this->chance(55)
                    ? $this->pickPage(array_filter($pages, fn ($p) => $p['section'] === $pages[$prev]['section']), $day, 'direct')
                    : $this->pickPage($pages, $day, 'direct');
                if ($next !== null && $next !== $prev) {
                    $views[] = [$ts, $next];
                }
            }
            return ['referrer' => $referrer, 'utm' => $utm, 'views' => $views] + $who;
        }

        /** A page weighted by popularity; search and social land deeper (articles), direct visits on the top. */
        private function pickPage(array $pages, int $day, string $channel): ?string
        {
            $weights = [];
            foreach ($pages as $path => $p) {
                if ($p['since'] > $day + 86399) {
                    continue;
                }
                $w = $p['weight'];
                if (in_array($channel, ['search', 'social'], true)) {
                    $w *= match ($p['kind']) { 'home' => 0.35, 'article' => 1.9, default => 1.0 };
                } elseif ($channel === 'referral') {
                    $w *= match ($p['kind']) { 'home' => 1.6, default => $p['section'] === '/guide' ? 1.5 : 0.6 };
                }
                // A new article is read most in its first weeks.
                if ($p['kind'] === 'article' && $p['since'] > 0) {
                    $age = ($day - $p['since']) / 86400;
                    $w *= $age < 21 ? 2.2 : 1.0;
                }
                $weights[$path] = $w;
            }
            return $weights === [] ? null : $this->pick($weights);
        }

        /** Monthly newsletter (first Tuesday, three days) and an autumn LinkedIn campaign for the catalog. */
        private function campaign(int $day): ?array
        {
            $month = date('Y-m', $day);
            $send  = strtotime('first tuesday of ' . $month);
            $since = (int) floor(($day - $send) / 86400);
            if ($since >= 0 && $since < 3) {
                return ['lift' => [0.35, 0.15, 0.06][$since], 'channel' => 'direct', 'referrer' => '',
                    'utm' => ['newsletter', 'email', strtolower(date('F', $day)) . '-digest'], 'entry' => null];
            }
            $md = (int) date('nd', $day);
            if ($md >= 1001 && $md <= 1130) {
                return ['lift' => 0.12, 'channel' => 'social', 'referrer' => 'https://www.linkedin.com/',
                    'utm' => ['linkedin', 'paid-social', 'autumn-catalog'], 'entry' => '/catalog'];
            }
            return null;
        }

        /** A blog post that did well on Reddit, some weeks ago (days ago ⇒ extra traffic share). */
        private function spike(int $daysAgo): ?array
        {
            $lift = match ($daysAgo) { 38 => 1.6, 37 => 0.7, 36 => 0.25, default => 0.0 };
            return $lift > 0 ? ['lift' => $lift, 'referrer' => 'https://www.reddit.com/r/PHP/', 'entry' => '/blog/how-this-blog-works'] : null;
        }

        private function hourOfDay(): int
        {
            return (int) $this->pick(array_combine(range(0, 23), self::HOURS));
        }

        // ── 404 log ──────────────────────────────────────────────────────

        private function seed404(array $opt): bool
        {
            // The same file and options as the plugin's own service.
            $dbFile = dirname((string) $this->config['paths']['cache']) . '/' . Log::FILE;
            $legacy = (string) ($this->config['paths']['db'] ?? '');
            $sqlite = Sqlite::options($this->config);
            $log = (new Log($dbFile, $opt['ignore404'], (int) $opt['logLimit'], (int) $opt['logDays'],
                $legacy !== '' ? $legacy : null, $sqlite))->patient();
            if (!$this->dryRun) {
                $log->entries(1);   // creates the file and moves the old rows in
            }
            // A dry run creates nothing: count in both places.
            $existing = $this->loggedPaths($dbFile) + ($this->dryRun ? $this->loggedPaths($legacy) : 0);
            if ($existing > 0 && !$this->replace) {
                ($this->say)('warn', "404 log already holds {$existing} paths — left alone. Run with replace to start over.");
                return true;
            }

            $site = 'https://' . $this->host;
            // path, misses a day, from / until days ago, referrers, flag, who asked in % (Log's kinds; the rest = people)
            $misses = [
                // An old shop the catalog replaced: a folder cluster, still in search results and on Pinterest.
                ['/shop/oak-chair', 2.0, 400, 0, ['https://www.google.com/' => 5, 'https://www.pinterest.com/pin/' => 2, '' => 3], '', ['engines' => 25]],
                ['/shop/desk-lamp', 1.4, 400, 0, ['https://www.google.com/' => 5, 'https://www.bing.com/' => 1, '' => 3], '', ['engines' => 25]],
                ['/shop/wool-throw', 1.0, 400, 0, ['https://www.pinterest.com/pin/' => 3, '' => 2]],
                ['/shop/gift-cards', 0.5, 400, 0, ['https://www.google.com/' => 2, '' => 3]],
                // News posts of the previous site.
                ['/news/2021/new-studio', 0.4, 400, 0, ['https://www.facebook.com/' => 2, '' => 3], '', ['engines' => 40]],
                ['/news/2022/summer-break', 0.3, 400, 0, ['' => 1], '', ['engines' => 60]],
                ['/news/2023/hello-again', 0.35, 400, 0, ['https://partner-directory.example/studios' => 2, '' => 3]],
                // An old blog slug shared on Hacker News; a typo in a link on this very site (recent).
                ['/blog/hello-world', 0.9, 300, 0, ['https://news.ycombinator.com/item?id=1' => 3, '' => 2]],
                ['/blog/editing-basic', 0.9, 18, 0, [$site . '/guide/pages' => 4, $site . '/blog' => 2, '' => 1]],
                // Typos and guesses.
                ['/contcat', 0.25, 200, 0, ['' => 1]],
                ['/catalog/oak-chiar', 0.2, 120, 0, ['https://www.instagram.com/' => 1, '' => 1]],
                ['/guide/getting-started', 1.1, 250, 0, ['https://github.com/' => 3, 'https://stackoverflow.com/questions/1' => 2, '' => 2]],
                // Feed readers and leftovers from the old WordPress site.
                ['/feed', 1.3, 400, 0, ['' => 1], '', ['bots' => 100]],
                ['/rss.xml', 0.6, 400, 0, ['' => 1], '', ['bots' => 100]],
                ['/sitemap_index.xml', 0.7, 400, 0, ['' => 1], '', ['engines' => 80, 'bots' => 20]],
                ['/backup.zip', 0.25, 150, 0, ['' => 1], '', ['bots' => 100]],
                // Hidden by an editor (Ignore): asked for by phones, nothing to fix.
                ['/apple-app-site-association', 0.8, 300, 0, ['' => 1], 'ignored'],
                // Fixed six weeks ago (a redirect rule): history only, counted as "closed" in the trend.
                ['/team', 1.2, 85, 40, ['https://www.google.com/' => 1, '' => 1], 'closed'],
                // Scanner probes: the default ignore404 globs keep them out of the log.
                ['/wp-login.php', 3.0, 400, 0, ['' => 1]],
                ['/wp-admin/setup-config.php', 1.0, 400, 0, ['' => 1]],
                ['/.env', 1.5, 400, 0, ['' => 1]],
                ['/xmlrpc.php', 1.0, 400, 0, ['' => 1]],
            ];

            $now = time();
            $today = strtotime('today');
            $rows = [];
            $skipped = [];
            foreach ($misses as $m) {
                [$path, $rate, $from, $until, $refs] = $m;
                $flag = $m[5] ?? '';
                $kinds = ($m[6] ?? []) + ['engines' => 0, 'bots' => 0];
                $kinds['people'] = 100 - array_sum($kinds);
                $by = ['people' => 0, 'engines' => 0, 'bots' => 0];
                $path = mb_strcut(Rules::normalizePath($path), 0, Log::MAX_PATH);
                if ($log->ignores($path)) {
                    $skipped[] = $path;
                    continue;
                }
                $daily = [];
                $times = [];
                for ($d = min($from, $this->days); $d >= $until; $d--) {
                    $day = strtotime("-{$d} days", $today);
                    $n = $this->poisson($rate * (date('N', $day) >= 6 ? 0.7 : 1.0));
                    for ($i = 0; $i < $n; $i++) {
                        $ts = $day + mt_rand(0, 86399);
                        if ($ts <= $now) {
                            $times[] = $ts;
                        }
                    }
                }
                if ($times === []) {
                    continue;
                }
                sort($times);
                $hits = [];
                foreach ($times as $ts) {
                    $kind = (string) $this->pick(array_filter($kinds));
                    $by[$kind]++;
                    $ref = $kind === 'people' ? (string) $this->pick($refs) : '';
                    $ref = $ref === '' ? null : mb_strcut((string) preg_replace('/[?#].*$/s', '', $ref), 0, Log::MAX_PATH);
                    $hits[] = [$ts, $ref];
                    $day = date('Y-m-d', $ts);
                    $daily[$day] ??= ['people' => 0, 'engines' => 0, 'bots' => 0];
                    $daily[$day][$kind]++;
                }
                $rows[] = ['path' => $path, 'hits' => $hits, 'daily' => $daily, 'by' => $by, 'flag' => $flag];
            }

            ($this->say)('info', sprintf('404 log: %d paths, %d misses → %s', count($rows),
                array_sum(array_map(fn ($r) => count($r['hits']), $rows)), $this->rel($dbFile)));
            if ($skipped !== []) {
                ($this->say)('info', '404 log: not logged (ignore404): ' . implode(', ', $skipped));
            }
            if ($this->dryRun) {
                return true;
            }

            $pdo = Sqlite::open($dbFile, ['busyMs' => Log::PATIENT_MS] + $sqlite);
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                if ($this->replace) {
                    foreach (['station0_404', 'station0_404_daily', 'station0_404_refs', 'station0_redirect_hits'] as $table) {
                        $pdo->exec('DELETE FROM ' . $table);
                    }
                }
                $insLog = $pdo->prepare('INSERT INTO station0_404 (path, hits, first_seen, last_seen, referrer, ignored, bots, engines)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $insDay = $pdo->prepare('INSERT INTO station0_404_daily (day, path, hits, bots, engines) VALUES (?, ?, ?, ?, ?)');
                $insRef = $pdo->prepare('INSERT INTO station0_404_refs (path, referrer, internal, hits, last_seen) VALUES (?, ?, ?, ?, ?)');
                foreach ($rows as $r) {
                    foreach ($r['daily'] as $day => $n) {
                        $insDay->execute([$day, $r['path'], array_sum($n), $n['bots'], $n['engines']]);
                    }
                    if ($r['flag'] === 'closed') {
                        continue;   // answered since: only its history stays
                    }
                    $refs = [];
                    $last = null;
                    foreach ($r['hits'] as [$ts, $ref]) {
                        if ($ref === null) {
                            continue;
                        }
                        $last = $ref;
                        // The first REFS_PER_PATH referrers win, as in Log::record404().
                        if (isset($refs[$ref]) || count($refs) < Log::REFS_PER_PATH) {
                            $refs[$ref] = ['hits' => ($refs[$ref]['hits'] ?? 0) + 1, 'last' => $ts];
                        }
                    }
                    $insLog->execute([$r['path'], count($r['hits']), date('c', $r['hits'][0][0]),
                        date('c', end($r['hits'])[0]), $last, $r['flag'] === 'ignored' ? 1 : 0, $r['by']['bots'], $r['by']['engines']]);
                    foreach ($refs as $ref => $s) {
                        $insRef->execute([$r['path'], $ref, Log::isInternal($ref, $this->host) ? 1 : 0, $s['hits'], date('c', $s['last'])]);
                    }
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) {
                $pdo->exec('ROLLBACK');
                throw $e;
            }
            $log->prune();
            ($this->say)('ok', '404 log: ' . count($rows) . ' paths recorded.');
            return true;
        }

        /** Paths in the 404 log of a database file (0 = no file or no table). */
        private function loggedPaths(string $file): int
        {
            if ($file === '' || !is_file($file) || filesize($file) === 0) {
                return 0;
            }
            $pdo = new \PDO('sqlite:' . $file, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA busy_timeout = ' . Log::PATIENT_MS);
            return $this->tableExists($pdo, 'station0_404')
                ? (int) $pdo->query('SELECT COUNT(*) FROM station0_404')->fetchColumn() : 0;
        }

        // ── Helpers ──────────────────────────────────────────────────────

        /** @param array<string|int, float|int> $weights */
        private function pick(array $weights): string|int
        {
            $total = array_sum($weights);
            $r = mt_rand() / mt_getrandmax() * $total;
            foreach ($weights as $key => $w) {
                $r -= $w;
                if ($r <= 0) {
                    return $key;
                }
            }
            return array_key_last($weights);
        }

        private function chance(int $percent): bool
        {
            return mt_rand(1, 100) <= $percent;
        }

        /** 1 ± spread, roughly normal. */
        private function noise(float $spread): float
        {
            $sum = 0.0;
            for ($i = 0; $i < 4; $i++) {
                $sum += mt_rand() / mt_getrandmax();
            }
            return max(0.3, 1 + ($sum - 2) * $spread * 1.7);
        }

        private function poisson(float $lambda): int
        {
            $l = exp(-$lambda);
            $k = 0;
            $p = 1.0;
            do {
                $k++;
                $p *= mt_rand() / mt_getrandmax();
            } while ($p > $l);
            return $k - 1;
        }

        private function countRows(string $file, array $tables): int
        {
            $pdo = new \PDO('sqlite:' . $file);
            $n = 0;
            foreach ($tables as $t) {
                if ($this->tableExists($pdo, $t)) {
                    $n += (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
                }
            }
            return $n;
        }

        private function tableExists(\PDO $pdo, string $table): bool
        {
            $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
            $st->execute([$table]);
            return $st->fetchColumn() !== false;
        }

        private function rel(string $file): string
        {
            $root = rtrim((string) ($this->config['paths']['projectRoot'] ?? ''), '/') . '/';
            return str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;
        }
    }
}
