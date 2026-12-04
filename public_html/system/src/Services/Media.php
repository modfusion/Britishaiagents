<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Images and files kept in the database, so replacing the website folder never loses them.
 * Paths look like "media/db/123-a1b2c3d4e5f6a7b8.jpg" and are served by the app (under /media/, the address prefix
 * TikTok and Instagram fetch pictures from). Older files saved on disk
 * (media/brands/…, media/posts/…) still work until they are moved in.
 */
final class Media
{
    public const PREFIX = 'media/db/';

    /** Save bytes. $public files are served to anyone with the (unguessable) address; private ones only through the app. */
    public static function put(string $bytes, string $mime, string $kind, int $brandId = 0, bool $public = true, int $refId = 0, ?string $name = null): string
    {
        $key = bin2hex(random_bytes(8));
        $id = DB::insert('media', [
            'brand_id' => $brandId ?: null, 'ref_id' => $refId ?: null, 'name' => $name, 'kind' => $kind, 'mime' => $mime, 'size' => strlen($bytes),
            'access_key' => $key, 'is_public' => $public ? 1 : 0, 'data' => base64_encode($bytes), 'created_at' => now(),
        ]);
        $ext = ['image/png' => '.png', 'image/jpeg' => '.jpg', 'image/webp' => '.webp'][$mime] ?? '';
        return self::PREFIX . $id . '-' . $key . ($public ? $ext : '');
    }

    /** [id, key] from a path, or null for an older disk path. */
    private static function parse(?string $path): ?array
    {
        if ($path && preg_match('#^/?media/db/(\d+)-([a-f0-9]{16})(?:\.(?:jpg|png|webp))?$#', $path, $m)) {
            return [(int) $m[1], $m[2]];
        }
        return null;
    }

    /** @return array{bytes:string, mime:string, public:bool}|null */
    public static function get(?string $path): ?array
    {
        if (!$path) {
            return null;
        }
        if ($p = self::parse($path)) {
            $row = DB::first('SELECT mime, data, is_public FROM media WHERE id = ? AND access_key = ?', [$p[0], $p[1]]);
            return $row ? ['bytes' => (string) base64_decode((string) $row['data']), 'mime' => (string) $row['mime'], 'public' => (bool) $row['is_public']] : null;
        }
        $file = self::diskFile($path);
        if (!$file) {
            return null;
        }
        $mime = @mime_content_type($file) ?: 'application/octet-stream';
        return ['bytes' => (string) file_get_contents($file), 'mime' => $mime, 'public' => true];
    }

    public static function bytes(?string $path): ?string
    {
        return self::get($path)['bytes'] ?? null;
    }

    public static function exists(?string $path): bool
    {
        if ($p = self::parse($path)) {
            return (bool) DB::value('SELECT 1 FROM media WHERE id = ? AND access_key = ?', [$p[0], $p[1]]);
        }
        return self::diskFile($path) !== null;
    }

    public static function delete(?string $path): void
    {
        if ($p = self::parse($path)) {
            DB::run('DELETE FROM media WHERE id = ? AND access_key = ?', [$p[0], $p[1]]);
        } elseif ($f = self::diskFile($path)) {
            @unlink($f);
        }
    }

    /** Older files on disk, inside the public folder or the app's storage. */
    public static function diskFile(?string $path): ?string
    {
        if (!$path || str_contains($path, '..')) {
            return null;
        }
        $base = defined('PUBLIC_PATH') ? PUBLIC_PATH : BASE_PATH . '/public';
        foreach ([$base . '/' . ltrim($path, '/'), BASE_PATH . '/' . ltrim($path, '/')] as $f) {
            if (is_file($f)) {
                return $f;
            }
        }
        return null;
    }

    /** Copy an older disk file into the database. Returns the new path, or the old one if the file is gone. */
    public static function adopt(?string $path, string $kind, int $brandId = 0, bool $public = true): ?string
    {
        if (!$path || self::parse($path)) {
            return $path;
        }
        $file = self::diskFile($path);
        if (!$file) {
            return null; // the file was already lost
        }
        return self::put((string) file_get_contents($file), @mime_content_type($file) ?: 'image/jpeg', $kind, $brandId, $public);
    }

    /** A private file kept for a conversation (files customers send on WhatsApp). */
    public static function named(string $kind, int $refId, string $name): ?array
    {
        $row = DB::first('SELECT mime, data FROM media WHERE kind = ? AND ref_id = ? AND name = ? ORDER BY id DESC LIMIT 1', [$kind, $refId, $name]);
        return $row ? ['bytes' => (string) base64_decode((string) $row['data']), 'mime' => (string) $row['mime']] : null;
    }

    public static function deleteFor(string $kind, int $refId): void
    {
        DB::run('DELETE FROM media WHERE kind = ? AND ref_id = ?', [$kind, $refId]);
    }

    /** GET /media/db/{name}: public images (post pictures, logos, photos) for the site and the social networks. */
    public static function serve(string $name): void
    {
        $m = self::get(self::PREFIX . $name);
        if (!$m || !$m['public']) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        header('Content-Type: ' . $m['mime']);
        header('Content-Length: ' . strlen($m['bytes']));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        echo $m['bytes'];
    }
}
