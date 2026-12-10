<?php

/**
 * Run by Composer after `composer create-project lexislav/get-station0`
 * (post-create-project-cmd in composer.json). Asks whether to keep the demo
 * site; without a terminal (--no-interaction, CI) the demo stays.
 *
 *   STATION0_BLANK=1 composer create-project lexislav/get-station0 mysite   # blank, no question
 *   STATION0_BLANK=0 composer create-project lexislav/get-station0 mysite   # demo, no question
 *
 * A demo site also gets fictional traffic statistics and a 404 log (the
 * demo-stats task) unless STATION0_DEMO_STATS=0. A blank site gets none.
 * A blank site can also be made later: task:run wipe-demo (see the README).
 */

$env = getenv('STATION0_BLANK');
if ($env !== false && $env !== '') {
    $blank = filter_var($env, FILTER_VALIDATE_BOOLEAN);
} elseif (function_exists('stream_isatty') && stream_isatty(STDIN)) {
    echo "\nStation0 comes with a demo site that explains every feature (recommended\n"
       . "for a first look). You can remove it later with the wipe-demo task.\n";
    echo 'Start with a blank site instead? [y/N] ';
    $answer = strtolower(trim((string) fgets(STDIN)));
    $blank  = in_array($answer, ['y', 'yes', 'a', 'ano'], true);
} else {
    $blank = false;
}

if (!$blank) {
    echo "Keeping the demo site. Remove it later with: php vendor/bin/console task:run wipe-demo --dry_run\n";
    $stats = getenv('STATION0_DEMO_STATS');
    $root  = dirname(__DIR__, 3);
    if (($stats === false || $stats === '' || filter_var($stats, FILTER_VALIDATE_BOOLEAN))
        && function_exists('passthru')
        && is_file($root . '/site/tasks/demo-stats.php') && is_file($root . '/vendor/bin/console')) {
        echo "Adding demo statistics (Traffic, 404 log) …\n";
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/vendor/bin/console') . ' task:run demo-stats';
        $cwd = getcwd();
        chdir($root);
        passthru($cmd, $code);
        $cwd !== false && chdir($cwd);
        if ($code !== 0) {
            echo "Demo statistics skipped. Add them later with: php vendor/bin/console task:run demo-stats\n";
        }
    }
    exit(0);
}

require __DIR__ . '/wipe.php';
$stats = station0_wipe_demo(
    ['projectRoot' => dirname(__DIR__, 3), 'removeTool' => true],
    static function (string $level, string $text): void {
        if ($level === 'warn') {
            echo "  ! {$text}\n";
        }
    },
);
echo "Blank site ready ({$stats['removed']} demo files removed, {$stats['reset']} reset).\n";
