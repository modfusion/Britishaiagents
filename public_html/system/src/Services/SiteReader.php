<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

/**
 * Reads a company's own website (home page plus its contact and about pages) and picks out
 * published email addresses, phone numbers and social media pages. Web search results rarely
 * show the email on a contact page, so this finds far more than search alone.
 */
final class SiteReader
{
    private const MAX_BYTES = 1500000;

    /** @return array{emails: string[], phones: string[], socials: array<string,string>, pages: int} */
    public static function read(string $url): array
    {
        $out = ['emails' => [], 'phones' => [], 'socials' => [], 'pages' => 0, 'text' => ''];
        $home = self::fetch($url);
        if ($home === null) {
            return $out;
        }
        [$html, $finalUrl] = $home;
        $pages = [[$html, $finalUrl]];
        // Contact, about and similar pages on the same site.
        $host = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
        $seen = [rtrim($finalUrl, '/') => true];
        $candidates = [];
        if (preg_match_all('/<a\s[^>]*href=["\']([^"\'#]+)["\'][^>]*>(.*?)<\/a>/is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $a) {
                $text = strtolower(strip_tags($a[2]) . ' ' . $a[1]);
                if (preg_match('/contact|get-in-touch|get in touch|about|enquir|find-us|find us|team/', $text)) {
                    $abs = self::absolute($a[1], $finalUrl);
                    if ($abs && strtolower((string) parse_url($abs, PHP_URL_HOST)) === $host && !isset($seen[rtrim($abs, '/')])) {
                        $seen[rtrim($abs, '/')] = true;
                        $candidates[] = $abs;
                    }
                }
            }
        }
        // Common addresses, in case the menu is built with JavaScript.
        foreach (['/contact', '/contact-us', '/about'] as $p) {
            $abs = self::absolute($p, $finalUrl);
            if ($abs && !isset($seen[rtrim($abs, '/')])) {
                $seen[rtrim($abs, '/')] = true;
                $candidates[] = $abs;
            }
        }
        foreach (array_slice($candidates, 0, 4) as $u) {
            $page = self::fetch($u);
            if ($page) {
                $pages[] = $page;
            }
        }
        $out['pages'] = count($pages);
        $siteDomain = preg_replace('/^www\./', '', $host);
        foreach ($pages as [$h]) {
            foreach (self::emails($h) as $e) {
                $out['emails'][$e] = true;
            }
            foreach (self::phones($h) as $p) {
                $out['phones'][$p] = true;
            }
            foreach (self::socials($h) as $k => $v) {
                $out['socials'][$k] ??= $v;
            }
        }
        // Emails on the company's own domain first, then other addresses (such as a Gmail the owner uses).
        $emails = array_keys($out['emails']);
        usort($emails, function (string $a, string $b) use ($siteDomain): int {
            $rank = fn(string $e): int => (str_ends_with($e, '@' . $siteDomain) ? 0 : 2) + (preg_match('/^(info|hello|enquiries|contact|office|admin|sales|mail)@/', $e) ? 0 : 1);
            return $rank($a) <=> $rank($b);
        });
        $out['emails'] = $emails;
        $out['phones'] = array_keys($out['phones']);
        // Readable text of the pages, for a summary without a web search.
        $text = '';
        foreach ($pages as [$h]) {
            $t = (string) preg_replace('#<(script|style|noscript|svg|nav|footer)\b.*?</\1>#is', ' ', $h);
            $t = html_entity_decode(strip_tags((string) preg_replace('#<(br|p|div|li|h[1-6])\b#i', "\n<$1", $t)), ENT_QUOTES | ENT_HTML5);
            $text .= "\n" . preg_replace('/[ \t]+/', ' ', preg_replace('/\s*\n\s*/', "\n", $t));
        }
        $out['text'] = mb_substr(trim($text), 0, 7000);
        return $out;
    }

    private static function fetch(string $url): ?array
    {
        if (!preg_match('#^https?://#i', $url) || !self::publicHost((string) parse_url($url, PHP_URL_HOST))) {
            return null;
        }
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; BritishAIAgents-Scout/1.0; +https://britishaiagents.com)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: en-GB,en;q=0.8'],
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body): int {
                $body .= $chunk;
                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);
        if ($code < 200 || $code >= 400 || $body === '' || ($type !== '' && !str_contains($type, 'html'))) {
            return null;
        }
        return [$body, $final ?: $url];
    }

    /** Never read addresses inside private networks (the website address comes from search results). */
    private static function publicHost(string $host): bool
    {
        if ($host === '') {
            return false;
        }
        if (Env::get('SITE_READER_ALLOW_LOCAL') === '1') {
            return true;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    private static function absolute(string $href, string $base): ?string
    {
        $href = trim(html_entity_decode($href));
        if (preg_match('#^(mailto|tel|javascript|data):#i', $href)) {
            return null;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $b = parse_url($base);
        if (!isset($b['scheme'], $b['host'])) {
            return null;
        }
        $root = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($href, '//')) {
            return $b['scheme'] . ':' . $href;
        }
        if (str_starts_with($href, '/')) {
            return $root . $href;
        }
        $dir = isset($b['path']) ? preg_replace('#/[^/]*$#', '/', $b['path']) : '/';
        return $root . $dir . $href;
    }

    public static function emails(string $html): array
    {
        $found = [];
        // Cloudflare hides emails as data-cfemail="..."; decode them.
        if (preg_match_all('/data-cfemail=["\']([0-9a-f]+)["\']/i', $html, $m)) {
            foreach ($m[1] as $hex) {
                $key = hexdec(substr($hex, 0, 2));
                $e = '';
                for ($i = 2; $i < strlen($hex); $i += 2) {
                    $e .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
                }
                $found[] = $e;
            }
        }
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5);
        $text = str_ireplace(['%40', '&#64;'], '@', $text);
        // "name [at] domain [dot] co [dot] uk" and similar.
        $text = (string) preg_replace('/\s*[\[\(\{]\s*at\s*[\]\)\}]\s*/i', '@', $text);
        $text = (string) preg_replace('/\s*[\[\(\{]\s*dot\s*[\]\)\}]\s*/i', '.', $text);
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m)) {
            $found = array_merge($found, $m[0]);
        }
        $out = [];
        foreach ($found as $e) {
            $e = strtolower(trim($e, " .,;:<>\"'"));
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)
                || preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/', $e)
                || preg_match('/@(example\.|sentry|wixpress|domain\.|email\.com$|yoursite|yourdomain)/', $e)
                || preg_match('/^(no-?reply|do-?not-?reply|postmaster|abuse|webmaster)@/', $e)) {
                continue;
            }
            $out[$e] = true;
        }
        return array_slice(array_keys($out), 0, 5);
    }

    public static function phones(string $html): array
    {
        $out = [];
        if (preg_match_all('/href=["\']tel:([^"\']+)["\']/i', $html, $m)) {
            foreach ($m[1] as $p) {
                $p = trim(rawurldecode($p));
                if (strlen(preg_replace('/\D/', '', $p)) >= 10) {
                    $out[$p] = true;
                }
            }
        }
        if (!$out) {
            $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html));
            if (preg_match_all('/(?<![\d+])(?:\+44\s?\(?0?\)?\s?|0)(?:\d\s?){9,10}(?!\d)/', $text, $m)) {
                foreach ($m[0] as $p) {
                    $out[trim($p)] = true;
                }
            }
        }
        return array_slice(array_keys($out), 0, 3);
    }

    public static function socials(string $html): array
    {
        $out = [];
        $patterns = [
            'linkedin' => '#https?://(?:[a-z]{2,3}\.)?linkedin\.com/(?:company|in|school)/[A-Za-z0-9_\-%.]+#i',
            'facebook' => '#https?://(?:www\.|m\.)?facebook\.com/(?!sharer|share|dialog|plugins|tr\?|login)[A-Za-z0-9_.\-/]+#i',
            'instagram' => '#https?://(?:www\.)?instagram\.com/(?!p/|explore|accounts)[A-Za-z0-9_.]+#i',
            'x' => '#https?://(?:www\.)?(?:twitter|x)\.com/(?!intent|share|home|i/)[A-Za-z0-9_]+#i',
        ];
        foreach ($patterns as $k => $re) {
            if (preg_match($re, $html, $m)) {
                $out[$k] = rtrim($m[0], '/');
            }
        }
        return $out;
    }
}
