<?php
use App\Core\Env;

return [
    'app' => [
        'name'           => Env::get('APP_NAME', 'British AI Agents'),
        'url'            => rtrim(Env::get('APP_URL', 'https://britishaiagents.com'), '/'),
        'canonical_host' => Env::get('APP_CANONICAL_HOST', ''),
        'force_https'    => Env::bool('FORCE_HTTPS', false),
        'debug'          => Env::bool('APP_DEBUG', false),
        'key'            => Env::get('APP_KEY', ''),
        'timezone'       => 'Europe/London',
    ],
    'db' => [
        'driver'   => Env::get('DB_CONNECTION', 'mysql'),
        'host'     => Env::get('DB_HOST', '127.0.0.1'),
        'port'     => Env::get('DB_PORT', '3306'),
        'database' => Env::get('DB_DATABASE', ''),
        'username' => Env::get('DB_USERNAME', ''),
        'password' => Env::get('DB_PASSWORD', ''),
    ],
    'mail' => [
        'driver'     => Env::get('MAIL_DRIVER', 'mail'), // mail | smtp | log
        'host'       => Env::get('MAIL_HOST', ''),
        'port'       => (int) Env::get('MAIL_PORT', '587'),
        'encryption' => Env::get('MAIL_ENCRYPTION', 'tls'), // tls | ssl | none
        'username'   => Env::get('MAIL_USERNAME', ''),
        'password'   => Env::get('MAIL_PASSWORD', ''),
        'from'       => Env::get('MAIL_FROM_ADDRESS', 'hello@britishaiagents.com'),
        'from_name'  => Env::get('MAIL_FROM_NAME', 'British AI Agents'),
    ],
];
