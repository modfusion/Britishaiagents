<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = '/' . trim(rawurldecode($uri), '/');
        // When the app runs from a sub-folder (public/ inside public_html), strip it.
        foreach (['/public'] as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix . '/')) {
                $uri = substr($uri, strlen($prefix)) ?: '/';
            }
        }
        return $uri === '' ? '/' : $uri;
    }

    public static function input(string $key, mixed $default = ''): mixed
    {
        $v = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public static function query(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    }
}
