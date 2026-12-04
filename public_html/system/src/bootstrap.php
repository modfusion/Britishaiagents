<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\Config;
use App\Core\App;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// Simple PSR-4 autoloader for the App\ namespace.
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require BASE_PATH . '/src/helpers.php';

function app_boot(): App
{
    \App\Core\Keep::env(BASE_PATH . '/.env'); // brings .env back if public_html was replaced
    Env::load(BASE_PATH . '/.env');
    Config::load(require BASE_PATH . '/src/config.php');

    date_default_timezone_set(Config::get('app.timezone', 'Europe/London'));

    $debug = Config::get('app.debug', false);
    error_reporting(E_ALL);
    ini_set('display_errors', $debug ? '1' : '0');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');

    return new App();
}
