<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sends HTML email through SMTP (recommended on 20i: use a mailbox you created in My20i),
 * PHP mail(), or writes it to storage/logs/mail.log when MAIL_DRIVER=log.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $html, ?string $replyTo = null): bool
    {
        $cfg = Config::get('mail');
        $driver = $cfg['driver'] ?? 'mail';
        try {
            return match ($driver) {
                'smtp' => self::smtp($cfg, $to, $subject, $html, $replyTo),
                'log' => self::log($to, $subject, $html),
                default => self::phpMail($cfg, $to, $subject, $html, $replyTo),
            };
        } catch (\Throwable $e) {
            Log::error("Mail to $to failed: " . $e->getMessage());
            return false;
        }
    }

    private static function headers(array $cfg, string $to, string $subject, ?string $replyTo, bool $withToSubject): array
    {
        $fromName = self::encodeHeader($cfg['from_name'] ?? 'British AI Agents');
        $h = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'From: ' . $fromName . ' <' . $cfg['from'] . '>',
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $cfg['from'])[1] ?? 'localhost') . '>',
        ];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $h[] = 'Reply-To: ' . $replyTo;
        }
        if ($withToSubject) {
            array_unshift($h, 'To: ' . $to, 'Subject: ' . self::encodeHeader($subject));
        }
        return $h;
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function phpMail(array $cfg, string $to, string $subject, string $html, ?string $replyTo): bool
    {
        $headers = implode("\r\n", self::headers($cfg, $to, $subject, $replyTo, false));
        return mail($to, self::encodeHeader($subject), chunk_split(base64_encode($html)), $headers, '-f' . $cfg['from']);
    }

    private static function log(string $to, string $subject, string $html): bool
    {
        @file_put_contents(BASE_PATH . '/storage/logs/mail.log', "---\n" . date('c') . "\nTo: $to\nSubject: $subject\n\n" . strip_tags($html) . "\n", FILE_APPEND);
        return true;
    }

    private static function smtp(array $cfg, string $to, string $subject, string $html, ?string $replyTo): bool
    {
        $enc = strtolower((string) $cfg['encryption']);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("SMTP connect failed: $errstr ($errno)");
        }
        stream_set_timeout($fp, 15);

        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $command, array $expect) use ($fp, $read): string {
            fwrite($fp, $command . "\r\n");
            $resp = $read();
            if (!in_array((int) substr($resp, 0, 3), $expect, true)) {
                $shown = str_starts_with($command, 'AUTH') || strlen($command) > 60 ? '[hidden]' : $command;
                throw new \RuntimeException("SMTP error after $shown: " . trim($resp));
            }
            return $resp;
        };

        $read();
        $hostname = parse_url((string) Config::get('app.url'), PHP_URL_HOST) ?: 'localhost';
        $cmd('EHLO ' . $hostname, [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('SMTP STARTTLS failed');
            }
            $cmd('EHLO ' . $hostname, [250]);
        }
        if (!empty($cfg['username'])) {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($cfg['username']), [334]);
            $cmd(base64_encode($cfg['password']), [235]);
        }
        $cmd('MAIL FROM:<' . $cfg['from'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $message = implode("\r\n", self::headers($cfg, $to, $subject, $replyTo, true)) . "\r\n\r\n" . chunk_split(base64_encode($html));
        fwrite($fp, $message . "\r\n.\r\n");
        $resp = $read();
        if ((int) substr($resp, 0, 3) !== 250) {
            throw new \RuntimeException('SMTP DATA rejected: ' . trim($resp));
        }
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return true;
    }
}
