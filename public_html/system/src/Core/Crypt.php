<?php
declare(strict_types=1);

namespace App\Core;

/** Encrypts secrets (API keys) stored in the database, using APP_KEY. */
final class Crypt
{
    private static function key(): string
    {
        $k = (string) Config::get('app.key', '');
        if ($k === '') {
            throw new \RuntimeException('APP_KEY is not set. Run the installer first.');
        }
        return sodium_crypto_generichash($k, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /**
     * Earlier APP_KEYs (APP_KEY_PREVIOUS in .env, comma-separated), so secrets saved before a reinstall
     * can still be read. New secrets are always saved with the current APP_KEY.
     */
    private static function previousKeys(): array
    {
        $out = [];
        foreach (explode(',', (string) Env::get('APP_KEY_PREVIOUS', '')) as $k) {
            $k = trim($k);
            if ($k !== '') {
                $out[] = sodium_crypto_generichash($k, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
            }
        }
        return $out;
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $stored): string
    {
        if ($stored === '' || !str_starts_with($stored, 'enc:')) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        foreach (array_merge([self::key()], self::previousKeys()) as $key) {
            $plain = sodium_crypto_secretbox_open($box, $nonce, $key);
            if ($plain !== false) {
                return $plain;
            }
        }
        return '';
    }

    /** Show only the end of a secret, e.g. sk_live_...4f2a */
    public static function mask(string $secret): string
    {
        if ($secret === '') {
            return '';
        }
        $prefix = preg_match('/^([a-z]+_(?:test|live)_)/', $secret, $m) ? $m[1] : '';
        return $prefix . '…' . substr($secret, -4);
    }
}
