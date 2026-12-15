<?php

/**
 * Wipe the demo — turn the get-station0 demo into a blank site once you know
 * the system: the demo pages, collections, block types (except `text`), page
 * templates, the contact form, the redirect rules and menu groups go; the
 * layout, error pages and CSS are reset to plain versions; a one-line
 * homepage is created. The traffic statistics and the 404 log are emptied
 * (the demo-stats seed and any visits to the demo pages). User accounts,
 * .env and vendor/ stay.
 *
 *   php vendor/bin/console task:run wipe-demo --dry_run
 *   php vendor/bin/console task:run wipe-demo --confirm=WIPE --remove_tool
 *
 * Demo files you changed are kept (unless --force); files you added are never
 * touched. The list lives in site/tasks/_wipe-demo/manifest.php.
 */

use Station0\Service\TaskContext;

return [
    'label'       => 'Wipe the demo',
    'description' => 'Removes the demo content and leaves a blank site. Try a dry run first.',
    'confirm'     => 'Remove the demo content? This cannot be undone.',
    'params'      => [
        'dry_run' => [
            'type'  => 'boolean',
            'label' => 'Dry run — only list what would change',
        ],
        'confirm' => [
            'type'  => 'text',
            'label' => 'Type WIPE to confirm',
            'help'  => 'Not needed for a dry run.',
        ],
        'force' => [
            'type'  => 'boolean',
            'label' => 'Also remove demo files I have changed',
        ],
        'remove_tool' => [
            'type'  => 'boolean',
            'label' => 'Then delete this task too',
            'help'  => 'Best from the console: in the admin this run page is gone afterwards.',
        ],
    ],
    'background'  => false,
    'run'         => function (TaskContext $task): int {
        $dry = (bool) $task->param('dry_run');
        if (!$dry && trim((string) $task->param('confirm')) !== 'WIPE') {
            $task->error('Type WIPE into "confirm" (--confirm=WIPE), or run with --dry_run first.');
            return 1;
        }

        require_once __DIR__ . '/_wipe-demo/wipe.php';
        $stats = station0_wipe_demo([
            'projectRoot' => $task->path('projectRoot'),
            'siteRoot'    => dirname($task->path('content')),
            'publicDir'   => $task->path('public'),   // set by station0 >= 0.31
            'cacheDir'    => $task->path('cache'),
            'dbFile'      => $task->path('db'),
            'analyticsDb' => (string) ($task->config()['plugins']['analytics']['db'] ?? '')
                ?: dirname($task->path('cache')) . '/analytics.sqlite',
            'dryRun'      => $dry,
            'force'       => (bool) $task->param('force'),
            'removeTool'  => (bool) $task->param('remove_tool'),
        ], function (string $level, string $text) use ($task): void {
            $level === 'warn' ? $task->warn($text) : $task->info($text);
        });

        $sum = "{$stats['removed']} removed, {$stats['reset']} reset, {$stats['kept']} kept.";
        $task->success($dry ? "Dry run: {$sum} Nothing was changed." : "Done: {$sum}");
        return 0;
    },
];
