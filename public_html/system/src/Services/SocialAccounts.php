<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\DB;
use App\Core\Env;
use App\Core\Http;
use App\Core\Settings;

/**
 * Connects a brand's social accounts through each platform's official sign-in (OAuth)
 * and publishes posts directly. No social media passwords are ever stored.
 */
final class SocialAccounts
{
    public const PLATFORMS = [
        'facebook' => 'Facebook Page',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'x' => 'X (Twitter)',
        'tiktok' => 'TikTok',
    ];

    /** TikTok privacy choices, in TikTok's own words. */
    public const TIKTOK_PRIVACY = [
        'PUBLIC_TO_EVERYONE' => 'Everyone',
        'MUTUAL_FOLLOW_FRIENDS' => 'Friends',
        'FOLLOWER_OF_CREATOR' => 'Followers',
        'SELF_ONLY' => 'Only me',
    ];

    private const META_VERSION = 'v24.0';

    private static function base(string $service, string $default): string
    {
        return rtrim((string) (Env::get(strtoupper($service) . '_API_BASE') ?: $default), '/');
    }

    private static function graph(): string { return self::base('meta', 'https://graph.facebook.com') . '/' . self::META_VERSION; }
    private static function linkedinApi(): string { return self::base('linkedin', 'https://api.linkedin.com'); }
    private static function linkedinAuth(): string { return self::base('linkedin_auth', 'https://www.linkedin.com'); }
    private static function xApi(): string { return self::base('x', 'https://api.x.com'); }
    private static function tiktokApi(): string { return self::base('tiktok', 'https://open.tiktokapis.com'); }

    /** How Mark sends posts to TikTok: "inbox" puts them in the creator's TikTok drafts, "direct" publishes them. */
    public static function tiktokMode(): string
    {
        return Settings::get('tiktok_mode', 'inbox') === 'direct' ? 'direct' : 'inbox';
    }

    public static function secret(string $key): string
    {
        return Crypt::decrypt(Settings::get($key));
    }

    /** Which sign-in apps are set up in Integrations. Instagram goes through the Meta app. */
    public static function available(): array
    {
        $meta = Settings::get('meta_app_id') !== '' && self::secret('meta_app_secret') !== '';
        return [
            'facebook' => $meta,
            'instagram' => $meta,
            'linkedin' => Settings::get('linkedin_client_id') !== '' && self::secret('linkedin_client_secret') !== '',
            'x' => Settings::get('x_client_id') !== '' && self::secret('x_client_secret') !== '',
            'tiktok' => Settings::get('tiktok_client_key') !== '' && self::secret('tiktok_client_secret') !== '',
        ];
    }

    public static function redirectUri(string $provider): string
    {
        return url('/oauth/' . $provider . '/callback');
    }

    public static function forBrand(int $brandId): array
    {
        return DB::select('SELECT * FROM social_accounts WHERE brand_id = ? ORDER BY platform', [$brandId]);
    }

    public static function account(int $brandId, string $platform): ?array
    {
        return DB::first('SELECT * FROM social_accounts WHERE brand_id = ? AND platform = ? ORDER BY id DESC', [$brandId, $platform]);
    }

    // ------------------------------------------------------------ sign-in

    /** The platform's sign-in page. $provider is meta (Facebook and Instagram), linkedin or x. */
    public static function authUrl(string $provider, string $state, string $verifier): string
    {
        return match ($provider) {
            // Facebook Login for Business uses a saved configuration (config_id) that lists the permissions.
            'meta' => 'https://www.facebook.com/' . self::META_VERSION . '/dialog/oauth?' . http_build_query([
                'client_id' => Settings::get('meta_app_id'),
                'redirect_uri' => self::redirectUri('meta'),
                'state' => $state,
                'response_type' => 'code',
                'auth_type' => 'rerequest', // ask again for any permission that was skipped or declined before
            ] + (Settings::get('meta_config_id') !== ''
                ? ['config_id' => Settings::get('meta_config_id'), 'override_default_response_type' => 'true']
                : ['scope' => 'pages_show_list,pages_manage_posts,pages_read_engagement,business_management,instagram_basic,instagram_content_publish'])),
            'linkedin' => 'https://www.linkedin.com/oauth/v2/authorization?' . http_build_query([
                'response_type' => 'code',
                'client_id' => Settings::get('linkedin_client_id'),
                'redirect_uri' => self::redirectUri('linkedin'),
                'state' => $state,
                'scope' => 'openid profile w_member_social' . (Settings::get('linkedin_org') === '1' ? ' w_organization_social r_organization_admin' : ''),
            ]),
            'x' => 'https://x.com/i/oauth2/authorize?' . http_build_query([
                'response_type' => 'code',
                'client_id' => Settings::get('x_client_id'),
                'redirect_uri' => self::redirectUri('x'),
                'scope' => 'tweet.read tweet.write users.read media.write offline.access',
                'state' => $state,
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256',
            ]),
            'tiktok' => 'https://www.tiktok.com/v2/auth/authorize/?' . http_build_query([
                'client_key' => Settings::get('tiktok_client_key'),
                'response_type' => 'code',
                'scope' => 'user.info.basic,' . (self::tiktokMode() === 'direct' ? 'video.publish' : 'video.upload'),
                'redirect_uri' => self::redirectUri('tiktok'),
                'state' => $state,
            ]),
            default => throw new \InvalidArgumentException('Unknown platform.'),
        };
    }

    /**
     * Exchange the code for tokens and list the accounts the person can post to.
     * Returns a list of candidates: [platform, account_id, name, token, refresh_token, expires_at, meta].
     */
    public static function finish(string $provider, string $code, string $verifier): array
    {
        return match ($provider) {
            'meta' => self::finishMeta($code),
            'linkedin' => self::finishLinkedIn($code),
            'x' => self::finishX($code, $verifier),
            'tiktok' => self::finishTikTok($code),
            default => throw new \InvalidArgumentException('Unknown platform.'),
        };
    }

    private static function json(array $res, string $what): array
    {
        $data = json_decode((string) $res['body'], true);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($data)) {
            $msg = is_array($data) ? ($data['error']['message'] ?? $data['error_description'] ?? $data['message'] ?? $data['detail'] ?? $data['title'] ?? '') : '';
            if (is_array($msg)) {
                $msg = json_encode($msg);
            }
            throw new \RuntimeException($what . ' failed' . ($msg !== '' ? ': ' . $msg : ' (HTTP ' . $res['status'] . ')') . '.');
        }
        return $data;
    }

    /** Permissions Facebook granted at the last sign-in, to explain a missing Instagram account. */
    public static array $metaGranted = [];

    private static function finishMeta(string $code): array
    {
        $tok = self::json(Http::request('GET', self::graph() . '/oauth/access_token?' . http_build_query([
            'client_id' => Settings::get('meta_app_id'), 'client_secret' => self::secret('meta_app_secret'),
            'redirect_uri' => self::redirectUri('meta'), 'code' => $code,
        ]), [], null, 30), 'Facebook sign-in');
        // Swap for a long-lived user token so the Page tokens it gives out do not expire.
        $long = self::json(Http::request('GET', self::graph() . '/oauth/access_token?' . http_build_query([
            'grant_type' => 'fb_exchange_token', 'client_id' => Settings::get('meta_app_id'),
            'client_secret' => self::secret('meta_app_secret'), 'fb_exchange_token' => $tok['access_token'],
        ]), [], null, 30), 'Facebook sign-in');
        $pages = self::json(Http::request('GET', self::graph() . '/me/accounts?' . http_build_query([
            'fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 100, 'access_token' => $long['access_token'],
        ]), [], null, 30), 'Loading your Facebook Pages');
        self::$metaGranted = [];
        try {
            $perms = self::json(Http::request('GET', self::graph() . '/me/permissions?' . http_build_query(['access_token' => $long['access_token']]), [], null, 30), 'Permissions');
            foreach ($perms['data'] ?? [] as $pm) {
                if (($pm['status'] ?? '') === 'granted') {
                    self::$metaGranted[] = (string) $pm['permission'];
                }
            }
        } catch (\Throwable) {
            // only used to explain problems
        }
        $out = [];
        foreach ($pages['data'] ?? [] as $p) {
            $out[] = ['platform' => 'facebook', 'account_id' => (string) $p['id'], 'name' => (string) $p['name'], 'token' => (string) $p['access_token'], 'refresh_token' => null, 'expires_at' => null, 'meta' => null];
            if (!empty($p['instagram_business_account']['id'])) {
                $ig = $p['instagram_business_account'];
                $out[] = ['platform' => 'instagram', 'account_id' => (string) $ig['id'], 'name' => '@' . ($ig['username'] ?? $p['name']), 'token' => (string) $p['access_token'], 'refresh_token' => null, 'expires_at' => null, 'meta' => json_encode(['page' => $p['name']])];
            }
        }
        if (!$out) {
            throw new \RuntimeException('No Facebook Pages were shared. Sign in again and tick the Page you want to post to. Instagram needs to be a Business or Creator account linked to that Page.');
        }
        return $out;
    }

    private static function finishLinkedIn(string $code): array
    {
        $tok = self::json(Http::request('POST', self::linkedinAuth() . '/oauth/v2/accessToken', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri('linkedin'),
            'client_id' => Settings::get('linkedin_client_id'), 'client_secret' => self::secret('linkedin_client_secret'),
        ]), 30), 'LinkedIn sign-in');
        $access = (string) $tok['access_token'];
        $expires = date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 5184000));
        $refresh = $tok['refresh_token'] ?? null;
        $me = self::json(Http::request('GET', self::linkedinApi() . '/v2/userinfo', ['Authorization: Bearer ' . $access], null, 30), 'Reading your LinkedIn profile');
        $out = [['platform' => 'linkedin', 'account_id' => 'urn:li:person:' . $me['sub'], 'name' => ($me['name'] ?? 'Your profile') . ' (personal profile)', 'token' => $access, 'refresh_token' => $refresh, 'expires_at' => $expires, 'meta' => null]];
        if (Settings::get('linkedin_org') === '1') {
            try {
                $acl = self::json(Http::request('GET', self::linkedinApi() . '/rest/organizationAcls?q=roleAssignee&state=APPROVED&count=50', self::linkedinHeaders($access), null, 30), 'Loading your LinkedIn pages');
                foreach ($acl['elements'] ?? [] as $el) {
                    $urn = (string) ($el['organization'] ?? '');
                    if ($urn === '' || !in_array($el['role'] ?? '', ['ADMINISTRATOR', 'DIRECT_SPONSORED_CONTENT_POSTER', 'CONTENT_ADMIN'], true)) {
                        continue;
                    }
                    $name = 'LinkedIn page ' . substr($urn, strrpos($urn, ':') + 1);
                    try {
                        $org = self::json(Http::request('GET', self::linkedinApi() . '/rest/organizations/' . substr($urn, strrpos($urn, ':') + 1), self::linkedinHeaders($access), null, 30), 'Page');
                        $name = (string) ($org['localizedName'] ?? $name);
                    } catch (\Throwable) {
                    }
                    array_unshift($out, ['platform' => 'linkedin', 'account_id' => $urn, 'name' => $name . ' (company page)', 'token' => $access, 'refresh_token' => $refresh, 'expires_at' => $expires, 'meta' => null]);
                }
            } catch (\Throwable) {
                // Company pages need LinkedIn's approval; personal posting still works.
            }
        }
        return $out;
    }

    private static function xTokenRequest(array $params): array
    {
        $basic = base64_encode(Settings::get('x_client_id') . ':' . self::secret('x_client_secret'));
        return self::json(Http::request('POST', self::xApi() . '/2/oauth2/token', ['Content-Type: application/x-www-form-urlencoded', 'Authorization: Basic ' . $basic], http_build_query($params), 30), 'X sign-in');
    }

    private static function finishX(string $code, string $verifier): array
    {
        $tok = self::xTokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri('x'), 'code_verifier' => $verifier, 'client_id' => Settings::get('x_client_id')]);
        $me = self::json(Http::request('GET', self::xApi() . '/2/users/me', ['Authorization: Bearer ' . $tok['access_token']], null, 30), 'Reading your X account');
        return [['platform' => 'x', 'account_id' => (string) $me['data']['id'], 'name' => '@' . $me['data']['username'], 'token' => (string) $tok['access_token'],
            'refresh_token' => $tok['refresh_token'] ?? null, 'expires_at' => date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 7200) - 120), 'meta' => null]];
    }

    // ------------------------------------------------------------ TikTok

    private static function tiktokToken(array $params): array
    {
        $res = Http::request('POST', self::tiktokApi() . '/v2/oauth/token/', ['Content-Type: application/x-www-form-urlencoded', 'Cache-Control: no-cache'],
            http_build_query($params + ['client_key' => Settings::get('tiktok_client_key'), 'client_secret' => self::secret('tiktok_client_secret')]), 30);
        $data = is_array($res['json']) ? $res['json'] : [];
        if ($res['status'] >= 300 || empty($data['access_token'])) {
            throw new \RuntimeException('TikTok sign-in failed: ' . (string) ($data['error_description'] ?? $data['error'] ?? 'HTTP ' . $res['status']) . '.');
        }
        return $data;
    }

    /** Call a TikTok API endpoint and return its "data", or explain its error. */
    private static function tiktokCall(string $path, string $token, ?array $body, string $what): array
    {
        $res = Http::request('POST', self::tiktokApi() . $path, ['Authorization: Bearer ' . $token, 'Content-Type: application/json; charset=UTF-8'], $body === null ? '{}' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 60);
        $data = is_array($res['json']) ? $res['json'] : [];
        $code = (string) ($data['error']['code'] ?? ($res['status'] < 300 ? 'ok' : 'http_' . $res['status']));
        if ($code !== 'ok') {
            $msg = (string) ($data['error']['message'] ?? '');
            $hint = match ($code) {
                'unaudited_client_can_only_post_to_private_accounts' => ' TikTok has not audited our app yet, so direct posts only work on private accounts. Make the TikTok account private for now, or switch Integrations > TikTok to "Send to TikTok drafts".',
                'url_ownership_unverified' => ' TikTok has not verified that our website owns the picture links. Verify britishaiagents.com under URL properties in the TikTok developer portal.',
                'spam_risk_too_many_posts', 'spam_risk_user_banned_from_posting', 'reached_active_user_cap' => ' TikTok is limiting posts from this account for now. Try again tomorrow.',
                'access_token_invalid', 'scope_not_authorized' => ' Press "Connect TikTok" again in brand settings.',
                'privacy_level_option_mismatch' => ' Choose who can see TikTok posts again in brand settings.',
                default => '',
            };
            throw new \RuntimeException($what . ' failed: ' . ($msg !== '' ? rtrim($msg, '.') : $code) . '.' . $hint);
        }
        return (array) ($data['data'] ?? []);
    }

    private static function finishTikTok(string $code): array
    {
        $tok = self::tiktokToken(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri('tiktok')]);
        $name = 'Your TikTok account';
        try {
            $res = Http::request('GET', self::tiktokApi() . '/v2/user/info/?fields=open_id,display_name', ['Authorization: Bearer ' . $tok['access_token']], null, 30);
            $name = (string) ($res['json']['data']['user']['display_name'] ?? $name);
        } catch (\Throwable) {
        }
        $meta = ['mode' => self::tiktokMode(), 'privacy' => '', 'options' => [], 'nickname' => $name];
        if (self::tiktokMode() === 'direct') {
            try {
                $info = self::tiktokCall('/v2/post/publish/creator_info/query/', (string) $tok['access_token'], null, 'Reading your TikTok settings');
                $meta['options'] = array_values(array_intersect((array) ($info['privacy_level_options'] ?? []), array_keys(self::TIKTOK_PRIVACY)));
                $meta['nickname'] = (string) ($info['creator_nickname'] ?? $name);
            } catch (\Throwable) {
            }
        }
        return [['platform' => 'tiktok', 'account_id' => (string) ($tok['open_id'] ?? ''), 'name' => $meta['nickname'], 'token' => (string) $tok['access_token'],
            'refresh_token' => $tok['refresh_token'] ?? null, 'expires_at' => date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 86400) - 300),
            'meta' => json_encode($meta)]];
    }

    /** Save who can see this brand's TikTok posts. TikTok requires the creator to choose; there is no default. */
    public static function setTikTokPrivacy(int $accountId, string $level): bool
    {
        $acc = DB::first("SELECT * FROM social_accounts WHERE id = ? AND platform = 'tiktok'", [$accountId]);
        if (!$acc) {
            return false;
        }
        $meta = json_decode((string) $acc['meta'], true) ?: [];
        $options = (array) ($meta['options'] ?? []);
        $ok = isset(self::TIKTOK_PRIVACY[$level]) && (!$options || in_array($level, $options, true));
        $meta['privacy'] = $ok ? $level : '';
        DB::update('social_accounts', ['meta' => json_encode($meta), 'updated_at' => now()], 'id = :id', ['id' => $accountId]);
        return $ok;
    }

    /** Save a chosen account for a brand, replacing any earlier one on the same platform. */
    public static function save(int $brandId, array $c): void
    {
        DB::run('DELETE FROM social_accounts WHERE brand_id = ? AND platform = ?', [$brandId, $c['platform']]);
        DB::insert('social_accounts', [
            'brand_id' => $brandId, 'platform' => $c['platform'], 'account_id' => $c['account_id'], 'name' => mb_substr((string) $c['name'], 0, 190),
            'token' => Crypt::encrypt($c['token']), 'refresh_token' => $c['refresh_token'] ? Crypt::encrypt($c['refresh_token']) : null,
            'expires_at' => $c['expires_at'], 'meta' => $c['meta'], 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------ publishing

    private static function linkedinHeaders(string $token): array
    {
        // LinkedIn versions are monthly (YYYYMM) and each is supported for about a year.
        $version = Settings::get('linkedin_version') ?: date('Ym', strtotime('first day of -2 months'));
        return ['Authorization: Bearer ' . $token, 'LinkedIn-Version: ' . $version, 'X-Restli-Protocol-Version: 2.0.0', 'Content-Type: application/json'];
    }

    private static function token(array $acc): string
    {
        if ($acc['platform'] === 'x' && $acc['expires_at'] && strtotime($acc['expires_at']) < time() + 60 && $acc['refresh_token']) {
            $tok = self::xTokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => Crypt::decrypt($acc['refresh_token']), 'client_id' => Settings::get('x_client_id')]);
            DB::update('social_accounts', ['token' => Crypt::encrypt($tok['access_token']), 'refresh_token' => isset($tok['refresh_token']) ? Crypt::encrypt($tok['refresh_token']) : $acc['refresh_token'],
                'expires_at' => date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 7200) - 120), 'updated_at' => now()], 'id = :id', ['id' => $acc['id']]);
            return (string) $tok['access_token'];
        }
        if ($acc['platform'] === 'tiktok' && $acc['expires_at'] && strtotime($acc['expires_at']) < time() + 60) {
            if (!$acc['refresh_token']) {
                throw new \RuntimeException('The TikTok connection has expired. Press "Connect TikTok" again in brand settings.');
            }
            try {
                $tok = self::tiktokToken(['grant_type' => 'refresh_token', 'refresh_token' => Crypt::decrypt($acc['refresh_token'])]);
            } catch (\Throwable) {
                throw new \RuntimeException('The TikTok connection has expired (TikTok asks once a year). Press "Connect TikTok" again in brand settings.');
            }
            DB::update('social_accounts', ['token' => Crypt::encrypt($tok['access_token']), 'refresh_token' => isset($tok['refresh_token']) ? Crypt::encrypt($tok['refresh_token']) : $acc['refresh_token'],
                'expires_at' => date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 86400) - 300), 'updated_at' => now()], 'id = :id', ['id' => $acc['id']]);
            return (string) $tok['access_token'];
        }
        if ($acc['platform'] === 'linkedin' && $acc['expires_at'] && strtotime($acc['expires_at']) < time()) {
            throw new \RuntimeException('The LinkedIn connection has expired (LinkedIn asks every 60 days). Press "Connect LinkedIn" again in brand settings.');
        }
        return Crypt::decrypt($acc['token']);
    }

    /** Publish one post. Returns the public link if the platform gives one. */
    public static function publish(array $acc, array $post): ?string
    {
        $token = self::token($acc);
        $text = SocialEngine::fullText($post);
        if (($post['image_path'] ?? '') === 'redraw') {
            $post['image_path'] = null;
        }
        $image = $post['image_path'] ? url('/' . ltrim($post['image_path'], '/')) : null;
        $imageBytes = $post['image_path'] ? Media::bytes($post['image_path']) : null;

        switch ($acc['platform']) {
            case 'facebook':
                $res = $image
                    ? self::json(Http::request('POST', self::graph() . '/' . $acc['account_id'] . '/photos', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['url' => $image, 'caption' => $text, 'access_token' => $token]), 60), 'Posting to Facebook')
                    : self::json(Http::request('POST', self::graph() . '/' . $acc['account_id'] . '/feed', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['message' => $text, 'access_token' => $token]), 60), 'Posting to Facebook');
                $id = (string) ($res['post_id'] ?? $res['id'] ?? '');
                return $id !== '' ? 'https://www.facebook.com/' . $id : null;

            case 'instagram':
                if (!$image) {
                    throw new \RuntimeException('Instagram needs a picture. Switch on images for this brand, or add one, then schedule it again.');
                }
                $box = self::json(Http::request('POST', self::graph() . '/' . $acc['account_id'] . '/media', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['image_url' => $image, 'caption' => $text, 'access_token' => $token]), 60), 'Preparing the Instagram post');
                $res = self::json(Http::request('POST', self::graph() . '/' . $acc['account_id'] . '/media_publish', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['creation_id' => $box['id'], 'access_token' => $token]), 60), 'Posting to Instagram');
                return null;

            case 'linkedin':
                $body = ['author' => $acc['account_id'], 'commentary' => self::linkedinEscape($text), 'visibility' => 'PUBLIC',
                    'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                    'lifecycleState' => 'PUBLISHED', 'isReshareDisabledByAuthor' => false];
                if ($imageBytes) {
                    try {
                        $up = self::json(Http::request('POST', self::linkedinApi() . '/rest/images?action=initializeUpload', self::linkedinHeaders($token), json_encode(['initializeUploadRequest' => ['owner' => $acc['account_id']]]), 30), 'Uploading the LinkedIn image');
                        $put = Http::request('PUT', $up['value']['uploadUrl'], ['Authorization: Bearer ' . $token, 'Content-Type: image/jpeg'], (string) $imageBytes, 60);
                        if ($put['status'] < 300) {
                            $body['content'] = ['media' => ['id' => $up['value']['image'], 'altText' => mb_substr((string) ($post['headline'] ?: $post['topic']), 0, 300)]];
                        }
                    } catch (\Throwable) {
                        // Post the text without the picture rather than not at all.
                    }
                }
                $res = Http::request('POST', self::linkedinApi() . '/rest/posts', self::linkedinHeaders($token), json_encode($body), 60);
                if ($res['status'] !== 201 && $res['status'] !== 200) {
                    self::json($res, 'Posting to LinkedIn');
                }
                $urn = $res['headers']['x-restli-id'] ?? $res['headers']['x-linkedin-id'] ?? '';
                return $urn ? 'https://www.linkedin.com/feed/update/' . $urn : null;

            case 'x':
                $payload = ['text' => mb_substr($text, 0, 280)];
                if ($imageBytes) {
                    try {
                        $m = self::json(Http::request('POST', self::xApi() . '/2/media/upload', ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
                            json_encode(['media' => base64_encode((string) $imageBytes), 'media_category' => 'tweet_image', 'media_type' => 'image/jpeg']), 60), 'Uploading the X image');
                        if (!empty($m['data']['id'])) {
                            $payload['media'] = ['media_ids' => [(string) $m['data']['id']]];
                        }
                    } catch (\Throwable) {
                    }
                }
                $res = self::json(Http::request('POST', self::xApi() . '/2/tweets', ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], json_encode($payload), 60), 'Posting to X');
                return isset($res['data']['id']) ? 'https://x.com/i/web/status/' . $res['data']['id'] : null;

            case 'tiktok':
                if (!$image) {
                    throw new \RuntimeException('TikTok needs a picture. Switch on images for this brand, or add one, then schedule it again.');
                }
                $meta = json_decode((string) $acc['meta'], true) ?: [];
                $direct = self::tiktokMode() === 'direct';
                if ($direct && ($meta['mode'] ?? '') !== 'direct') {
                    throw new \RuntimeException('TikTok is now set to post directly. Press "Connect TikTok" again in brand settings to give the new permission.');
                }
                if ($direct && empty($meta['privacy'])) {
                    throw new \RuntimeException('Choose who can see TikTok posts in brand settings (TikTok requires you to choose).');
                }
                $info = ['title' => mb_substr(trim((string) (($post['headline'] ?? '') ?: ($post['topic'] ?? ''))), 0, 90), 'description' => mb_substr($text, 0, 4000)];
                if ($direct) {
                    $info += ['privacy_level' => $meta['privacy'], 'disable_comment' => false, 'auto_add_music' => true];
                }
                $res = self::tiktokCall('/v2/post/publish/content/init/', $token, [
                    'post_info' => $info,
                    'source_info' => ['source' => 'PULL_FROM_URL', 'photo_cover_index' => 0, 'photo_images' => [$image]],
                    'post_mode' => $direct ? 'DIRECT_POST' : 'MEDIA_UPLOAD',
                    'media_type' => 'PHOTO',
                ], 'Posting to TikTok');
                // TikTok fetches the picture itself; check briefly so an early failure is reported.
                $pid = (string) ($res['publish_id'] ?? '');
                for ($i = 0; $pid !== '' && $i < 3; $i++) {
                    sleep(3);
                    try {
                        $st = self::tiktokCall('/v2/post/publish/status/fetch/', $token, ['publish_id' => $pid], 'Checking the TikTok post');
                    } catch (\Throwable) {
                        break;
                    }
                    if (($st['status'] ?? '') === 'FAILED') {
                        throw new \RuntimeException('TikTok could not publish the post: ' . (string) ($st['fail_reason'] ?? 'unknown reason') . '.');
                    }
                    if (in_array($st['status'] ?? '', ['PUBLISH_COMPLETE', 'SEND_TO_USER_INBOX'], true)) {
                        break;
                    }
                }
                return null;
        }
        throw new \RuntimeException('This platform cannot be posted to directly yet.');
    }

    /** LinkedIn's "little text" format treats some characters as markup. */
    private static function linkedinEscape(string $t): string
    {
        return preg_replace('/([\\\\|{}@\[\]()<>#*_~])/u', '\\\\$1', $t);
    }
}
