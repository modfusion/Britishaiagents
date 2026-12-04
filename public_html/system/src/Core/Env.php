<?php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    private static array $vars = [];

    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if (strlen($value) >= 2 && ($value[0] === '"' && str_ends_with($value, '"'))) {
                $value = stripcslashes(substr($value, 1, -1));
            } elseif (strlen($value) >= 2 && ($value[0] === "'" && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            self::$vars[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$vars[$key] ?? (getenv($key) !== false ? (string) getenv($key) : $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null || $v === '') {
            return $default;
        }
        return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    /** Write or update keys in the .env file (used by the installer and settings). */
    public static function write(string $path, array $values): bool
    {
        $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];
        $done = [];
        foreach ($lines as $i => $line) {
            $trim = trim($line);
            if ($trim === '' || $trim[0] === '#' || !str_contains($trim, '=')) {
                continue;
            }
            $key = trim(explode('=', $trim, 2)[0]);
            if (array_key_exists($key, $values)) {
                $lines[$i] = $key . '=' . self::quote((string) $values[$key]);
                $done[$key] = true;
            }
        }
        foreach ($values as $key => $value) {
            if (!isset($done[$key])) {
                $lines[] = $key . '=' . self::quote((string) $value);
            }
        }
        foreach ($values as $k => $v) {
            self::$vars[$k] = (string) $v;
        }
        return file_put_contents($path, implode("\n", $lines) . "\n", LOCK_EX) !== false;
    }

    private static function quote(string $v): string
    {
        if ($v === '' || preg_match('/[\s#"\'\\\\=]/', $v)) {
            return '"' . addcslashes($v, "\"\\") . '"';
        }
        return $v;
    }
}
