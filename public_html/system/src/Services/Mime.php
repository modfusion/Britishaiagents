<?php
declare(strict_types=1);

namespace App\Services;

/** Reads raw emails (headers, multipart, encodings, charsets) and builds plain-text replies. */
final class Mime
{
    public static function parse(string $raw): array
    {
        [$head, $body] = self::split($raw);
        $h = self::headers($head);
        [$fromName, $fromEmail] = self::address($h['from'] ?? '');
        [, $toEmail] = self::address($h['to'] ?? '');
        [, $replyTo] = self::address($h['reply-to'] ?? '');
        $text = self::text($h, $body, 0);
        return [
            'subject' => self::decodeHeader($h['subject'] ?? ''),
            'from_name' => $fromName,
            'from_email' => $fromEmail,
            'reply_to' => $replyTo ?: $fromEmail,
            'to_email' => $toEmail,
            'message_id' => trim($h['message-id'] ?? ''),
            'references' => trim(($h['references'] ?? '') . ' ' . ($h['in-reply-to'] ?? '')),
            'date' => isset($h['date']) ? (strtotime(preg_replace('/\s*\(.*\)$/', '', $h['date'])) ?: null) : null,
            'auto' => self::isAutomated($h, $fromEmail),
            'text' => self::clean($text),
        ];
    }

    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        return $pos === false ? [$raw, ''] : [substr($raw, 0, $pos), substr($raw, $pos + 2)];
    }

    private static function headers(string $head): array
    {
        $head = preg_replace("/\n[ \t]+/", ' ', $head); // unfold
        $out = [];
        foreach (explode("\n", $head) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = explode(':', $line, 2);
            $k = strtolower(trim($k));
            if (!isset($out[$k])) {
                $out[$k] = trim($v);
            }
        }
        return $out;
    }

    public static function decodeHeader(string $v): string
    {
        if (!str_contains($v, '=?')) {
            return trim($v);
        }
        if (function_exists('iconv_mime_decode')) {
            $d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($d !== false) {
                return trim($d);
            }
        }
        return trim(mb_decode_mimeheader($v));
    }

    /** @return array{0:string,1:string} [name, email] */
    public static function address(string $v): array
    {
        $v = self::decodeHeader($v);
        if (preg_match('/^(.*)<([^>]+)>/', $v, $m)) {
            return [trim($m[1], " \"'"), strtolower(trim($m[2]))];
        }
        if (preg_match('/[^\s<>,;"]+@[^\s<>,;"]+/', $v, $m)) {
            return ['', strtolower($m[0])];
        }
        return ['', ''];
    }

    private static function params(string $v): array
    {
        $parts = explode(';', $v);
        $out = ['_' => strtolower(trim(array_shift($parts)))];
        foreach ($parts as $p) {
            if (str_contains($p, '=')) {
                [$k, $val] = explode('=', $p, 2);
                $out[strtolower(trim($k))] = trim(trim($val), '"');
            }
        }
        return $out;
    }

    private static function decodeBody(string $body, string $cte, string $charset): string
    {
        $cte = strtolower(trim($cte));
        if ($cte === 'base64') {
            $body = (string) base64_decode(preg_replace('/\s+/', '', $body));
        } elseif ($cte === 'quoted-printable') {
            $body = quoted_printable_decode($body);
        }
        $charset = strtoupper($charset ?: 'UTF-8');
        if (!in_array($charset, ['UTF-8', 'US-ASCII'], true)) {
            $conv = @mb_convert_encoding($body, 'UTF-8', $charset === 'WINDOWS-1252' ? 'Windows-1252' : $charset);
            if ($conv !== false) {
                $body = $conv;
            }
        }
        return mb_check_encoding($body, 'UTF-8') ? $body : mb_convert_encoding($body, 'UTF-8', 'ISO-8859-1');
    }

    /** Best plain text from a (possibly nested) MIME entity: prefer text/plain, else text/html. */
    private static function text(array $h, string $body, int $depth): string
    {
        $ct = self::params($h['content-type'] ?? 'text/plain');
        $type = $ct['_'];
        if (str_starts_with($type, 'multipart/') && !empty($ct['boundary']) && $depth < 6) {
            $parts = explode('--' . $ct['boundary'], $body);
            array_shift($parts);
            $plain = $html = '';
            foreach ($parts as $part) {
                if (str_starts_with($part, '--')) {
                    break;
                }
                [$ph, $pb] = self::split(ltrim($part, "\r\n"));
                $phh = self::headers($ph);
                $disp = strtolower($phh['content-disposition'] ?? '');
                if (str_starts_with($disp, 'attachment')) {
                    continue;
                }
                $pt = self::params($phh['content-type'] ?? 'text/plain')['_'];
                $t = self::text($phh, $pb, $depth + 1);
                if ($t === '') {
                    continue;
                }
                if ($pt === 'text/html') {
                    $html = $html ?: $t;
                } else {
                    $plain = $plain ?: $t;
                }
            }
            return $plain ?: $html;
        }
        if ($type === 'text/plain' || $type === 'text/html') {
            $decoded = self::decodeBody($body, $h['content-transfer-encoding'] ?? '7bit', $ct['charset'] ?? 'UTF-8');
            return $type === 'text/html' ? self::htmlToText($decoded) : $decoded;
        }
        return '';
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|div|tr|li|h[1-6])>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_replace("/[ \t]+/", ' ', $text);
    }

    /** Trim whitespace and the quoted history of earlier replies, to keep AI prompts short. */
    public static function clean(string $text): string
    {
        $text = str_replace("\r\n", "\n", $text);
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^On .{5,200}wrote:\s*$/i', trim($line)) || preg_match('/^-{2,}\s*Original Message\s*-{2,}/i', trim($line)) || preg_match('/^From: .+@/i', trim($line)) && count($lines) > 3) {
                break;
            }
            if (str_starts_with(ltrim($line), '>')) {
                continue;
            }
            $lines[] = rtrim($line);
        }
        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
        return mb_substr($text, 0, 12000);
    }

    private static function isAutomated(array $h, string $from): bool
    {
        if (isset($h['list-unsubscribe']) || isset($h['list-id'])) {
            return true;
        }
        $auto = strtolower($h['auto-submitted'] ?? 'no');
        if ($auto !== 'no' && $auto !== '') {
            return true;
        }
        $prec = strtolower($h['precedence'] ?? '');
        return in_array($prec, ['bulk', 'list', 'junk'], true) || (bool) preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster|notifications?)@/', $from);
    }

    /** Build a plain-text email (used for replies, drafts and chaser reminders). */
    public static function build(string $fromName, string $fromEmail, string $to, string $subject, string $text, string $inReplyTo = '', string $references = ''): array
    {
        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>';
        $enc = fn(string $s) => preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? $enc($fromName) . ' ' : '') . '<' . $fromEmail . '>',
            'To: ' . $to,
            'Subject: ' . $enc($subject),
            'Message-ID: ' . $messageId,
        ];
        if ($inReplyTo !== '') {
            $headers[] = 'In-Reply-To: ' . $inReplyTo;
            $headers[] = 'References: ' . trim($references . ' ' . $inReplyTo);
        }
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: quoted-printable';
        $raw = implode("\r\n", $headers) . "\r\n\r\n" . quoted_printable_encode(Imap::crlf($text));
        return [$raw, $messageId];
    }
}
