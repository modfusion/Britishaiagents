<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\DB;
use App\Core\Http;
use App\Core\Settings;

/**
 * "Sign in with Google" and "Sign in with Microsoft" for mailboxes.
 * The customer approves access on Google's or Microsoft's own page; we keep a refresh token
 * (encrypted) and sign in to IMAP and SMTP with XOAUTH2. No passwords or app passwords.
 */
final class MailOAuth
{
    public const PROVIDERS = [
        'google' => [
            'name' => 'Google',
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'scope' => 'openid email https://mail.google.com/',
            'imap' => ['imap.gmail.com', 993, 'ssl'],
            'smtp' => ['smtp.gmail.com', 465, 'ssl'],
        ],
        'microsoft' => [
            'name' => 'Microsoft',
            'auth' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
            'token' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
            'scope' => 'openid email profile offline_access https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send',
            'imap' => ['outlook.office365.com', 993, 'ssl'],
            'smtp' => ['smtp.office365.com', 587, 'tls'],
        ],
    ];

    /** Test hooks: override token addresses in local tests (setting "mail_oauth_base_{provider}"). */
    private static function endpoint(string $provider, string $which): string
    {
        $base = Settings::get('mail_oauth_base_' . $provider);
        return $base !== '' ? rtrim($base, '/') . '/' . $which : self::PROVIDERS[$provider][$which];
    }

    public static function clientId(string $provider): string
    {
        return trim(Settings::get($provider === 'google' ? 'google_client_id' : 'ms_client_id'));
    }

    private static function clientSecret(string $provider): string
    {
        return Crypt::decrypt(Settings::get($provider === 'google' ? 'google_client_secret' : 'ms_client_secret'));
    }

    /** @return array<string,bool> which sign-in buttons can be shown */
    public static function available(): array
    {
        $out = [];
        foreach (array_keys(self::PROVIDERS) as $p) {
            $out[$p] = self::clientId($p) !== '' && self::clientSecret($p) !== '';
        }
        return $out;
    }

    public static function redirectUri(string $provider): string
    {
        return url('/oauth/mail/' . $provider . '/callback');
    }

    public static function authUrl(string $provider, string $state, string $hint = ''): string
    {
        $p = self::PROVIDERS[$provider];
        $q = [
            'client_id' => self::clientId($provider),
            'redirect_uri' => self::redirectUri($provider),
            'response_type' => 'code',
            'scope' => $p['scope'],
            'state' => $state,
            'prompt' => $provider === 'google' ? 'consent select_account' : 'select_account',
        ];
        if ($provider === 'google') {
            $q['access_type'] = 'offline';
            $q['include_granted_scopes'] = 'true';
        }
        if ($hint !== '') {
            $q['login_hint'] = $hint;
        }
        return self::endpoint($provider, 'auth') . '?' . http_build_query($q);
    }

    /** Swap the code for tokens. @return array{email:string,name:string,refresh:string,access:string,expires:int} */
    public static function finish(string $provider, string $code): array
    {
        $tok = self::tokenRequest($provider, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::redirectUri($provider),
        ]);
        $claims = self::claims((string) ($tok['id_token'] ?? ''));
        $email = strtolower(trim((string) ($claims['email'] ?? $claims['preferred_username'] ?? $claims['upn'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException(self::PROVIDERS[$provider]['name'] . ' did not tell us the email address. Please try again.');
        }
        if (empty($tok['refresh_token'])) {
            throw new \RuntimeException(self::PROVIDERS[$provider]['name'] . ' did not give ongoing access. Remove "British AI Agents" from your account\'s connected apps, then sign in again.');
        }
        return [
            'email' => $email,
            'name' => trim((string) ($claims['name'] ?? '')),
            'refresh' => (string) $tok['refresh_token'],
            'access' => (string) ($tok['access_token'] ?? ''),
            'expires' => time() + (int) ($tok['expires_in'] ?? 3000),
        ];
    }

    private static function tokenRequest(string $provider, array $params): array
    {
        $params += ['client_id' => self::clientId($provider), 'client_secret' => self::clientSecret($provider)];
        if ($provider === 'microsoft') {
            $params['scope'] = self::PROVIDERS['microsoft']['scope'];
        }
        $res = Http::request('POST', self::endpoint($provider, 'token'), ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], http_build_query($params), 30);
        $j = is_array($res['json']) ? $res['json'] : [];
        if ($res['status'] >= 400 || empty($j['access_token'])) {
            $why = (string) ($j['error_description'] ?? $j['error'] ?? ('HTTP ' . $res['status']));
            if (str_contains($why, 'invalid_grant') || ($j['error'] ?? '') === 'invalid_grant') {
                throw new \RuntimeException('The ' . self::PROVIDERS[$provider]['name'] . ' sign-in has expired or was removed. Open the mailbox settings and press "Sign in again".');
            }
            throw new \RuntimeException(self::PROVIDERS[$provider]['name'] . ' sign-in failed: ' . mb_substr(strtok($why, "\r\n") ?: $why, 0, 200));
        }
        return $j;
    }

    private static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return [];
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4));
        return json_decode((string) $json, true) ?: [];
    }

    /** A fresh access token for a mailbox, refreshing (and saving) it when it is about to expire. */
    public static function accessToken(array &$mb): string
    {
        $provider = (string) $mb['auth_type'];
        if (!isset(self::PROVIDERS[$provider])) {
            throw new \RuntimeException('This mailbox is not signed in with Google or Microsoft.');
        }
        $access = Crypt::decrypt((string) ($mb['oauth_access'] ?? ''));
        $exp = $mb['oauth_expires'] ? strtotime((string) $mb['oauth_expires']) : 0;
        if ($access !== '' && $exp > time() + 120) {
            return $access;
        }
        $tok = self::tokenRequest($provider, ['grant_type' => 'refresh_token', 'refresh_token' => Crypt::decrypt((string) $mb['oauth_refresh'])]);
        $mb['oauth_access'] = Crypt::encrypt((string) $tok['access_token']);
        $mb['oauth_expires'] = date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 3000));
        $save = ['oauth_access' => $mb['oauth_access'], 'oauth_expires' => $mb['oauth_expires']];
        if (!empty($tok['refresh_token'])) {
            $mb['oauth_refresh'] = Crypt::encrypt((string) $tok['refresh_token']); // Microsoft rotates refresh tokens
            $save['oauth_refresh'] = $mb['oauth_refresh'];
        }
        if (!empty($mb['id'])) {
            DB::update('mailboxes', $save, 'id = ?', [(int) $mb['id']]);
        }
        return (string) $tok['access_token'];
    }

    /** Server settings and stored tokens for a new or re-signed-in mailbox. */
    public static function mailboxFields(string $provider, array $r): array
    {
        $p = self::PROVIDERS[$provider];
        return [
            'auth_type' => $provider,
            'email' => $r['email'],
            'username' => $r['email'],
            'password' => '',
            'imap_host' => $p['imap'][0], 'imap_port' => $p['imap'][1], 'imap_enc' => $p['imap'][2],
            'smtp_host' => $p['smtp'][0], 'smtp_port' => $p['smtp'][1], 'smtp_enc' => $p['smtp'][2],
            'oauth_refresh' => Crypt::encrypt($r['refresh']),
            'oauth_access' => $r['access'] !== '' ? Crypt::encrypt($r['access']) : '',
            'oauth_expires' => date('Y-m-d H:i:s', $r['expires']),
        ];
    }
}
