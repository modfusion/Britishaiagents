<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\Http;
use App\Core\Settings;

/** WhatsApp through Meta's own Cloud API, for customers who already have a WhatsApp Business number with Meta. */
final class WhatsAppMeta
{
    private const VERSION = 'v21.0';

    private static function graph(): string
    {
        return rtrim(Settings::get('meta_graph_base', 'https://graph.facebook.com'), '/') . '/' . self::VERSION;
    }

    /** The token Meta must echo back when you add the webhook address in the Meta app. */
    public static function verifyToken(): string
    {
        $t = Settings::get('wa_verify_token');
        if ($t === '') {
            $t = bin2hex(random_bytes(12));
            Settings::set('wa_verify_token', $t);
        }
        return $t;
    }

    /** Meta signs each webhook with the app secret (X-Hub-Signature-256). */
    public static function validSignature(string $payload): bool
    {
        $secret = Crypt::decrypt(Settings::get('meta_app_secret'));
        $sig = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        return $secret !== '' && $sig !== '' && hash_equals('sha256=' . hash_hmac('sha256', $payload, $secret), $sig);
    }

    public static function send(array $line, string $to, string $text): string
    {
        $token = Crypt::decrypt((string) $line['meta_token']);
        if ($token === '' || (string) $line['meta_phone_id'] === '') {
            throw new \RuntimeException('This WhatsApp number is not fully connected to Meta yet.');
        }
        $res = Http::request('POST', self::graph() . '/' . rawurlencode((string) $line['meta_phone_id']) . '/messages', ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], json_encode([
            'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000), 'preview_url' => false],
        ]), 30);
        if ($res['status'] >= 400) {
            $err = is_array($res['json']) ? (string) ($res['json']['error']['message'] ?? '') : '';
            if (str_contains($err, '24 hours') || str_contains($err, 're-engagement')) {
                $err = 'WhatsApp only allows replies within 24 hours of the customer\'s last message.';
            }
            throw new \RuntimeException('WhatsApp: ' . ($err !== '' ? $err : 'HTTP ' . $res['status']));
        }
        return (string) ($res['json']['messages'][0]['id'] ?? '');
    }

    /** Download a photo or document a customer sent. */
    public static function media(array $line, string $mediaId): array
    {
        $token = Crypt::decrypt((string) $line['meta_token']);
        $meta = Http::request('GET', self::graph() . '/' . rawurlencode($mediaId), ['Authorization: Bearer ' . $token], null, 30);
        $url = is_array($meta['json']) ? (string) ($meta['json']['url'] ?? '') : '';
        if ($url === '') {
            return ['status' => 404, 'body' => '', 'type' => ''];
        }
        $res = Http::request('GET', $url, ['Authorization: Bearer ' . $token], null, 60);
        return ['status' => $res['status'], 'body' => $res['body'], 'type' => (string) ($meta['json']['mime_type'] ?? ($res['headers']['content-type'] ?? 'application/octet-stream'))];
    }
}
