<?php
declare(strict_types=1);

namespace App\Services;

/** Sends a ready-built message through a customer's own SMTP server. */
final class Smtp
{
    public static function send(array $cfg, string $from, string $to, string $raw): void
    {
        $enc = strtolower((string) $cfg['enc']);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . (int) $cfg['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("Could not connect to the sending server {$cfg['host']}:{$cfg['port']} ($errstr).");
        }
        stream_set_timeout($fp, 30);
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 1024)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $c, array $ok, string $label = '') use ($fp, $read): string {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (!in_array((int) substr($r, 0, 3), $ok, true)) {
                throw new \RuntimeException('Sending server refused ' . ($label ?: strtok($c, ' ')) . ': ' . trim($r));
            }
            return $r;
        };
        try {
            $read();
            $cmd('EHLO ' . (parse_url((string) \App\Core\Config::get('app.url'), PHP_URL_HOST) ?: 'localhost'), [250]);
            if ($enc === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('Could not start a secure connection (STARTTLS).');
                }
                $cmd('EHLO localhost', [250]);
            }
            if (($cfg['oauth'] ?? '') !== '') {
                // Google and Microsoft: sign in with the OAuth access token (XOAUTH2).
                fwrite($fp, 'AUTH XOAUTH2 ' . base64_encode("user={$cfg['user']}\x01auth=Bearer {$cfg['oauth']}\x01\x01") . "\r\n");
                $r = $read();
                if ((int) substr($r, 0, 3) === 334) {
                    fwrite($fp, "\r\n");
                    $r = $read();
                }
                if ((int) substr($r, 0, 3) !== 235) {
                    throw new \RuntimeException('The sending server did not accept the sign-in (' . trim($r) . '). Open the mailbox settings and press "Sign in again". Work accounts may need "Authenticated SMTP" switched on by the IT admin.');
                }
            } elseif (($cfg['user'] ?? '') !== '') {
                $cmd('AUTH LOGIN', [334], 'login');
                $cmd(base64_encode($cfg['user']), [334], 'the username');
                $cmd(base64_encode($cfg['pass']), [235], 'the password');
            }
            $cmd('MAIL FROM:<' . $from . '>', [250], 'the sender address');
            $cmd('RCPT TO:<' . $to . '>', [250, 251], 'the recipient');
            $cmd('DATA', [354]);
            // Dot-stuffing: a line starting with "." must be doubled.
            $data = preg_replace('/^\./m', '..', Imap::crlf($raw));
            fwrite($fp, $data . "\r\n.\r\n");
            $r = $read();
            if ((int) substr($r, 0, 3) !== 250) {
                throw new \RuntimeException('Sending server rejected the message: ' . trim($r));
            }
            fwrite($fp, "QUIT\r\n");
        } finally {
            fclose($fp);
        }
    }
}
