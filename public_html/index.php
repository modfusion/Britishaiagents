<?php
declare(strict_types=1);

// Works in both layouts:
//  - everything inside public_html, private code in public_html/system (20i default)
//  - private code next to public_html in the home folder
define('PUBLIC_PATH', __DIR__);
define('BASE_PATH', is_dir(__DIR__ . '/system/src') ? __DIR__ . '/system' : dirname(__DIR__));

require BASE_PATH . '/src/bootstrap.php';

app_boot()->run();
