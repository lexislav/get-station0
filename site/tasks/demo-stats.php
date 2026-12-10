<?php

/**
 * Demo statistics — fills the analytics plugin (Tools → Traffic, the
 * dashboard widget, the Traffic panel of a page) and the redirects plugin's
 * 404 log with fictional but believable data, so a new site shows what they
 * do before it has real visitors. Runs once after `composer create-project`
 * (not for a blank site); run it again any time:
 *
 *   php vendor/bin/console task:run demo-stats --dry_run
 *   php vendor/bin/console task:run demo-stats --replace
 *
 * Existing data is left alone unless `replace` (which deletes all traffic
 * statistics and the whole 404 log first). The wipe-demo task removes the
 * data and this task. Code: site/tasks/_demo-stats/seed.php.
 */

use Station0\Service\TaskContext;

return [
    'label'       => 'Demo statistics',
    'description' => 'Fills Traffic (analytics) and the 404 log with fictional demo data.',
    'params'      => [
        'dry_run' => [
            'type'  => 'boolean',
            'label' => 'Dry run — only say what would be written',
        ],
        'replace' => [
            'type'  => 'boolean',
            'label' => 'Replace existing data',
            'help'  => 'Deletes ALL traffic statistics and the whole 404 log first — real ones too.',
        ],
        'days' => [
            'type'    => 'number',
            'label'   => 'Days of history',
            'help'    => 'Two years by default, so every period has one to compare with. Capped at the analytics retentionMonths.',
            'default' => 730,
            'min'     => 7,
            'max'     => 760,
        ],
    ],
    'background'  => false,
    'flush_cache' => false,
    'run'         => function (TaskContext $task): int {
        require_once __DIR__ . '/_demo-stats/seed.php';
        $dry = (bool) $task->param('dry_run');
        $seeder = new Station0DemoStats(
            $task->config(),
            $task->pages(),
            function (string $level, string $text) use ($task): void {
                match ($level) {
                    'warn'  => $task->warn($text),
                    'ok'    => $task->success($text),
                    default => $task->info($text),
                };
            },
            $dry,
            (bool) $task->param('replace'),
            (int) ($task->param('days') ?: 730),
        );
        $code = $seeder->run();
        if ($dry) {
            $task->success('Dry run: nothing was written.');
        }
        return $code;
    },
];
