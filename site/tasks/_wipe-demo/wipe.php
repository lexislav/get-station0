<?php

/**
 * The demo wipe, shared by the `wipe-demo` task and the create-project hook.
 * Plain PHP: it needs no Station0 boot, so Composer can run it right after
 * `composer create-project`.
 *
 * What goes is listed in manifest.php — every demo file with the hash it
 * shipped with (rebuild it with build-manifest.php whenever the demo changes).
 * A demo file you changed is kept unless `force`; files you added are never
 * touched, and a folder that still holds them stays. Files in blank/ replace
 * their demo originals (layout, error pages, CSS) or fill a gap (homepage).
 * The traffic statistics and the 404 log (demo-stats seed) are emptied, and
 * the previous versions (content history) of the removed demo texts go too.
 */

if (!function_exists('station0_wipe_demo')) {
    /**
     * @param array{projectRoot: string, siteRoot?: string, publicDir?: string, cacheDir?: string,
     *              dbFile?: string, analyticsDb?: string, redirectsDb?: string,
     *              dryRun?: bool, force?: bool, removeTool?: bool} $opt
     * @param callable(string $level, string $text): void $say  level: info|ok|warn
     * @return array{removed: int, reset: int, kept: int}
     */
    function station0_wipe_demo(array $opt, callable $say): array
    {
        $root   = rtrim($opt['projectRoot'], '/');
        $site   = rtrim($opt['siteRoot'] ?? $root . '/site', '/');
        // Web root: public/ or another one (www/, station0 >= 0.31). Without
        // the option: env PUBLIC_DIR, else the first of public/, www/ with
        // an index.php — the rule of Station0\Bootstrap::publicDir().
        $web    = (string) ($opt['publicDir'] ?? '');
        if ($web === '') {
            $env = trim((string) ($_ENV['PUBLIC_DIR'] ?? getenv('PUBLIC_DIR') ?: ''));
            if ($env !== '') {
                $web = str_starts_with($env, '/') ? $env : $root . '/' . $env;
            } else {
                $web = is_file($root . '/public/index.php') || !is_file($root . '/www/index.php')
                    ? $root . '/public' : $root . '/www';
            }
        }
        $web    = rtrim($web, '/');
        $cache  = rtrim($opt['cacheDir'] ?? $root . '/writable/cache', '/');
        $dry    = (bool) ($opt['dryRun'] ?? false);
        $force  = (bool) ($opt['force'] ?? false);
        $tool   = __DIR__;
        $blank  = $tool . '/blank';
        $would  = $dry ? 'would ' : '';
        $stats  = ['removed' => 0, 'reset' => 0, 'kept' => 0];

        // Manifest paths are relative to the skeleton: site/… and public/…
        // (public/ = the web root, whatever its folder is called).
        $abs = static fn (string $rel): string => match (true) {
            $rel === 'site' || str_starts_with($rel, 'site/')     => $site . substr($rel, 4),
            $rel === 'public' || str_starts_with($rel, 'public/') => $web . substr($rel, 6),
            default                                               => $root . '/' . $rel,
        };
        $hash = static fn (string $file): string
            => sha1(str_replace("\r\n", "\n", (string) file_get_contents($file)));

        $manifest = require $tool . '/manifest.php';
        $blanks   = [];
        if (is_dir($blank)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($blank, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $blanks[substr($f->getPathname(), strlen($blank) + 1)] = $f->getPathname();
            }
            ksort($blanks);
        }

        $gone    = [];   // abs paths removed (or that would be)
        $touched = [];   // dirs that lost a file
        $keptFiles = [];   // changed demo files, reported one by one

        // 1. Demo files: remove, or reset to the blank version.
        foreach ($manifest as $rel => $sha) {
            $file = $abs($rel);
            if (!is_file($file)) {
                continue;
            }
            if (!$force && $hash($file) !== $sha) {
                $say('warn', "kept     {$rel} (changed since the demo — use force to remove it)");
                $stats['kept']++;
                $keptFiles[$file] = true;
                continue;
            }
            if (isset($blanks[$rel])) {
                $say('info', "{$would}reset    {$rel}");
                $dry || copy($blanks[$rel], $file);
                $stats['reset']++;
                continue;
            }
            $say('info', "{$would}remove   {$rel}");
            $dry || unlink($file);
            $gone[$file] = true;
            $touched[dirname($file)] = true;
            $stats['removed']++;
        }

        // 2. Blank files that are not demo originals (the new homepage):
        //    written only where nothing is in the way.
        foreach ($blanks as $rel => $src) {
            if (isset($manifest[$rel])) {
                continue;
            }
            $file = $abs($rel);
            $dir  = dirname($file);
            $busy = is_file($file);
            if (!$busy && str_ends_with($rel, '.txt')) {
                // A content folder holds one content file: the homepage stays
                // whatever it is if a *.txt is left at the root of pages/.
                foreach (glob($dir . '/*.txt') ?: [] as $other) {
                    if (!isset($gone[$other])) {
                        $busy = true;
                        break;
                    }
                }
            }
            if ($busy) {
                $say('warn', "skipped  {$rel} (a file of yours is already there)");
                continue;
            }
            $say('info', "{$would}create   {$rel}");
            if (!$dry) {
                is_dir($dir) || mkdir($dir, 0775, true);
                copy($src, $file);
            }
        }

        // 3. Folders the demo leaves empty. Never the top folders themselves.
        $stops = array_map($abs, [
            'site', 'site/content', 'site/content/pages', 'site/content/collections',
            'site/templates', 'site/templates/blocks', 'site/actions', 'site/tasks',
            'public', 'public/assets',
        ]);
        $cands = [];
        foreach (array_keys($touched) as $d) {
            for (; !in_array($d, $stops, true) && str_starts_with($d, $root . '/'); $d = dirname($d)) {
                $cands[$d] = true;
            }
        }
        $dirs = array_keys($cands);
        usort($dirs, static fn ($a, $b) => substr_count($b, '/') <=> substr_count($a, '/'));   // deepest first
        foreach ($dirs as $d) {
            $rest = [];
            foreach (is_dir($d) ? scandir($d) ?: [] : [] as $name) {
                if ($name !== '.' && $name !== '..' && $name !== '.DS_Store' && !isset($gone[$d . '/' . $name])) {
                    $rest[] = $name;
                }
            }
            if ($rest === []) {
                $gone[$d] = true;
                if (!$dry && is_dir($d)) {
                    @unlink($d . '/.DS_Store');
                    rmdir($d);
                }
                continue;
            }
            // Report the folder that holds the user's own files, not its parents.
            if (array_filter($rest, static fn ($n) => !isset($cands[$d . "/" . $n]) && !isset($keptFiles[$d . "/" . $n])) !== []) {
                $say('warn', 'kept     ' . ltrim(substr($d, strlen($root)), '/') . '/ (holds files that are not from the demo)');
            }
        }

        // 4. site/config.php: the demo's members setup (a /login page for the
        //    /members demo). Only the exact demo text is replaced.
        $config = $site . '/config.php';
        $from   = <<<'PHP'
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
PHP;
        $to = <<<'PHP'
        // Members-only access (station0 >= 0.9). 'public' = pages are public
        // unless their front matter says `Access: members`; 'members' gates the
        // whole site. loginPath turns on the member sign-in page (a site
        // template login.twig, else Station0's own). See the station0 README.
        "access" => [
            "mode" => "public",              // 'public' (default) | 'members'
            // "redirect" => "/login",       // anonymous visitors of gated pages go here
            // "loginPath" => "/login",      // member sign-in
            // "rememberDays" => 365,
        ],
PHP;
        $php = is_file($config) ? (string) file_get_contents($config) : '';
        $php = str_replace("\r\n", "\n", $php);
        if (str_contains($php, $from)) {
            $say('info', "{$would}edit     site/config.php (access: member sign-in at /login off)");
            $dry || file_put_contents($config, str_replace($from, $to, $php));
        } elseif ($php !== '' && !str_contains($php, $to)) {
            $say('warn', 'kept     site/config.php (changed — check `access` → loginPath yourself)');
        }

        // 5. Caches: rendered pages and the compiled redirect rules.
        if (is_dir($cache)) {
            $files = array_merge(glob($cache . '/*.cache') ?: [], glob($cache . '/redirects*.php') ?: []);
            if ($files !== []) {
                $say('info', "{$would}clear    the cache (" . count($files) . ' files)');
                if (!$dry) {
                    array_map('unlink', $files);
                    @touch($cache . '/.flushed');
                }
            }
        }

        // 6. Statistics about the demo pages: the traffic statistics
        //    (analytics plugin, its own database) and the 404 log
        //    (redirects plugin, also its own database; before station0
        //    0.60.19 tables in writable/db.sqlite) — the demo-stats seed
        //    and any visits counted since. User accounts and the rest of
        //    db.sqlite stay.
        $log404  = ['station0_404', 'station0_404_daily', 'station0_404_refs', 'station0_redirect_hits'];
        $runtime = [
            $opt['analyticsDb'] ?? dirname($cache) . '/analytics.sqlite'
                => ['hits', 'visits', 'daily', 'daily_dim', 'salt'],
            $opt['redirectsDb'] ?? dirname($cache) . '/redirects.sqlite' => $log404,
            $opt['dbFile'] ?? $root . '/writable/db.sqlite'              => $log404,
        ];
        foreach ($runtime as $file => $tables) {
            if (!is_file($file) || filesize($file) === 0 || !class_exists(PDO::class)) {
                continue;
            }
            try {
                $pdo = new PDO('sqlite:' . $file);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec('PRAGMA busy_timeout = 5000');
                $have = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
                $tables = array_values(array_intersect($tables, $have));
                $rows = 0;
                foreach ($tables as $t) {
                    $rows += (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
                }
                if ($rows === 0) {
                    continue;
                }
                $rel = ltrim(substr($file, strlen($root)), '/');
                $say('info', "{$would}clear    {$rel} (" . implode(', ', $tables) . ": {$rows} rows)");
                if (!$dry) {
                    $pdo->exec('BEGIN IMMEDIATE');
                    foreach ($tables as $t) {
                        $pdo->exec('DELETE FROM ' . $t);
                    }
                    $pdo->exec('COMMIT');
                }
            } catch (Throwable $e) {
                $say('warn', 'kept     ' . basename($file) . ' data (' . $e->getMessage() . ')');
            }
        }

        // 7. Content history (station0 >= 0.61): the previous versions of the
        //    removed demo texts, or a new page at the same address would
        //    start with them. The history of everything that stays is kept.
        $history  = dirname($cache) . '/history';
        $versions = 0;
        foreach (array_keys($gone) as $file) {
            if (!str_starts_with($file, $site . '/content/') || !str_ends_with($file, '.txt')) {
                continue;
            }
            // topic.txt => "_" (default language), topic.en.txt => "en"
            $key = explode('.', basename($file, '.txt'))[1] ?? '_';
            $dir = $history . substr(dirname($file), strlen($site . '/content')) . '/.v';
            foreach (glob($dir . '/' . $key . '.*') ?: [] as $version) {
                $versions += str_ends_with($version, '.txt') ? 1 : 0;
                $dry || unlink($version);
            }
            // The folders this leaves empty (rmdir refuses the others).
            for ($d = $dir; !$dry && $d !== $history && is_dir($d) && @rmdir($d); $d = dirname($d));
        }
        if ($versions > 0) {
            $say('info', "{$would}clear    the history of the removed pages and items ({$versions} versions)");
        }

        // 8. This tool itself.
        if (!empty($opt['removeTool'])) {
            $rel = ltrim(substr($tool, strlen($root)), '/');
            $say('info', "{$would}remove   " . dirname($rel) . '/wipe-demo.php and ' . $rel . '/');
            if (!$dry) {
                @unlink(dirname($tool) . '/wipe-demo.php');
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($tool, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST,
                );
                foreach ($it as $f) {
                    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
                }
                rmdir($tool);
            }
        }

        return $stats;
    }
}
