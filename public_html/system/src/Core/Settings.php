<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value business settings editable from the admin (contact details, notifications). */
final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'company_name'       => 'British AI Agents',
        'legal_name'         => '',
        'company_number'     => '',
        'vat_number'         => '',
        'registered_address' => '',
        'contact_email'      => 'hello@britishaiagents.com',
        'contact_phone'      => '',
        'notify_email'       => '',
        'linkedin_url'       => '',
        'show_pricing'       => '1',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            try {
                foreach (DB::select('SELECT `key`, `value` FROM settings') as $row) {
                    self::$cache[$row['key']] = $row['value'];
                }
            } catch (\Throwable) {
                // Database not ready yet; defaults are fine.
            }
        }
        return self::$cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function get(string $key, string $default = ''): string
    {
        $v = self::all()[$key] ?? null;
        return ($v === null || $v === '') ? $default : (string) $v;
    }

    public static function set(string $key, string $value): void
    {
        if (DB::driver() === 'sqlite') {
            DB::run('INSERT OR REPLACE INTO settings (`key`, `value`) VALUES (?, ?)', [$key, $value]);
        } else {
            DB::run('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)', [$key, $value]);
        }
        self::$cache = null;
    }
}
