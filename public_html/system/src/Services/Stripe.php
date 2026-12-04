<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\Env;
use App\Core\Http;
use App\Core\Settings;

/** Small Stripe REST client (no SDK needed). */
final class Stripe
{
    public static function secretKey(): string
    {
        return Crypt::decrypt(Settings::get('stripe_secret_key'));
    }

    public static function configured(): bool
    {
        return str_starts_with(self::secretKey(), 'sk_') || str_starts_with(self::secretKey(), 'rk_');
    }

    public static function mode(): string
    {
        return str_contains(self::secretKey(), '_live_') ? 'live' : 'test';
    }

    private static function base(): string
    {
        return rtrim(Env::get('STRIPE_API_BASE', 'https://api.stripe.com'), '/');
    }

    public static function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $key = self::secretKey();
        if ($key === '') {
            throw new StripeException('Add your Stripe secret key in Admin > Payments first.');
        }
        $url = self::base() . '/v1/' . ltrim($path, '/');
        $body = null;
        $params = self::clean($params);
        if ($method === 'GET' && $params) {
            $url .= '?' . http_build_query($params);
        } elseif ($method !== 'GET') {
            $body = http_build_query($params);
        }
        $headers = ['Authorization: Bearer ' . $key, 'Content-Type: application/x-www-form-urlencoded'];
        if ($idempotencyKey) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        $res = Http::request($method, $url, $headers, $body, 40);
        if ($res['status'] >= 400 || !is_array($res['json'])) {
            $msg = $res['json']['error']['message'] ?? ('Stripe returned HTTP ' . $res['status']);
            throw new StripeException($msg, $res['status'], (string) ($res['json']['error']['code'] ?? ''));
        }
        return $res['json'];
    }

    /** Convert booleans to strings Stripe understands and drop nulls. */
    private static function clean(array $params): array
    {
        $out = [];
        foreach ($params as $k => $v) {
            if ($v === null) {
                continue;
            }
            $out[$k] = is_array($v) ? self::clean($v) : (is_bool($v) ? ($v ? 'true' : 'false') : $v);
        }
        return $out;
    }

    /** Verify the Stripe-Signature header and return the decoded event. */
    public static function verifyWebhook(string $payload, string $header, string $secret, int $tolerance = 300): array
    {
        $ts = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $ts = (int) $v;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        if (!$ts || !$sigs) {
            throw new StripeException('Missing webhook signature.', 400);
        }
        if (abs(time() - $ts) > $tolerance) {
            throw new StripeException('Webhook timestamp is too old.', 400);
        }
        $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
        foreach ($sigs as $s) {
            if (hash_equals($expected, $s)) {
                $event = json_decode($payload, true);
                if (!is_array($event) || empty($event['id'])) {
                    throw new StripeException('Webhook body is not valid JSON.', 400);
                }
                return $event;
            }
        }
        throw new StripeException('Webhook signature does not match.', 400);
    }
}
