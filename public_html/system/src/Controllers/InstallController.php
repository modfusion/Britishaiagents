<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\DB;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;

/**
 * One-time web installer: checks the server, saves database details,
 * creates the tables and the first admin account. Locks itself afterwards.
 */
final class InstallController
{
    private const LOCK = BASE_PATH . '/storage/installed.lock';

    public static function isInstalled(): bool
    {
        static $installed = null;
        if ($installed !== null) {
            return $installed;
        }
        if (is_file(self::LOCK)) {
            return $installed = true;
        }
        // The lock file can disappear when folders are replaced during an upload.
        // If the database already has an admin account, the site is installed: restore the lock.
        try {
            if ((string) Config::get('db.database') !== '' && (int) DB::value('SELECT COUNT(*) FROM users') > 0) {
                @file_put_contents(self::LOCK, 'Installed (restored ' . now() . ")\n");
                return $installed = true;
            }
        } catch (\Throwable) {
        }
        return $installed = false;
    }

    private function checks(): array
    {
        return [
            ['PHP 8.1 or newer', version_compare(PHP_VERSION, '8.1.0', '>='), 'This server runs PHP ' . PHP_VERSION . '. Choose PHP 8.2 or newer in My20i, under PHP Version Manager.'],
            ['PDO MySQL extension', extension_loaded('pdo_mysql'), 'Enable pdo_mysql in your hosting PHP settings.'],
            ['mbstring extension', extension_loaded('mbstring'), 'Enable mbstring in your hosting PHP settings.'],
            ['.env file can be written', is_writable(BASE_PATH . '/.env') || (!file_exists(BASE_PATH . '/.env') && is_writable(BASE_PATH)), 'Set permissions on the .env file to 644 or 664 in File Manager.'],
            ['storage folder can be written', is_writable(BASE_PATH . '/storage'), 'Set permissions on the storage folder to 755 or 775 in File Manager.'],
        ];
    }

    public function form(): void
    {
        if (self::isInstalled()) {
            throw new HttpException(404);
        }
        echo View::render('install/form', [
            'title' => 'Set up your site',
            'checks' => $this->checks(),
            'db' => Config::get('db'),
            'appUrl' => Config::get('app.url'),
        ], 'layouts/auth');
    }

    public function run(): void
    {
        if (self::isInstalled()) {
            throw new HttpException(404);
        }
        Session::verifyCsrf();

        $in = fn(string $k) => trim((string) ($_POST[$k] ?? ''));
        $db = [
            'driver' => 'mysql',
            'host' => $in('db_host') ?: '127.0.0.1',
            'port' => $in('db_port') ?: '3306',
            'database' => $in('db_database'),
            'username' => $in('db_username'),
            'password' => (string) ($_POST['db_password'] ?? ''),
        ];
        if (Config::get('db.driver') === 'sqlite') {
            $db = Config::get('db'); // local development only
        }
        $admin = ['name' => $in('admin_name'), 'email' => strtolower($in('admin_email')), 'password' => (string) ($_POST['admin_password'] ?? '')];
        $appUrl = rtrim($in('app_url') ?: Config::get('app.url'), '/');

        $errors = [];
        if ($admin['name'] === '') {
            $errors['admin_name'] = 'Enter your name.';
        }
        if (!filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = 'Enter a valid email address.';
        }
        if (strlen($admin['password']) < 12) {
            $errors['admin_password'] = 'Use at least 12 characters.';
        }
        if (!preg_match('#^https?://[^/]+$#', $appUrl)) {
            $errors['app_url'] = 'Enter the site address, for example https://britishaiagents.com';
        }

        $pdo = null;
        if (!$errors) {
            try {
                $pdo = DB::connect($db);
            } catch (\Throwable $e) {
                $errors['db_password'] = 'Could not connect to the database: ' . $e->getMessage() . '. Check the database name, username and password in My20i, under MySQL Databases.';
            }
        }

        if ($errors) {
            Session::flash('errors', $errors);
            $old = $_POST;
            unset($old['db_password'], $old['admin_password'], $old['_token']);
            Session::flash('old', $old);
            redirect('/install');
        }

        $host = (string) parse_url($appUrl, PHP_URL_HOST);
        $env = [
            'APP_URL' => $appUrl,
            'APP_CANONICAL_HOST' => in_array($host, ['localhost', '127.0.0.1'], true) ? '' : $host,
            'APP_KEY' => Config::get('app.key') ?: bin2hex(random_bytes(32)),
        ];
        if (Config::get('db.driver') !== 'sqlite') {
            $env += [
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => $db['host'],
                'DB_PORT' => $db['port'],
                'DB_DATABASE' => $db['database'],
                'DB_USERNAME' => $db['username'],
                'DB_PASSWORD' => $db['password'],
            ];
        }
        Env::write(BASE_PATH . '/.env', $env);

        Migrator::run($pdo, $db['driver']);

        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$admin['email']]);
        if (!$exists->fetchColumn()) {
            $pdo->prepare('INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$admin['name'], $admin['email'], password_hash($admin['password'], PASSWORD_DEFAULT), now()]);
        }

        // Reconnect the shared connection with the saved details, then store defaults.
        Config::load(array_replace_recursive(require BASE_PATH . '/src/config.php', ['db' => $db]));
        $notify = $in('notify_email');
        Settings::set('notify_email', filter_var($notify, FILTER_VALIDATE_EMAIL) ? $notify : $admin['email']);
        Settings::set('installed_at', now());

        file_put_contents(self::LOCK, 'Installed ' . now() . "\n");

        Session::flash('status', 'Your site is ready. Sign in with the account you just created.');
        redirect('/admin/login');
    }
}
