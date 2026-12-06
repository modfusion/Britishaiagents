<?php
declare(strict_types=1);

namespace App\Core;

/**
 * A safe copy of the files that exist only on the server, kept one folder ABOVE public_html
 * (in "britishaiagents-keep"), so deleting public_html before uploading a new version loses nothing:
 *  - system/.env (database login and APP_KEY, which unlocks every saved key),
 *  - media/ (customers' logos and brand photos, and post pictures).
 * The site copies them there as it runs, and copies them back automatically when they are missing.
 * If the hosting does not allow writing there, everything still works as before, just without the copy.
 */
final class Keep
{
    private static function pub(): string
    {
        return defined('PUBLIC_PATH') ? PUBLIC_PATH : dirname(BASE_PATH);
    }

    public static function dir(): string
    {
        static $dir = null;
        if ($dir !== null) {
            return $dir;
        }
        // Normally next to public_html. When the site runs from a git clone in a subfolder of the
        // home folder (e.g. ~/Britishaiagents/public_html), use the home folder's existing copy, so
        // the clone picks up the live site's .env and pictures without copying anything by hand.
        $near = dirname(self::pub()) . '/britishaiagents-keep';
        $home = dirname(self::pub(), 2) . '/britishaiagents-keep';
        return $dir = (!is_dir($near) && is_dir($home)) ? $home : $near;
    }

    private static function ready(): bool
    {
        $d = self::dir();
        if (!is_dir($d) && !@mkdir($d, 0700, true)) {
            return false;
        }
        if (!is_file($d . '/.htaccess')) {
            @file_put_contents($d . '/.htaccess', "Require all denied\n"); // in case the folder is ever inside a website
        }
        return is_writable($d);
    }

    /** Before anything else: bring .env back if it was deleted, and keep the copy up to date. */
    public static function env(string $envPath): void
    {
        $copy = self::dir() . '/.env';
        try {
            if (!is_file($envPath)) {
                if (is_file($copy) && @copy($copy, $envPath)) {
                    @chmod($envPath, 0600);
                    @file_put_contents(self::dir() . '/restored.log', date('Y-m-d H:i:s') . " .env restored\n", FILE_APPEND);
                }
                return;
            }
            $cur = (string) @file_get_contents($envPath);
            if (!str_contains($cur, 'DB_DATABASE=') || preg_match('/^DB_DATABASE=\s*$/m', $cur)) {
                return; // never back up an empty, not-yet-installed .env over a good copy
            }
            if ((!is_file($copy) || md5_file($copy) !== md5($cur)) && self::ready()) {
                @file_put_contents($copy, $cur, LOCK_EX);
                @chmod($copy, 0600);
            }
        } catch (\Throwable) {
            // never stop the site because of the safe copy
        }
    }

    /** Copy a new media file (path like media/posts/12-ab.jpg) to the safe folder. */
    public static function saveMedia(string $rel): void
    {
        try {
            $rel = ltrim($rel, '/');
            $src = self::pub() . '/' . $rel;
            if (!str_starts_with($rel, 'media/') || str_contains($rel, '..') || !is_file($src) || !self::ready()) {
                return;
            }
            $dst = self::dir() . '/' . $rel;
            @mkdir(dirname($dst), 0700, true);
            @copy($src, $dst);
        } catch (\Throwable) {
        }
    }

    /** Copy all existing media to the safe folder once (for files made before this feature). */
    public static function backfill(): void
    {
        try {
            $marker = self::dir() . '/media-copied';
            if (is_file($marker) || !is_dir(self::pub() . '/media') || !self::ready()) {
                return;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::pub() . '/media', \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && preg_match('/\.(jpe?g|png|webp|gif)$/i', $f->getFilename())) {
                    self::saveMedia(substr($f->getPathname(), strlen(self::pub()) + 1));
                }
            }
            @touch($marker);
        } catch (\Throwable) {
        }
    }

    /** A /media/... file was requested but is missing from the website: put it back from the safe copy and send it. */
    public static function serveMedia(string $path): bool
    {
        $rel = ltrim($path, '/');
        if (!preg_match('#^media/[A-Za-z0-9/_.\-]+\.(jpe?g|png|webp|gif)$#i', $rel) || str_contains($rel, '..')) {
            return false;
        }
        $copy = self::dir() . '/' . $rel;
        if (!is_file($copy)) {
            return false;
        }
        $dst = self::pub() . '/' . $rel;
        @mkdir(dirname($dst), 0755, true);
        @copy($copy, $dst);
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        header('Content-Type: ' . (['png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'image/jpeg'));
        header('Content-Length: ' . filesize($copy));
        header('Cache-Control: public, max-age=86400');
        readfile($copy);
        return true;
    }
}
