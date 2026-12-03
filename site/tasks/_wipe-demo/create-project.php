<?php

/**
 * Run by Composer after `composer create-project lexislav/get-station0`
 * (post-create-project-cmd in composer.json). Asks whether to keep the demo
 * site; without a terminal (--no-interaction, CI) the demo stays.
 *
 *   STATION0_BLANK=1 composer create-project lexislav/get-station0 mysite   # blank, no question
 *   STATION0_BLANK=0 composer create-project lexislav/get-station0 mysite   # demo, no question
 *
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
