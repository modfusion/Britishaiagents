<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Draws a branded 1080x1080 poster for a post from one of ten templates. Every template splits the
 * square into fixed zones (header, body, footer) and the photo always has its own zone, so text never
 * sits on top of a picture. Drawn at double size and scaled down for smooth edges. Pictures, logos and
 * photos are kept in the database (see Media), so replacing the website folder never loses them.
 */
final class PostImage
{
    public const DEFAULT_COLOR = '#12306B';

    public const TEMPLATES = [
        'smart' => 'Smart: photo on the right with a curved edge',
        'deadline' => 'Deadline: dark brand colour, highlighted date',
        'advisory' => 'Advisory: round photo top right, icon row',
        'cloud' => 'Spotlight: round photo on a soft colour shape',
        'tech' => 'Rings: round photo with colour rings',
        'trust' => 'Trust: tall photo fading in, wave at the bottom',
        'yearend' => 'Arc: photo behind a sweeping arc',
        'corner' => 'Corner: framed photo with corner shapes',
        'growth' => 'Growth: large round photo with arcs',
        'banner' => 'Banner: photo across the top, text below',
    ];

    /** Choices for a brand's default and for a week of posts. */
    public const CHOICES = ['rotate' => 'Mix all 10 templates'] + self::TEMPLATES;

    /** Older name for the choices, kept so older views still work. */
    public const STYLES = self::CHOICES;

    private const OUT = 1080;
    private const K = 2;            // drawing scale
    private const S = 2160;         // canvas size while drawing
    private const PAD = 64;         // side margin, in 1080 units
    private const FOOT = 892;       // footer starts here, in 1080 units

    /** Paths are database images (img/…) or older files on disk. Kept for older callers. */
    public static function file(?string $path): ?string
    {
        return Media::diskFile($path);
    }

    public static function available(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagettftext');
    }

    private static function font(string $name): string
    {
        return BASE_PATH . '/src/Resources/fonts/' . $name . '.ttf';
    }

    /** The template a post uses: its own, else the brand's, else one picked by the post number. */
    public static function templateFor(array $post, array $brand): string
    {
        $t = (string) ($post['template'] ?? '');
        if (isset(self::TEMPLATES[$t])) {
            return $t;
        }
        $t = (string) ($brand['template'] ?? '');
        if (isset(self::TEMPLATES[$t])) {
            return $t;
        }
        $keys = array_keys(self::TEMPLATES);
        return $keys[((int) ($post['id'] ?? 0)) % count($keys)];
    }

    /* ---------- colours ---------- */

    private static function rgb(string $hex): array
    {
        return array_map('intval', sscanf($hex, '#%02x%02x%02x'));
    }

    private static function mix(array $a, array $b, float $t): array
    {
        return [(int) round($a[0] + ($b[0] - $a[0]) * $t), (int) round($a[1] + ($b[1] - $a[1]) * $t), (int) round($a[2] + ($b[2] - $a[2]) * $t)];
    }

    private static function lum(array $c): float
    {
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    private static function col($im, array $c, int $alpha = 0): int
    {
        return imagecolorallocatealpha($im, $c[0], $c[1], $c[2], $alpha);
    }

    /** Brand palette: primary, dark ink for text on white, deep background, accent, light tint. */
    public static function palette(array $brand): array
    {
        $ok = fn($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v);
        $p = self::rgb($ok($brand['brand_color'] ?? null) ? $brand['brand_color'] : self::DEFAULT_COLOR);
        $navy = [10, 22, 48];
        $ink = self::lum($p) < 80 ? $p : self::mix($p, $navy, 0.7);
        $deep = self::lum($p) < 80 ? $p : self::mix($p, $navy, 0.45);
        if ($ok($brand['accent_color'] ?? null)) {
            $a = self::rgb($brand['accent_color']);
        } else {
            $a = self::lum($p) < 80 ? self::mix($p, [40, 150, 240], 0.75) : $p;
        }
        if (abs(self::lum($a) - self::lum($deep)) < 40) {
            $a = self::mix($a, [255, 255, 255], 0.35);
        }
        // An accent light enough to read on the deep colour.
        $aLight = self::lum($a) < 150 ? self::mix($a, [255, 255, 255], 0.45) : $a;
        // An accent dark enough to read on white.
        $aDark = self::lum($a) > 150 ? self::mix($a, $navy, 0.45) : $a;
        // Button colour: the accent, dark enough for white text.
        $btn = self::lum($a) > 140 ? self::mix($a, $navy, min(0.6, (self::lum($a) - 140) / 160 + 0.15)) : $a;
        return [
            'btn' => $btn, 'p' => $p, 'ink' => $ink, 'deep' => $deep, 'a' => $a, 'aLight' => $aLight, 'aDark' => $aDark,
            'tint' => self::mix($a, [255, 255, 255], 0.88), 'paper' => [244, 245, 248], 'grey' => [92, 99, 112], 'white' => [255, 255, 255],
        ];
    }

    /* ---------- text helpers ---------- */

    private static function u(float $v): int
    {
        return (int) round($v * self::K);
    }

    private static function wrap(string $text, string $font, float $size, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            if ($word === '') {
                continue;
            }
            $try = $line === '' ? $word : $line . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $try);
            if ($box[2] - $box[0] > $width && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }

    /** Largest size (canvas units) between max and min at which text fits in maxLines. */
    private static function fit(string $text, string $font, int $max, int $min, int $width, int $maxLines): array
    {
        for ($size = $max; $size >= $min; $size -= 2) {
            $lines = self::wrap($text, $font, $size, $width);
            $tooWide = false;
            foreach ($lines as $l) {
                if (self::textW($l, $font, $size) > $width) {
                    $tooWide = true;
                }
            }
            if (count($lines) <= $maxLines && !$tooWide) {
                return [$size, $lines];
            }
        }
        $lines = self::wrap($text, $font, $min, $width);
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim($lines[$maxLines - 1], ' ,.;:') . '…';
        }
        // A single word longer than the width: shrink until it fits.
        foreach ($lines as $l) {
            while (self::textW($l, $font, $min) > $width && $min > 12) {
                $min -= 2;
            }
        }
        return [$min, $lines];
    }

    private static function textW(string $text, string $font, float $size): int
    {
        $b = imagettfbbox($size, 0, $font, $text);
        return $b[2] - $b[0];
    }

    /** Height of a block of lines drawn by lines(). */
    private static function blockH(int $n, int $size, float $lh): int
    {
        return $n ? (int) round(($n - 1) * self::step($size, $lh) + $size * 1.3) : 0;
    }

    /** Distance between lines. GD sizes are points (96 dpi), so a glyph is a third taller than the size. */
    private static function step(int $size, float $lh): int
    {
        return (int) round($size * (96 / 72) * $lh * 0.92);
    }

    /** Draws lines from a top y; returns the y just below the block. */
    private static function lines($im, array $lines, string $font, int $size, int $x, int $top, int $color, float $lh = 1.12, string $align = 'left', int $width = 0): int
    {
        $y = $top + (int) round($size * 0.98);
        foreach ($lines as $l) {
            $lx = $x;
            if ($align === 'center') {
                $lx = $x + (int) (($width - self::textW($l, $font, $size)) / 2);
            }
            imagettftext($im, $size, 0, $lx, $y, $color, $font, $l);
            $y += self::step($size, $lh);
        }
        return $top + self::blockH(count($lines), $size, $lh);
    }

    /* ---------- shapes ---------- */

    private static function roundRect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = max(0, min($r, (int) (($x2 - $x1) / 2), (int) (($y2 - $y1) / 2)));
        if ($r === 0) {
            imagefilledrectangle($im, $x1, $y1, $x2, $y2, $color);
            return;
        }
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }

    private static function gradient($im, int $x1, int $y1, int $x2, int $y2, array $from, array $to): void
    {
        $h = max(1, $y2 - $y1);
        for ($y = $y1; $y < $y2; $y += 2) {
            imagefilledrectangle($im, $x1, $y, $x2, $y + 1, self::col($im, self::mix($from, $to, ($y - $y1) / $h)));
        }
    }

    private static function icon($im, string $kind, int $cx, int $cy, int $size, int $color): void
    {
        if ($kind === 'web') {
            imagesetthickness($im, max(3, (int) ($size / 11)));
            imageellipse($im, $cx, $cy, $size, $size, $color);
            imageellipse($im, $cx, $cy, (int) ($size * 0.42), $size, $color);
            imageline($im, $cx - (int) ($size / 2), $cy, $cx + (int) ($size / 2), $cy, $color);
            imagesetthickness($im, 1);
            return;
        }
        $glyph = ['phone' => "\u{260E}", 'mail' => "\u{2709}", 'check' => "\u{2714}"][$kind];
        $font = self::font('Icons');
        $fs = (int) ($size * 0.82);
        $b = imagettfbbox($fs, 0, $font, $glyph);
        $w = $b[2] - $b[0];
        $h = $b[1] - $b[7];
        imagettftext($im, $fs, 0, $cx - (int) ($w / 2) - $b[0], $cy + (int) ($h / 2) - $b[1], $color, $font, $glyph);
    }

    /** Loads a stored image (logo or photo). */
    private static function load(?string $path)
    {
        $bytes = Media::bytes($path);
        if (!$bytes) {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        if ($im && !imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        return $im ?: null;
    }

    private static function placeLogo($im, $logo, int $x, int $y, int $maxW, int $maxH, string $align = 'left'): array
    {
        $w = imagesx($logo);
        $h = imagesy($logo);
        $r = min($maxW / $w, $maxH / $h);
        $nw = (int) ($w * $r);
        $nh = (int) ($h * $r);
        if ($align === 'right') {
            $x -= $nw;
        } elseif ($align === 'center') {
            $x -= (int) ($nw / 2);
        }
        imagealphablending($im, true);
        imagecopyresampled($im, $logo, $x, $y, 0, 0, $nw, $nh, $w, $h);
        return [$nw, $nh];
    }

    /** Photo cropped to fill a box, with rounded corners. */
    private static function photoBox($im, $photo, int $x, int $y, int $w, int $h, int $r): void
    {
        $pw = imagesx($photo);
        $ph = imagesy($photo);
        $scale = max($w / $pw, $h / $ph);
        $sw = (int) round($w / $scale);
        $sh = (int) round($h / $scale);
        $tmp = imagecreatetruecolor($w, $h);
        imagecopyresampled($tmp, $photo, 0, 0, (int) (($pw - $sw) / 2), (int) (($ph - $sh) / 3), $w, $h, $sw, $sh);
        $r = min($r, (int) ($w / 2), (int) ($h / 2));
        for ($row = 0; $row < $h; $row++) {
            $inset = 0;
            if ($r > 0) {
                $dy = $row < $r ? $r - $row - 0.5 : ($row >= $h - $r ? $row - ($h - $r) + 0.5 : -1);
                if ($dy >= 0) {
                    $inset = (int) ceil($r - sqrt(max(0, $r * $r - $dy * $dy)));
                }
            }
            if ($w - 2 * $inset > 0) {
                imagecopy($im, $tmp, $x + $inset, $y + $row, $inset, $row, $w - 2 * $inset, 1);
            }
        }
        imagedestroy($tmp);
    }

    /** Circular photo with a ring. */
    private static function photoCircle($im, $photo, int $cx, int $cy, int $d, int $ring, int $ringW): void
    {
        imagefilledellipse($im, $cx, $cy, $d + 2 * $ringW, $d + 2 * $ringW, $ring);
        self::photoBox($im, $photo, $cx - (int) ($d / 2), $cy - (int) ($d / 2), $d, $d, (int) ($d / 2));
    }

    /* ---------- content ---------- */

    private static function points(array $post, array $brand): array
    {
        $raw = trim((string) ($post['points'] ?? ''));
        $items = $raw !== '' ? preg_split('/\s*\|\s*|\n+/', $raw) : [];
        if (!$items && !empty($brand['services'])) {
            foreach (preg_split('/[\n,;•]+/', (string) $brand['services']) as $s) {
                $s = trim($s, " -\t.");
                if ($s !== '' && mb_strlen($s) <= 30) {
                    $items[] = $s;
                }
            }
        }
        $items = array_values(array_filter(array_map(fn($s) => mb_strimwidth(trim($s), 0, 40, '…'), $items)));
        return array_slice($items, 0, 4);
    }

    private static function photoFor(array $post, array $brand)
    {
        if (!empty($post['photo_path']) && ($own = self::load($post['photo_path']))) {
            return $own; // a photo chosen for this post
        }
        $photos = json_decode((string) ($brand['photos'] ?? ''), true) ?: [];
        if (!$photos) {
            return null;
        }
        return self::load($photos[((int) ($post['id'] ?? 0)) % count($photos)]);
    }

    public static function site(?string $url): string
    {
        return preg_replace('#^https?://#i', '', rtrim((string) $url, '/'));
    }

    private static function headline(array $post): string
    {
        $h = trim((string) (($post['headline'] ?? '') ?: ($post['topic'] ?? '')));
        if ($h === '') {
            $h = mb_strimwidth(trim((string) strtok((string) ($post['content'] ?? ''), "\n")), 0, 80, '…');
        }
        return $h;
    }

    private static function cta(array $post): string
    {
        $t = trim((string) ($post['cta'] ?? ''));
        if ($t !== '') {
            return mb_strimwidth($t, 0, 28, '');
        }
        $d = ['Get in Touch Today', 'Book a Free Consultation', 'Talk to Our Experts', 'Find Out More', 'Get Expert Help', 'Let\'s Grow Together', 'Get Started Today'];
        return $d[((int) ($post['id'] ?? 0)) % count($d)];
    }

    /* ---------- shared blocks ---------- */

    /** Logo (or brand name) at the top left, tagline at the top right. Returns the y below the header. */
    private static function header($im, array $c, bool $dark, int $y, bool $tagline = true, int $right = 0): int
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $pad = $u(self::PAD);
        $right = $right ?: self::S - $pad;
        $tag = $tagline ? trim((string) ($c['brand']['tagline'] ?? '')) : '';
        $tagW = $tag !== '' ? $u(290) : 0;
        $logoMaxW = min($u(360), $right - $pad - $tagW - $u(40));
        $ink = self::col($im, $dark ? $pal['white'] : $pal['ink']);
        $accent = self::col($im, $dark ? $pal['aLight'] : $pal['a']);
        $logo = self::load($c['brand']['logo_path'] ?? null);
        if ($logo) {
            $lw = imagesx($logo);
            $lh = imagesy($logo);
            $r = min($logoMaxW / $lw, $u(96) / $lh);
            if ($dark) {
                self::roundRect($im, $pad - $u(16), $y - $u(12), $pad + (int) ($lw * $r) + $u(16), $y + (int) ($lh * $r) + $u(12), $u(14), self::col($im, $pal['white']));
            }
            [, $h] = self::placeLogo($im, $logo, $pad, $y, $logoMaxW, $u(96));
            imagedestroy($logo);
            $bottom = $y + $h + ($dark ? $u(12) : 0);
        } else {
            $nf = self::font('Poppins-ExtraBold');
            [$ns, $nl] = self::fit(mb_strtoupper((string) $c['brand']['name']), $nf, $u(36), $u(22), $logoMaxW - $u(28), 2);
            $bh = self::blockH(count($nl), $ns, 1.15);
            imagefilledrectangle($im, $pad, $y + $u(4), $pad + $u(8), $y + $bh - $u(4), $accent);
            self::lines($im, $nl, $nf, $ns, $pad + $u(26), $y, $ink, 1.15);
            $bottom = $y + $bh;
        }
        if ($tag !== '') {
            $tf = self::font('Poppins-Medium');
            [$ts, $tl] = self::fit($tag, $tf, $u(21), $u(16), $tagW, 2);
            $tw = 0;
            foreach ($tl as $l) {
                $tw = max($tw, self::textW($l, $tf, $ts));
            }
            $tx = $right - $tw;
            $th = self::blockH(count($tl), $ts, 1.3);
            imagefilledrectangle($im, $tx - $u(20), $y + $u(4), $tx - $u(16), $y + $th - $u(4), $accent);
            self::lines($im, $tl, $tf, $ts, $tx, $y, $ink, 1.3);
            $bottom = max($bottom, $y + $th);
        }
        return max($bottom, $y + $u(60));
    }

    /**
     * Contact footer from $top to the bottom edge. Modes: dark (brand band, white text), light (white band),
     * clear (no band, rule above), onbrand (no band, on a coloured background).
     */
    private static function footer($im, array $c, int $top, string $mode): void
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $S = self::S;
        $pad = $u(self::PAD);
        $b = $c['brand'];
        switch ($mode) {
            case 'dark':
                imagefilledrectangle($im, 0, $top, $S, $S, self::col($im, $pal['deep']));
                imagefilledrectangle($im, 0, $top, $S, $top + $u(6), self::col($im, $pal['a']));
                $fg = $pal['white'];
                [$pillBg, $pillFg] = [$pal['white'], $pal['ink']];
                break;
            case 'light':
                imagefilledrectangle($im, 0, $top, $S, $S, self::col($im, $pal['white']));
                imagefilledrectangle($im, 0, $top, $S, $top + $u(6), self::col($im, $pal['a']));
                $fg = $pal['ink'];
                [$pillBg, $pillFg] = [$pal['deep'], $pal['white']];
                break;
            case 'onbrand':
                imagefilledrectangle($im, $pad, $top, $S - $pad, $top + $u(2), self::col($im, $pal['white'], 90));
                $fg = $pal['white'];
                [$pillBg, $pillFg] = [$pal['white'], $pal['ink']];
                break;
            default: // clear
                imagefilledrectangle($im, $pad, $top, $S - $pad, $top + $u(2), self::col($im, $pal['ink'], 100));
                $fg = $pal['ink'];
                [$pillBg, $pillFg] = [$pal['deep'], $pal['white']];
        }
        $on = self::col($im, $fg);
        $phone = trim((string) ($b['phone'] ?? ''));
        $email = trim((string) ($b['email'] ?? ''));
        $site = self::site($b['website'] ?? '');
        $h = $S - $top;
        $mid = $top + (int) ($h / 2) + $u(3);
        $x = $pad;
        $pf = self::font('Poppins-Bold');
        $mf = self::font('Poppins-Medium');
        if ($phone !== '') {
            $label = 'Call us now';
            $pw = self::textW($label, $pf, $u(24)) + $u(92);
            self::roundRect($im, $x, $mid - $u(34), $x + $pw, $mid + $u(34), $u(34), self::col($im, $pillBg));
            $pillCol = self::col($im, $pillFg);
            self::icon($im, 'phone', $x + $u(38), $mid, $u(34), $pillCol);
            imagettftext($im, $u(24), 0, $x + $u(66), $mid + $u(9), $pillCol, $pf, $label);
            $x += $pw + $u(28);
            imagefilledrectangle($im, $x, $mid - $u(44), $x + $u(2), $mid + $u(44), self::col($im, $fg, 90));
            $x += $u(28);
        }
        $rows = [];
        if ($phone !== '') {
            $rows[] = ['phone', $phone, $pf, 32];
        }
        if ($email !== '') {
            $rows[] = ['mail', $email, $mf, 21];
        }
        if ($site !== '') {
            $rows[] = ['web', $site, $mf, 21];
        }
        if (!$rows) {
            $rows[] = ['', (string) $b['name'], $pf, 28];
        }
        $maxW = $S - $pad - $x - $u(50);
        $gap = $u(count($rows) === 3 ? 12 : 18);
        $sizes = [];
        $total = 0;
        foreach ($rows as $i => [, $text, $font, $size]) {
            $sz = $u(count($rows) === 3 && $size > 30 ? 28 : $size);
            while (self::textW($text, $font, $sz) > $maxW && $sz > $u(14)) {
                $sz -= 2;
            }
            $sizes[$i] = $sz;
            $total += $sz + ($i ? $gap : 0);
        }
        $ry = $mid - (int) ($total / 2);
        foreach ($rows as $i => [$kind, $text, $font]) {
            $sz = $sizes[$i];
            $tx = $x;
            if ($kind !== '') {
                self::icon($im, $kind, $x + $u(16), $ry + (int) ($sz / 2), $u($kind === 'phone' ? 30 : 26), $on);
                $tx = $x + $u(46);
            }
            imagettftext($im, $sz, 0, $tx, $ry + $sz, $on, $font, $text);
            $ry += $sz + $gap;
        }
    }

    /**
     * Headline, accent rule and supporting line fitted inside a box. Never draws outside it.
     * Options: hf, sf (fonts), max, min (headline size in 1080 units), lines (max headline lines), ink, sub, rule (colours),
     * align (left|center), valign (top|middle), lh, upper.
     */
    private static function textBlock($im, array $c, int $x, int $top, int $w, int $h, array $o): int
    {
        $u = fn($v) => self::u($v);
        $head = $o['text'] ?? $c['headline'];
        if (!empty($o['upper'])) {
            $head = mb_strtoupper($head);
        }
        $sub = array_key_exists('subText', $o) ? (string) $o['subText'] : $c['sub'];
        $hf = $o['hf'] ?? self::font('Poppins-ExtraBold');
        $sf = $o['sf'] ?? self::font('Poppins-SemiBold');
        $lh = $o['lh'] ?? 1.18;
        $align = $o['align'] ?? 'left';
        $maxLines = $o['lines'] ?? ($sub !== '' ? 4 : 5);
        $ruleH = isset($o['rule']) ? $u(46) : $u(10);
        $hMax = $o['max'] ?? 80;
        $hMin = $o['min'] ?? 34;
        for ($m = $hMax; ; $m -= 4) {
            [$hs, $hl] = self::fit($head, $hf, $u($m), $u(min($m, $hMin)), $w, $maxLines);
            $hH = self::blockH(count($hl), $hs, $lh);
            [$ss, $sl] = $sub !== '' ? self::fit($sub, $sf, max($u(22), (int) ($hs * 0.5)), $u(20), $w, 2) : [0, []];
            $sH = $sl ? self::blockH(count($sl), $ss, 1.38) : 0;
            $total = $hH + $ruleH + $sH;
            if ($total <= $h || $m <= $hMin) {
                break;
            }
        }
        if ($total > $h && $sl) { // still too tall: drop the supporting line
            $sl = [];
            $total = $hH + $ruleH;
        }
        $y = $top + (($o['valign'] ?? 'middle') === 'middle' ? max(0, (int) (($h - $total) / 2)) : 0);
        $after = self::lines($im, $hl, $hf, $hs, $x, $y, $o['ink'], $lh, $align, $w);
        if (isset($o['rule'])) {
            $rx = $align === 'center' ? $x + (int) ($w / 2) - $u(48) : $x;
            imagefilledrectangle($im, $rx, $after + $u(20), $rx + $u(96), $after + $u(27), $o['rule']);
        }
        if ($sl) {
            $after = self::lines($im, $sl, $sf, $ss, $x, $after + $ruleH, $o['sub'] ?? $o['ink'], 1.38, $align, $w);
        }
        return $after;
    }

    /** Points side by side, each with a tick in a circle. Height 168. */
    private static function pointsRow($im, array $c, int $x, int $top, int $w, bool $dark): void
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $n = count($c['points']);
        $colW = (int) ($w / $n);
        $lf = self::font('Poppins-SemiBold');
        $d = $u(70);
        $ink = self::col($im, $dark ? $pal['white'] : $pal['ink']);
        foreach ($c['points'] as $i => $pt) {
            $cx = $x + $colW * $i + (int) ($colW / 2);
            $cy = $top + (int) ($d / 2);
            imagefilledellipse($im, $cx, $cy, $d, $d, self::col($im, $dark ? $pal['a'] : $pal['tint']));
            self::icon($im, 'check', $cx, $cy, $u(36), self::col($im, $dark ? $pal['white'] : $pal['aDark']));
            [$ls, $ll] = self::fit($pt, $lf, $u(21), $u(16), $colW - $u(24), 2);
            self::lines($im, $ll, $lf, $ls, $x + $colW * $i, $top + $d + $u(14), $ink, 1.35, 'center', $colW);
            if ($i > 0) {
                imagefilledrectangle($im, $x + $colW * $i - $u(1), $top + $u(8), $x + $colW * $i + $u(1), $top + $u(150), self::col($im, $dark ? $pal['white'] : $pal['a'], 100));
            }
        }
    }

    /** Points as rows, each with a tick. Fills up to $h. */
    private static function pointsList($im, array $c, int $x, int $top, int $w, int $h, bool $dark, int $maxSize = 32): void
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $n = count($c['points']);
        if (!$n) {
            return;
        }
        $rowH = min((int) ($h / $n), $u(118));
        $d = min($u(56), (int) ($rowH * 0.7));
        $lf = self::font('Poppins-SemiBold');
        $ink = self::col($im, $dark ? $pal['white'] : $pal['ink']);
        $sizes = [];
        foreach ($c['points'] as $pt) {
            $sizes[] = self::fit($pt, $lf, $u($maxSize), $u(18), $w - $d - $u(30), 2);
        }
        $size = min(array_column($sizes, 0)); // same size on every row
        $y = $top + max(0, (int) (($h - $rowH * $n) / 2));
        foreach ($c['points'] as $i => $pt) {
            [, $ll] = self::fit($pt, $lf, $size, $size, $w - $d - $u(30), 2);
            $cy = $y + (int) ($rowH / 2);
            imagefilledellipse($im, $x + (int) ($d / 2), $cy, $d, $d, self::col($im, $dark ? $pal['a'] : $pal['deep']));
            self::icon($im, 'check', $x + (int) ($d / 2), $cy, (int) ($d * 0.52), self::col($im, $pal['white']));
            $bh = self::blockH(count($ll), $size, 1.25);
            self::lines($im, $ll, $lf, $size, $x + $d + $u(30), $cy - (int) ($bh / 2), $ink, 1.25);
            $y += $rowH;
        }
    }

    /* ---------- main ---------- */

    /** Make (or remake) the picture for a post and keep it in the database. Returns its path. */
    public static function make(array $post, array $brand): ?string
    {
        if (!self::available()) {
            return null;
        }
        $im = self::render($post, $brand);
        ob_start();
        imagejpeg($im, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);
        if ($bytes === '') {
            return null;
        }
        $path = Media::put($bytes, 'image/jpeg', 'post', (int) ($brand['id'] ?? 0));
        if (!empty($post['image_path'])) {
            Media::delete($post['image_path']);
        }
        return $path;
    }

    /** Returns a finished 1080x1080 GD image. */
    public static function render(array $post, array $brand)
    {
        $S = self::S;
        $im = imagecreatetruecolor($S, $S);
        imagealphablending($im, true);
        imageantialias($im, false);
        $c = [
            'post' => $post, 'brand' => $brand, 'pal' => self::palette($brand),
            'headline' => self::headline($post), 'sub' => trim((string) ($post['subline'] ?? '')),
            'accent' => trim((string) ($post['accent'] ?? '')), 'cta' => self::cta($post),
            'points' => self::points($post, $brand), 'photo' => self::photoFor($post, $brand),
        ];
        $t = self::templateFor($post, $brand);
        self::{'t' . ucfirst($t)}($im, $c);
        if ($c['photo']) {
            imagedestroy($c['photo']);
        }
        $out = imagecreatetruecolor(self::OUT, self::OUT);
        imagecopyresampled($out, $im, 0, 0, 0, 0, self::OUT, self::OUT, $S, $S);
        imagedestroy($im);
        return $out;
    }

    /* ---------- premium building blocks ---------- */

    /** Light background: white fading to a cool tint. */
    private static function paper($im, array $c): void
    {
        self::gradient($im, 0, 0, self::S, self::S, [255, 255, 255], self::mix($c['pal']['tint'], [255, 255, 255], 0.35));
    }

    /** Logo at the top left (or a small mark and the brand name). Returns the y below it. */
    private static function logo($im, array $c, int $x, int $y, bool $dark, int $maxW = 300): int
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $logo = self::load($c['brand']['logo_path'] ?? null);
        if ($logo) {
            $lw = imagesx($logo);
            $lh = imagesy($logo);
            $r = min($u($maxW) / $lw, $u(82) / $lh);
            if ($dark) {
                self::roundRect($im, $x - $u(14), $y - $u(12), $x + (int) ($lw * $r) + $u(14), $y + (int) ($lh * $r) + $u(12), $u(12), self::col($im, $pal['white']));
            }
            [, $h] = self::placeLogo($im, $logo, $x, $y, $u($maxW), $u(82));
            imagedestroy($logo);
            return $y + $h + ($dark ? $u(12) : 0);
        }
        // A small two-colour square and the name, like a wordmark.
        $m = $u(46);
        imagefilledrectangle($im, $x, $y, $x + $m, $y + $m, self::col($im, $dark ? $pal['white'] : $pal['deep']));
        imagefilledpolygon($im, [$x + $m, $y, $x + $m, $y + $m, $x, $y + $m], self::col($im, $pal['a']));
        $nf = self::font('Poppins-Bold');
        [$ns, $nl] = self::fit((string) $c['brand']['name'], $nf, $u(26), $u(18), $u($maxW) - $m - $u(16), 2);
        $bh = self::blockH(count($nl), $ns, 1.05);
        self::lines($im, $nl, $nf, $ns, $x + $m + $u(16), $y + (int) (($m - $bh) / 2), self::col($im, $dark ? $pal['white'] : $pal['ink']), 1.05);
        return $y + max($m, $bh);
    }

    /** Slim brand-colour bar with phone, email and website in one row. */
    private static function contactBar($im, array $c, int $top): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $b = $c['brand'];
        imagefilledrectangle($im, 0, $top, $S, $S, self::col($im, $pal['deep']));
        $items = [];
        if (trim((string) ($b['phone'] ?? '')) !== '') {
            $items[] = ['phone', trim((string) $b['phone'])];
        }
        if (trim((string) ($b['email'] ?? '')) !== '') {
            $items[] = ['mail', trim((string) $b['email'])];
        }
        if (($site = self::site($b['website'] ?? '')) !== '') {
            $items[] = ['web', $site];
        }
        if (!$items) {
            $items[] = ['', (string) $b['name']];
        }
        $f = self::font('Poppins-Medium');
        $pad = $u(48);
        $avail = $S - 2 * $pad;
        $icon = $u(26);
        $gap = $u(44);
        for ($size = $u(21); $size > $u(13); $size -= 2) {
            $total = 0;
            foreach ($items as [$k, $t]) {
                $total += ($k !== '' ? $icon + $u(12) : 0) + self::textW($t, $f, $size);
            }
            $total += $gap * (count($items) - 1);
            if ($total <= $avail) {
                break;
            }
        }
        $space = count($items) > 1 ? (int) (($avail - $total + $gap * (count($items) - 1)) / (count($items) - 1)) : 0;
        $x = count($items) > 1 ? $pad : (int) (($S - $total) / 2);
        $mid = $top + (int) (($S - $top) / 2);
        $white = self::col($im, $pal['white']);
        foreach ($items as [$k, $t]) {
            if ($k !== '') {
                self::icon($im, $k, $x + (int) ($icon / 2), $mid, $k === 'phone' ? $u(28) : $icon, $white);
                $x += $icon + $u(12);
            }
            imagettftext($im, $size, 0, $x, $mid + (int) ($size * 0.5), $white, $f, $t);
            $x += self::textW($t, $f, $size) + $space;
        }
    }

    /** Copies the photo (or brand artwork when there is none) into a shape given row by row. */
    private static function photoShape($im, array $c, int $bx, int $by, int $bw, int $bh, callable $span): void
    {
        $src = $c['photo'] ? self::cover($c['photo'], $bw, $bh) : self::artwork($c, $bw, $bh);
        for ($y = max(0, $by); $y < min(self::S, $by + $bh); $y++) {
            $sp = $span($y);
            if (!$sp) {
                continue;
            }
            $x0 = max($bx, (int) floor($sp[0]));
            $x1 = min($bx + $bw, (int) ceil($sp[1]), self::S);
            if ($x1 > $x0) {
                imagecopy($im, $src, $x0, $y, $x0 - $bx, $y - $by, $x1 - $x0, 1);
            }
        }
        imagedestroy($src);
    }

    private static function cover($photo, int $w, int $h)
    {
        $pw = imagesx($photo);
        $ph = imagesy($photo);
        $scale = max($w / $pw, $h / $ph);
        $sw = (int) round($w / $scale);
        $sh = (int) round($h / $scale);
        $tmp = imagecreatetruecolor($w, $h);
        imagecopyresampled($tmp, $photo, 0, 0, (int) (($pw - $sw) / 2), (int) (($ph - $sh) / 3), $w, $h, $sw, $sh);
        return $tmp;
    }

    /** Brand artwork used in place of a photo: soft brand gradient, rings and the logo. */
    private static function artwork(array $c, int $w, int $h)
    {
        $pal = $c['pal'];
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, true);
        for ($y = 0; $y < $h; $y += 2) {
            imagefilledrectangle($im, 0, $y, $w, $y + 1, self::col($im, self::mix(self::mix($pal['a'], [255, 255, 255], 0.55), $pal['deep'], 0.75 * $y / $h)));
        }
        $cx = (int) ($w * 0.58);
        $cy = (int) ($h * 0.5);
        foreach ([1.25, 0.95, 0.68] as $i => $k) {
            imagefilledellipse($im, $cx, $cy, (int) ($h * $k), (int) ($h * $k), self::col($im, $pal['white'], 108 - $i * 6));
        }
        $d = (int) min($w * 0.5, $h * 0.42);
        imagefilledellipse($im, $cx, $cy, $d, $d, self::col($im, $pal['white']));
        $logo = self::load($c['brand']['logo_path'] ?? null);
        if ($logo) {
            self::placeLogo($im, $logo, $cx, $cy - (int) ($d * 0.2), (int) ($d * 0.72), (int) ($d * 0.4), 'center');
            imagedestroy($logo);
        } else {
            $f = self::font('Poppins-ExtraBold');
            $words = preg_split('/\s+/', trim((string) $c['brand']['name'])) ?: ['A'];
            $ini = mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(array_filter($words, fn($w) => ctype_alpha(mb_substr($w, 0, 1))), 0, 2)))) ?: 'A';
            $sz = (int) ($d * 0.3);
            $b = imagettfbbox($sz, 0, $f, $ini);
            imagettftext($im, $sz, 0, $cx - (int) (($b[2] - $b[0]) / 2) - $b[0], $cy + (int) (($b[1] - $b[7]) / 2) - $b[1], self::col($im, $pal['deep']), $f, $ini);
        }
        return $im;
    }

    private static function circleSpan(int $cx, int $cy, int $r): callable
    {
        return function (int $y) use ($cx, $cy, $r): ?array {
            $dy = $y - $cy;
            if (abs($dy) >= $r) {
                return null;
            }
            $h = sqrt($r * $r - $dy * $dy);
            return [$cx - $h, $cx + $h];
        };
    }

    /** Words of the headline to colour with the accent: the given phrase, else the second sentence. */
    private static function accentFlags(array $words, string $accent): array
    {
        $norm = fn($w) => preg_replace('/[^\p{L}\p{N}%£]+/u', '', mb_strtolower($w));
        $flags = array_fill(0, count($words), false);
        $acc = array_values(array_filter(array_map($norm, preg_split('/\s+/u', $accent) ?: [])));
        if ($acc) {
            $n = count($acc);
            for ($i = 0; $i + $n <= count($words); $i++) {
                $ok = true;
                for ($j = 0; $j < $n; $j++) {
                    if ($norm($words[$i + $j]) !== $acc[$j]) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    for ($j = 0; $j < $n; $j++) {
                        $flags[$i + $j] = true;
                    }
                    return $flags;
                }
            }
        }
        // "Smart Accounting. Stronger Business." colours the second sentence.
        foreach ($words as $i => $w) {
            if ($i < count($words) - 1 && preg_match('/[.!?]$/', $w)) {
                for ($j = $i + 1; $j < count($words); $j++) {
                    $flags[$j] = true;
                }
                break;
            }
        }
        return $flags;
    }

    /** Headline in two colours. Returns [size, lines] where each line is a list of [word, accent]. */
    private static function richFit(string $text, array $flags, string $font, int $max, int $min, int $width, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        for ($size = $max; ; $size -= 2) {
            $lines = [];
            $cur = [];
            foreach ($words as $i => $w) {
                $try = implode(' ', array_column(array_merge($cur, [[$w, 0]]), 0));
                if ($cur && self::textW($try, $font, $size) > $width) {
                    $lines[] = $cur;
                    $cur = [];
                }
                $cur[] = [$w, $flags[$i] ?? false];
            }
            if ($cur) {
                $lines[] = $cur;
            }
            $wide = false;
            foreach ($lines as $l) {
                if (self::textW(implode(' ', array_column($l, 0)), $font, $size) > $width) {
                    $wide = true;
                }
            }
            if ((count($lines) <= $maxLines && !$wide) || $size <= $min) {
                if (count($lines) > $maxLines) {
                    $lines = array_slice($lines, 0, $maxLines);
                    $last = count($lines) - 1;
                    $lines[$last][count($lines[$last]) - 1][0] = rtrim($lines[$last][count($lines[$last]) - 1][0], ' ,.;:') . '…';
                }
                return [$size, $lines];
            }
        }
    }

    /**
     * The text column every template shares: headline (two colours), supporting line, ticked points,
     * and the button. Shrinks to fit between $top and $bottom; never draws outside the column.
     */
    private static function column($im, array $c, int $x, int $top, int $w, int $bottom, array $o = []): void
    {
        $u = fn($v) => self::u($v);
        $pal = $c['pal'];
        $dark = !empty($o['dark']);
        $ink = self::col($im, $dark ? $pal['white'] : $pal['ink']);
        $accentCol = self::col($im, $dark ? $pal['aLight'] : $pal['aDark']);
        $btn = $pal['btn'];
        $hf = self::font('Poppins-ExtraBold');
        $sf = self::font('Poppins-SemiBold');
        $bf = self::font('Poppins-Medium');
        $words = preg_split('/\s+/u', trim($c['headline'])) ?: [];
        $flags = self::accentFlags($words, $c['accent']);
        $points = array_slice($c['points'], 0, $o['maxPoints'] ?? 3);
        $sub = $c['sub'];
        $iconRow = !empty($o['iconRow']) && $points;
        $avail = $bottom - $top;
        $hMax = $o['max'] ?? 84;
        for ($m = $hMax; ; $m -= 4) {
            [$hs, $hl] = self::richFit($c['headline'], $flags, $hf, $u($m), $u(min($m, 40)), $w, $o['lines'] ?? 4);
            $hH = self::blockH(count($hl), $hs, 1.02);
            $ss = max($u(22), min($u(32), (int) ($hs * 0.4)));
            [$ss, $sl] = $sub !== '' ? self::fit($sub, $sf, $ss, $u(20), !empty($o['pill']) ? $w - $u(48) : $w, 2) : [0, []];
            $sH = $sl ? self::blockH(count($sl), $ss, 1.25) + (!empty($o['pill']) ? $u(36) : 0) + $u(22) : 0;
            $pH = $points ? ($iconRow ? $u(150) : count($points) * $u(48)) + $u(30) : 0;
            $cH = $u(66) + $u(34);
            $total = $hH + $sH + $pH + $cH;
            if ($total <= $avail || $m <= 44) {
                break;
            }
        }
        while ($total > $avail && $points) { // still too tall: fewer points
            array_pop($points);
            $pH = $points ? ($iconRow ? $u(150) : count($points) * $u(48)) + $u(30) : 0;
            $total = $hH + $sH + $pH + $cH;
        }
        $y = $top + max(0, (int) (($avail - $total) / ($o['valign'] ?? 2)));
        // Headline, word by word so some words take the accent colour.
        $space = self::textW('a a', $hf, $hs) - self::textW('aa', $hf, $hs);
        $ly = $y + (int) round($hs * 0.98);
        foreach ($hl as $line) {
            $lx = $x;
            foreach ($line as [$word, $acc]) {
                imagettftext($im, $hs, 0, $lx, $ly, $acc ? $accentCol : $ink, $hf, $word);
                $lx += self::textW($word, $hf, $hs) + $space;
            }
            $ly += self::step($hs, 1.02);
        }
        $y += $hH + $u(22);
        // Supporting line, plain or in a pill.
        if ($sl) {
            if (!empty($o['pill'])) {
                $pw = 0;
                foreach ($sl as $l) {
                    $pw = max($pw, self::textW($l, $sf, $ss));
                }
                self::roundRect($im, $x, $y, $x + $pw + $u(48), $y + self::blockH(count($sl), $ss, 1.25) + $u(36), $u(16), self::col($im, $btn));
                self::lines($im, $sl, $sf, $ss, $x + $u(24), $y + $u(18), self::col($im, $pal['white']), 1.25);
            } else {
                self::lines($im, $sl, $sf, $ss, $x, $y, $dark ? self::col($im, self::mix($pal['white'], $pal['tint'], 0.4)) : self::col($im, self::mix($pal['ink'], [40, 40, 40], 0.3)), 1.25);
            }
            $y += $sH;
        }
        // Points: ticks in a list, or icons in a row.
        if ($points) {
            if ($iconRow) {
                $colW = (int) (min($w + $u(160), $u(660)) / count($points));
                foreach ($points as $i => $pt) {
                    $cx = $x + $colW * $i + (int) ($colW / 2);
                    imagefilledellipse($im, $cx, $y + $u(34), $u(68), $u(68), self::col($im, $pal['deep']));
                    self::icon($im, 'check', $cx, $y + $u(34), $u(32), self::col($im, $pal['white']));
                    [$ls, $ll] = self::fit($pt, $sf, $u(20), $u(15), $colW - $u(16), 2);
                    self::lines($im, $ll, $sf, $ls, $x + $colW * $i, $y + $u(80), $ink, 1.1, 'center', $colW);
                    if ($i > 0) {
                        imagefilledrectangle($im, $x + $colW * $i, $y + $u(8), $x + $colW * $i + $u(1), $y + $u(120), self::col($im, $pal['ink'], 105));
                    }
                }
            } else {
                $fs = $u(24);
                foreach ($points as $pt) {
                    while (self::textW($pt, $bf, $fs) > $w - $u(50) && $fs > $u(17)) {
                        $fs -= 2;
                    }
                }
                foreach ($points as $pt) {
                    $cy = $y + $u(20);
                    imagefilledellipse($im, $x + $u(15), $cy, $u(30), $u(30), self::col($im, $btn));
                    self::icon($im, 'check', $x + $u(15), $cy, $u(17), self::col($im, $pal['white']));
                    $t = $pt;
                    while (self::textW($t, $bf, $fs) > $w - $u(50) && mb_strlen($t) > 4) {
                        $t = mb_substr($t, 0, -2) . '…';
                    }
                    imagettftext($im, $fs, 0, $x + $u(46), $cy + (int) ($fs * 0.5), $ink, $bf, $t);
                    $y += $u(48);
                }
            }
            $y += ($iconRow ? $u(150) : 0) + $u(30);
        }
        // Button.
        $y += $u(4);
        $tf = self::font('Poppins-SemiBold');
        $ts = $u(24);
        $label = $c['cta'];
        while (self::textW($label, $tf, $ts) + $u(100) > $w && $ts > $u(17)) {
            $ts -= 2;
        }
        $bw = self::textW($label, $tf, $ts) + $u(100);
        self::roundRect($im, $x, $y, $x + $bw, $y + $u(62), $u(31), self::col($im, $btn));
        $white = self::col($im, $pal['white']);
        imagettftext($im, $ts, 0, $x + $u(30), $y + $u(31) + (int) ($ts * 0.5), $white, $tf, $label);
        $af = self::font('Icons');
        $as = $u(20);
        $ab = imagettfbbox($as, 0, $af, "\u{279C}");
        imagettftext($im, $as, 0, $x + $bw - $u(30) - ($ab[2] - $ab[0]), $y + $u(31) + (int) (($ab[1] - $ab[7]) / 2) - $ab[1], $white, $af, "\u{279C}");
    }

    /* ---------- the ten templates ---------- */

    private const BAR = 1004; // contact bar starts here (1080 units)

    /** 1. Photo on the right behind a big curve, accent edge, brand stripes in the corner. */
    private static function tSmart($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        [$cx, $cy, $r] = [$u(1380), $u(470), $u(800)];
        imagefilledellipse($im, $cx - $u(26), $cy + $u(8), 2 * $r, 2 * $r, self::col($im, $pal['a']));
        self::photoShape($im, $c, $u(560), 0, $S - $u(560), $bar, self::circleSpan($cx, $cy, $r));
        imagefilledpolygon($im, [$u(820), 0, $S, 0, $S, $u(250)], self::col($im, $pal['deep']));
        imagefilledpolygon($im, [$u(740), 0, $u(790), 0, $S, $u(300), $S, $u(345)], self::col($im, $pal['a']));
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(450), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 2. Dark brand colour, photo on a slant to the right, supporting line in a highlighted pill. */
    private static function tDeadline($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::gradient($im, 0, 0, $S, $bar, $pal['deep'], self::mix($pal['deep'], [4, 10, 24], 0.45));
        $edge = fn(int $y) => $u(600) + (int) ($y * 0.16);
        self::photoShape($im, $c, $u(560), 0, $S - $u(560), $bar, fn(int $y) => [$edge($y), $S]);
        // Soft fade from the dark colour into the photo.
        for ($i = 0; $i < 24; $i++) {
            $x0 = $u(600) + $i * $u(9);
            imagefilledpolygon($im, [$x0, 0, $x0 + $u(9), 0, $x0 + $u(9) + (int) ($bar * 0.16), $bar, $x0 + (int) ($bar * 0.16), $bar], self::col($im, $pal['deep'], min(127, 20 + $i * 5)));
        }
        imagefilledpolygon($im, [$u(590), 0, $u(600), 0, $u(600) + (int) ($bar * 0.16), $bar, $u(590) + (int) ($bar * 0.16), $bar], self::col($im, $pal['a']));
        imagefilledpolygon($im, [0, 0, $u(260), 0, 0, $u(150)], self::col($im, $pal['white'], 120));
        $top = self::logo($im, $c, $u(60), $u(52), true) + $u(40);
        self::column($im, $c, $u(60), $top, $u(510), $bar - $u(36), ['dark' => true, 'pill' => true]);
        self::contactBar($im, $c, $bar);
        imagefilledrectangle($im, 0, $bar, $S, $bar + $u(3), self::col($im, $pal['a']));
    }

    /** 3. Round photo in the top-right corner with an accent crescent, points as an icon row. */
    private static function tAdvisory($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        [$cx, $cy, $r] = [$u(1050), $u(250), $u(420)];
        imagefilledellipse($im, $cx - $u(26), $cy + $u(26), 2 * $r + $u(10), 2 * $r + $u(10), self::col($im, $pal['a']));
        imagefilledellipse($im, $cx - $u(8), $cy + $u(8), 2 * $r + $u(10), 2 * $r + $u(10), self::col($im, $pal['white']));
        self::photoShape($im, $c, $cx - $r, 0, $S - $cx + $r, $cy + $r, self::circleSpan($cx, $cy, $r));
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(500), $bar - $u(36), ['iconRow' => true, 'valign' => 2.6]);
        self::contactBar($im, $c, $bar);
    }

    /** 4. Round photo on a large soft colour shape. */
    private static function tCloud($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        imagefilledellipse($im, $u(1020), $u(500), $u(900), $u(900), self::col($im, self::mix($pal['a'], [255, 255, 255], 0.8)));
        imagefilledellipse($im, $u(1110), $u(960), $u(560), $u(560), self::col($im, $pal['deep']));
        imagefilledrectangle($im, 0, $bar, $S, $S, self::col($im, $pal['deep']));
        [$cx, $cy, $r] = [$u(830), $u(520), $u(240)];
        imagefilledellipse($im, $cx, $cy, 2 * $r + $u(24), 2 * $r + $u(24), self::col($im, $pal['white']));
        self::photoShape($im, $c, $cx - $r, $cy - $r, 2 * $r, 2 * $r, self::circleSpan($cx, $cy, $r));
        imagefilledellipse($im, $u(560), $u(250), $u(18), $u(18), self::col($im, $pal['a']));
        imagefilledellipse($im, $u(600), $u(800), $u(12), $u(12), self::col($im, $pal['deep']));
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(490), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 5. Round photo with two colour rings behind it, dotted pattern. */
    private static function tTech($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        $dot = self::col($im, $pal['a'], 100);
        for ($y = $u(130); $y < $u(330); $y += $u(22)) {
            for ($x = $u(560); $x < $u(700); $x += $u(22)) {
                imagefilledellipse($im, $x, $y, $u(5), $u(5), $dot);
            }
        }
        [$cx, $cy, $r] = [$u(900), $u(520), $u(330)];
        imagefilledellipse($im, $cx + $u(30), $cy + $u(36), 2 * $r + $u(70), 2 * $r + $u(70), self::col($im, $pal['deep']));
        imagefilledellipse($im, $cx + $u(10), $cy + $u(18), 2 * $r + $u(36), 2 * $r + $u(36), self::col($im, $pal['a']));
        imagefilledellipse($im, $cx, $cy, 2 * $r + $u(10), 2 * $r + $u(10), self::col($im, $pal['white']));
        self::photoShape($im, $c, $cx - $r, $cy - $r, $S - $cx + $r, 2 * $r, self::circleSpan($cx, $cy, $r));
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(450), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 6. Tall photo on the right fading into white, accent and brand waves at the bottom. */
    private static function tTrust($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        self::photoShape($im, $c, $u(540), 0, $S - $u(540), $bar, fn(int $y) => [$u(540), $S]);
        $fadeW = $u(240);
        for ($i = 0; $i < $fadeW; $i += 2) {
            $t = $i / $fadeW;
            imagefilledrectangle($im, $u(540) + $i, 0, $u(540) + $i + 1, $bar, self::col($im, [255, 255, 255], (int) round(127 * (1 - (1 - $t) ** 2))));
        }
        $wave = function (int $base, int $amp, int $color) use ($im, $S, $bar, $u): void {
            $pts = [$u(420), $bar];
            for ($x = $u(420); $x <= $S; $x += $u(12)) {
                $t = ($x - $u(420)) / ($S - $u(420));
                $pts[] = $x;
                $pts[] = (int) ($bar - $base * $t - $amp * sin($t * M_PI));
            }
            $pts[] = $S;
            $pts[] = $bar;
            imagefilledpolygon($im, $pts, $color);
        };
        $wave($u(190), $u(30), self::col($im, $pal['a']));
        $wave($u(150), $u(30), self::col($im, $pal['deep']));
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(460), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 7. Photo on the right behind a sweeping arc with an accent edge, dotted detail. */
    private static function tYearend($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        [$cx, $cy, $r] = [$u(1460), $u(500), $u(780)];
        imagefilledellipse($im, $cx, $cy, 2 * $r + $u(36), 2 * $r + $u(36), self::col($im, $pal['a']));
        imagefilledellipse($im, $cx, $cy, 2 * $r + $u(12), 2 * $r + $u(12), self::col($im, $pal['white']));
        self::photoShape($im, $c, $u(660), 0, $S - $u(660), $bar, self::circleSpan($cx, $cy, $r));
        $dot = self::col($im, $pal['a'], 70);
        for ($y = $u(840); $y < $u(960); $y += $u(24)) {
            for ($x = $u(570); $x < $u(670); $x += $u(24)) {
                imagefilledellipse($im, $x, $y, $u(6), $u(6), $dot);
            }
        }
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(550), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 8. Framed photo with brand-colour corner shapes. */
    private static function tCorner($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        imagefilledpolygon($im, [$u(700), 0, $S, 0, $S, $u(330)], self::col($im, self::mix($pal['a'], [255, 255, 255], 0.75)));
        imagefilledpolygon($im, [$u(860), 0, $S, 0, $S, $u(180)], self::col($im, $pal['deep']));
        imagefilledpolygon($im, [$u(780), 0, $u(860), 0, $S, $u(180), $S, $u(250)], self::col($im, $pal['a']));
        imagefilledpolygon($im, [$u(760), $bar, $S, $bar, $S, $u(760)], self::col($im, self::mix($pal['a'], [255, 255, 255], 0.75)));
        imagefilledpolygon($im, [$u(900), $bar, $S, $bar, $S, $u(880)], self::col($im, $pal['deep']));
        [$x, $y, $w, $h] = [$u(650), $u(320), $u(380), $u(430)];
        self::roundRect($im, $x + $u(14), $y + $u(18), $x + $w + $u(14), $y + $h + $u(18), $u(34), self::col($im, $pal['ink'], 100));
        self::roundRect($im, $x - $u(10), $y - $u(10), $x + $w + $u(10), $y + $h + $u(10), $u(40), self::col($im, $pal['white']));
        $c2 = $c;
        if ($c['photo']) {
            self::photoBox($im, $c['photo'], $x, $y, $w, $h, $u(32));
        } else {
            $art = self::artwork($c, $w, $h);
            self::photoBox($im, $art, $x, $y, $w, $h, $u(32));
            imagedestroy($art);
        }
        $top = self::logo($im, $c2, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(550), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 9. Large round photo bleeding off the right edge, with arcs. */
    private static function tGrowth($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        [$cx, $cy, $r] = [$u(930), $u(560), $u(400)];
        imagefilledellipse($im, $cx - $u(4), $cy + $u(40), 2 * $r + $u(40), 2 * $r + $u(40), self::col($im, $pal['deep']));
        imagefilledellipse($im, $cx - $u(16), $cy + $u(14), 2 * $r + $u(20), 2 * $r + $u(20), self::col($im, $pal['a']));
        imagefilledellipse($im, $cx, $cy, 2 * $r + $u(6), 2 * $r + $u(6), self::col($im, $pal['white']));
        imagefilledrectangle($im, 0, $bar, $S, $S, self::col($im, $pal['deep']));
        self::photoShape($im, $c, $cx - $r, $cy - $r, $S - $cx + $r, min(2 * $r, $bar - $cy + $r), function (int $y) use ($cx, $cy, $r, $bar) {
            return $y >= $bar ? null : self::circleSpan($cx, $cy, $r)($y);
        });
        $top = self::logo($im, $c, $u(60), $u(52), false) + $u(40);
        self::column($im, $c, $u(60), $top, $u(440), $bar - $u(36));
        self::contactBar($im, $c, $bar);
    }

    /** 10. Photo across the top with a slanted edge, text below. */
    private static function tBanner($im, array $c): void
    {
        $u = fn($v) => self::u($v);
        $S = self::S;
        $pal = $c['pal'];
        $bar = $u(self::BAR);
        self::paper($im, $c);
        [$l, $r] = [$u(450), $u(380)]; // bottom edge height at the left and right
        $edge = fn(int $x) => $l + (int) (($r - $l) * $x / $S);
        imagefilledpolygon($im, [0, 0, $S, 0, $S, $r + $u(14), 0, $l + $u(14)], self::col($im, $pal['a']));
        self::photoShape($im, $c, 0, 0, $S, $l, function (int $y) use ($l, $r, $S) {
            if ($y <= $r) {
                return [0, $S];
            }
            return [0, ($l - $y) * $S / ($l - $r)];
        });
        self::logo($im, $c, $u(60), $u(48), true);
        self::column($im, $c, $u(60), $u(500), $S - $u(120), $bar - $u(36), ['lines' => 2, 'max' => 74, 'maxPoints' => 3, 'iconRow' => true, 'valign' => 3]);
        self::contactBar($im, $c, $bar);
    }

    /* ---------- uploads ---------- */

    public static function delete(?string $path): void
    {
        Media::delete($path);
    }

    /**
     * Saves an uploaded logo or photo after checking it is a real image, re-encoding it
     * (which strips anything hidden inside) and capping its size. Kept in the database. Returns its path.
     */
    public static function storeUpload(array $file, int $brandId, string $kind): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('The upload did not arrive. Try again.');
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            throw new \RuntimeException('Images must be under 10 MB.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new \RuntimeException('Upload a PNG, JPG or WebP image.');
        }
        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            throw new \RuntimeException('That image could not be read.');
        }
        if (!imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }
        $max = $kind === 'logo' ? 1000 : 1400;
        $w = imagesx($src);
        $h = imagesy($src);
        $r = min(1, $max / max($w, $h));
        $nw = max(1, (int) ($w * $r));
        $nh = max(1, (int) ($h * $r));
        $dst = imagecreatetruecolor($nw, $nh);
        if ($kind === 'logo') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        ob_start();
        $kind === 'logo' ? imagepng($dst, null, 6) : imagejpeg($dst, null, 86);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);
        if ($bytes === '') {
            throw new \RuntimeException('That image could not be saved.');
        }
        return Media::put($bytes, $kind === 'logo' ? 'image/png' : 'image/jpeg', $kind, $brandId);
    }
}
