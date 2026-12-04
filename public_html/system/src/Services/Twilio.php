<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\Http;
use App\Core\Settings;

/**
 * Twilio: phone numbers, calls and WhatsApp for Grace, Max and Brian.
 * One Twilio account for the whole platform (Admin > Integrations); numbers are assigned to customers in Admin > Phone numbers.
 */
final class Twilio
{
    public const VOICES = [
        'Polly.Amy-Neural' => 'Amy (British, female)',
        'Polly.Emma-Neural' => 'Emma (British, female)',
        'Polly.Brian-Neural' => 'Brian (British, male)',
        'Polly.Arthur-Neural' => 'Arthur (British, male)',
    ];

    public static function sid(): string
    {
        return trim(Settings::get('twilio_sid'));
    }

    private static function token(): string
    {
        return Crypt::decrypt(Settings::get('twilio_token'));
    }

    public static function configured(): bool
    {
        return self::sid() !== '' && self::token() !== '';
    }

    private static function base(): string
    {
        return rtrim(Settings::get('twilio_api_base', 'https://api.twilio.com'), '/') ?: 'https://api.twilio.com';
    }

    /** @return array{status:int, json:mixed} */
    private static function api(string $method, string $path, array $params = []): array
    {
        if (!self::configured()) {
            throw new \RuntimeException('Twilio is not connected yet. Add the Account SID and Auth Token in Admin > Integrations.');
        }
        $url = self::base() . '/2010-04-01/Accounts/' . rawurlencode(self::sid()) . $path;
        $body = null;
        if ($method === 'GET' && $params) {
            $url .= '?' . http_build_query($params);
        } elseif ($params) {
            $body = http_build_query($params);
        }
        $res = Http::request($method, $url, ['Authorization: Basic ' . base64_encode(self::sid() . ':' . self::token()), 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], $body, 30);
        if ($res['status'] >= 400) {
            $msg = is_array($res['json']) ? (string) ($res['json']['message'] ?? '') : '';
            throw new \RuntimeException('Twilio: ' . ($msg !== '' ? $msg : 'HTTP ' . $res['status']));
        }
        return $res;
    }

    /**
     * Check a webhook really came from Twilio: HMAC-SHA1 of the full address plus the sorted POST fields.
     * https://www.twilio.com/docs/usage/security#validating-requests
     */
    public static function validRequest(): bool
    {
        $token = self::token();
        $sig = (string) ($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '');
        if ($token === '' || $sig === '') {
            return false;
        }
        $params = $_POST;
        ksort($params, SORT_STRING);
        $data = '';
        foreach ($params as $k => $v) {
            $data .= $k . (is_array($v) ? implode('', $v) : $v);
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        foreach (array_unique([url($uri), self::requestUrl()]) as $u) {
            if (hash_equals(base64_encode(hash_hmac('sha1', $u . $data, $token, true)), $sig)) {
                return true;
            }
        }
        return false;
    }

    private static function requestUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/');
    }

    /** Start an outbound call. Returns the call SID. */
    public static function call(string $from, string $to, string $answerUrl, string $statusUrl): string
    {
        $r = self::api('POST', '/Calls.json', [
            'From' => $from, 'To' => $to, 'Url' => $answerUrl, 'Method' => 'POST',
            'StatusCallback' => $statusUrl, 'StatusCallbackMethod' => 'POST',
            'MachineDetection' => 'Enable', 'Timeout' => 25,
        ]);
        return (string) ($r['json']['sid'] ?? '');
    }

    /** Send an SMS or a WhatsApp message (prefix numbers with "whatsapp:"). Returns the message SID. */
    public static function message(string $from, string $to, string $body): string
    {
        $r = self::api('POST', '/Messages.json', ['From' => $from, 'To' => $to, 'Body' => mb_substr($body, 0, 1500)]);
        return (string) ($r['json']['sid'] ?? '');
    }

    /** Numbers on the Twilio account. @return list<array{sid:string, number:string, name:string, voice_url:string}> */
    public static function numbers(): array
    {
        $r = self::api('GET', '/IncomingPhoneNumbers.json', ['PageSize' => 200]);
        $out = [];
        foreach ((array) ($r['json']['incoming_phone_numbers'] ?? []) as $n) {
            $out[] = ['sid' => (string) $n['sid'], 'number' => (string) $n['phone_number'], 'name' => (string) ($n['friendly_name'] ?? ''), 'voice_url' => (string) ($n['voice_url'] ?? ''), 'sms_url' => (string) ($n['sms_url'] ?? '')];
        }
        return $out;
    }

    /** Point a number's calls and texts at this website. */
    public static function pointNumber(string $numberSid): void
    {
        self::api('POST', '/IncomingPhoneNumbers/' . rawurlencode($numberSid) . '.json', [
            'VoiceUrl' => url('/voice/inbound'), 'VoiceMethod' => 'POST',
            'StatusCallback' => url('/voice/status'), 'StatusCallbackMethod' => 'POST',
            'SmsUrl' => url('/whatsapp/twilio'), 'SmsMethod' => 'POST',
        ]);
    }

    /** Download media a customer sent on WhatsApp (Twilio media addresses need the account login). */
    public static function media(string $url): array
    {
        $res = Http::request('GET', $url, ['Authorization: Basic ' . base64_encode(self::sid() . ':' . self::token())], null, 30);
        if ($res['status'] >= 300 && $res['status'] < 400 && !empty($res['headers']['location'])) {
            $res = Http::request('GET', $res['headers']['location'], [], null, 30);
        }
        return ['status' => $res['status'], 'body' => $res['body'], 'type' => (string) ($res['headers']['content-type'] ?? 'application/octet-stream')];
    }

    /** Escape text for TwiML. */
    public static function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
