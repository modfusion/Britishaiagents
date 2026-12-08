<?php
declare(strict_types=1);

/*
 * Runs the agents' scheduled work (publishing due posts, autopilot, inboxes, Lead Scout)
 * from the command line. deploy/pull.sh calls it every 5 minutes, so no separate
 * scheduled task or secret web address is needed:
 *   php /home/sites/<site>/Britishaiagents/public_html/system/cron.php
 * The web address /cron/<key> still works too; a lock stops two runs overlapping.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('PUBLIC_PATH', dirname(__DIR__));
define('BASE_PATH', __DIR__);
require BASE_PATH . '/src/bootstrap.php';

app_boot();
if (!\App\Controllers\InstallController::isInstalled()) {
    echo "Not installed yet. Skipped.\n";
    exit(0);
}
\App\Core\Migrator::upgradeIfNeeded();

$log = \App\Services\Autopilot::run();
\App\Core\Settings::set('cron_last_run', now());
echo 'OK ' . now() . "\n" . implode("\n", $log) . "\n";
