<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Crypt;
use App\Core\DB;
use App\Core\Http;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Services\AgentControl;
use App\Services\AI;

/**
 * Admin > Integrations. Each section has its own form with two buttons:
 *  - Save: stores that section only.
 *  - Test: checks the details in the form (a blank secret means "the saved one"). When the test passes they are saved too;
 *    when it fails nothing is saved, so a mistyped key never replaces a working one.
 */
final class AdminIntegrationsController
{
    /** Simple sections: plain fields (with their cleaning rule), secret fields (stored encrypted) and tick boxes. */
    private const SECTIONS = [
        'companies-house' => ['name' => 'Companies House', 'secret' => ['ch_api_key']],
        'britishcrm' => ['name' => 'BritishCRM', 'plain' => ['britishcrm_url' => 'url']],
        'mail-signin' => ['name' => 'Email sign-in', 'plain' => ['google_client_id' => 'id', 'ms_client_id' => 'id'], 'secret' => ['google_client_secret', 'ms_client_secret']],
        'twilio' => ['name' => 'Twilio', 'plain' => ['twilio_sid' => 'id'], 'secret' => ['twilio_token']],
        'setup-contact' => ['name' => 'Done-for-you set-up', 'plain' => ['setup_contact' => 'text']],
        'meta' => ['name' => 'Facebook and Instagram', 'plain' => ['meta_app_id' => 'id', 'meta_config_id' => 'id'], 'secret' => ['meta_app_secret']],
        'linkedin' => ['name' => 'LinkedIn', 'plain' => ['linkedin_client_id' => 'id'], 'secret' => ['linkedin_client_secret'], 'check' => ['linkedin_org']],
        'x' => ['name' => 'X (Twitter)', 'plain' => ['x_client_id' => 'id'], 'secret' => ['x_client_secret']],
        'tiktok' => ['name' => 'TikTok', 'plain' => ['tiktok_client_key' => 'id', 'tiktok_mode' => 'tiktok_mode'], 'secret' => ['tiktok_client_secret']],
    ];

    /** Sections with a Test button. */
    public const TESTABLE = ['ai', 'companies-house', 'britishcrm', 'mail-signin', 'twilio', 'meta', 'linkedin', 'x', 'tiktok'];

    private function render(string $view, array $data): void
    {
        echo View::render($view, $data + ['user' => Auth::user()], 'layouts/admin');
    }

    private static function sectionName(string $section): string
    {
        return match ($section) {
            'ai' => 'AI model',
            'usage' => 'AI usage and credits',
            default => self::SECTIONS[$section]['name'] ?? throw new HttpException(404),
        };
    }

    // ------------------------------------------------------------ page

    public function index(): void
    {
        Auth::require();
        if (Settings::get('cron_key') === '') {
            Settings::set('cron_key', bin2hex(random_bytes(16)));
        }
        $mask = fn(string $k) => Crypt::mask(Crypt::decrypt(Settings::get($k)));
        $tests = [];
        foreach (self::TESTABLE as $s) {
            $t = json_decode(Settings::get('itest_' . $s), true);
            $tests[$s] = is_array($t) ? $t : null;
        }
        $this->render('admin/integrations', [
            'title' => 'Integrations',
            'tests' => $tests,
            'usage' => $this->aiUsage(),
            'ai' => ['provider' => AI::provider(), 'model' => AI::model(), 'fast' => AI::fastModel(), 'budget' => Settings::get('ai_daily_budget', '3'), 'base' => Settings::get('ai_base_url', 'https://api.openai.com/v1'), 'ok' => AI::configured(),
                'masks' => array_map(fn($p) => Crypt::mask(AI::key($p)), array_combine(array_keys(AI::PROVIDERS), array_keys(AI::PROVIDERS)))],
            'ch' => ['ok' => \App\Services\CompaniesHouse::configured(), 'mask' => $mask('ch_api_key')],
            'social' => \App\Services\SocialAccounts::available(),
            'setupContact' => Settings::get('setup_contact'),
            'socialKeys' => [
                'meta_app_id' => Settings::get('meta_app_id'), 'meta_config_id' => Settings::get('meta_config_id'), 'meta_mask' => $mask('meta_app_secret'),
                'linkedin_client_id' => Settings::get('linkedin_client_id'), 'linkedin_mask' => $mask('linkedin_client_secret'), 'linkedin_org' => Settings::get('linkedin_org') === '1',
                'x_client_id' => Settings::get('x_client_id'), 'x_mask' => $mask('x_client_secret'),
                'tiktok_client_key' => Settings::get('tiktok_client_key'), 'tiktok_mask' => $mask('tiktok_client_secret'), 'tiktok_mode' => \App\Services\SocialAccounts::tiktokMode(),
            ],
            'mailOAuth' => \App\Services\MailOAuth::available(),
            'keys' => [
                'google_client_id' => Settings::get('google_client_id'), 'google_mask' => $mask('google_client_secret'),
                'ms_client_id' => Settings::get('ms_client_id'), 'ms_mask' => $mask('ms_client_secret'),
                'twilio_sid' => Settings::get('twilio_sid'), 'twilio_mask' => $mask('twilio_token'), 'twilio_ok' => \App\Services\Twilio::configured(),
            ],
            'credits' => ['per_usd' => Settings::get('ai_credits_per_usd', '100'), 'default' => Settings::get('ai_credits_default', '0')],
            'cronUrl' => url('/cron/' . Settings::get('cron_key')),
            'cronLast' => Settings::get('cron_last_run'),
        ]);
    }

    private function aiUsage(): array
    {
        $rows = [];
        try {
            foreach (DB::select('SELECT feature, model, SUM(calls) calls, SUM(searches) searches, SUM(input_tokens) input_tokens, SUM(output_tokens) output_tokens FROM ai_usage WHERE day >= ? GROUP BY feature, model', [date('Y-m-d', strtotime('-30 days'))]) as $r) {
                $f = $r['feature'];
                $rows[$f] ??= ['feature' => $f, 'calls' => 0, 'searches' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cost' => 0.0];
                foreach (['calls', 'searches', 'input_tokens', 'output_tokens'] as $k) {
                    $rows[$f][$k] += (int) $r[$k];
                }
                $rows[$f]['cost'] += AI::costOf((string) $r['model'], (int) $r['input_tokens'], (int) $r['output_tokens'], (int) $r['searches']);
            }
        } catch (\Throwable) {
            $rows = [];
        }
        usort($rows, fn($a, $b) => $b['cost'] <=> $a['cost']);
        return [
            'rows' => $rows,
            'today' => AI::spentToday(),
            'names' => ['oliver' => 'Scout (lead research)', 'ella' => 'Ray (email)', 'ava' => 'Mark (social media)', 'whatsapp' => 'Brian (WhatsApp)', 'voice' => 'Phone calls (Grace and Max)', 'chat' => 'Chat with agents', 'assistant' => 'Custom agents', 'general' => 'Other'],
            'rates' => ['haiku' => Settings::get('ai_rate_haiku', '1,5'), 'sonnet' => Settings::get('ai_rate_sonnet', '3,15'), 'opus' => Settings::get('ai_rate_opus', '5,25'), 'search' => Settings::get('ai_rate_search', '0.01')],
        ];
    }

    // ------------------------------------------------------------ save and test

    public function save(string $section): void
    {
        Auth::require();
        Session::verifyCsrf();
        $name = self::sectionName($section);
        [$store, , $errors] = $this->collect($section);
        if ($errors) {
            $this->back($section, implode(' ', $errors));
        }
        $changed = $this->persist($store);
        if ($changed && in_array($section, self::TESTABLE, true)) {
            Settings::set('itest_' . $section, ''); // the last test was for the old details
        }
        Session::flash('status', $name . ' saved.' . ($changed && in_array($section, self::TESTABLE, true) ? ' Press Test to check it works.' : ''));
        redirect('/admin/integrations#' . $section);
    }

    public function test(string $section): void
    {
        Auth::require();
        Session::verifyCsrf();
        $name = self::sectionName($section);
        if (!in_array($section, self::TESTABLE, true)) {
            throw new HttpException(404);
        }
        [$store, $values, $errors] = $this->collect($section);
        if ($errors) {
            $this->back($section, implode(' ', $errors));
        }
        @set_time_limit(90);
        try {
            $msg = $this->runTest($section, $values);
            $ok = true;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $ok = false;
        }
        $msg = rtrim(trim($msg));
        if ($msg !== '' && !preg_match('/[.!?)]$/', $msg)) {
            $msg .= '.';
        }
        $changed = $this->differs($store);
        if ($ok) {
            $this->persist($store);
        }
        if ($ok || !$changed) {
            // Only record a result that describes the saved details.
            Settings::set('itest_' . $section, json_encode(['ok' => $ok, 'msg' => mb_substr($msg, 0, 300), 'at' => now()]));
        }
        if ($ok) {
            Session::flash('status', $name . ': test passed. ' . $msg . ($changed ? ' Your changes are saved.' : ''));
            redirect('/admin/integrations#' . $section);
        }
        $this->back($section, $name . ': test failed. ' . $msg . ($changed ? ' Nothing was saved, so the previous details are still in use.' : ''));
    }

    /** Back to the form with the error, keeping what was typed (except secrets). */
    private function back(string $section, string $error): never
    {
        $old = [];
        foreach ($_POST as $k => $v) {
            if (is_string($v) && !preg_match('/secret|token|key_|api_key/', $k)) {
                $old[$k] = $v;
            }
        }
        Session::flash('old', $old);
        Session::flash('error', $error);
        redirect('/admin/integrations#' . $section);
    }

    /** @return array{0: array<string,string>, 1: array<string,string>, 2: string[]} [settings to store, plain values for a test, errors] */
    private function collect(string $section): array
    {
        if ($section === 'ai') {
            return $this->collectAi();
        }
        if ($section === 'usage') {
            return $this->collectUsage();
        }
        $def = self::SECTIONS[$section] ?? throw new HttpException(404);
        $store = $values = [];
        $errors = [];
        foreach ($def['plain'] ?? [] as $f => $rule) {
            $raw = trim((string) Request::input($f));
            $v = match ($rule) {
                'id' => preg_replace('/[^A-Za-z0-9_\-:.]/', '', $raw),
                'text' => mb_substr($raw, 0, 190),
                'url' => rtrim($raw, '/'),
                'tiktok_mode' => $raw === 'direct' ? 'direct' : 'inbox',
            };
            if ($rule === 'url' && $v !== '' && (!preg_match('#^https?://#i', $v) || !filter_var($v, FILTER_VALIDATE_URL))) {
                $errors[] = 'Enter a full web address starting with https://.';
                continue;
            }
            $store[$f] = $values[$f] = $v;
        }
        foreach ($def['secret'] ?? [] as $f) {
            $typed = trim((string) ($_POST[$f] ?? ''));
            if ($typed !== '') {
                $store[$f] = Crypt::encrypt($typed);
            }
            $values[$f] = $typed !== '' ? $typed : Crypt::decrypt(Settings::get($f));
        }
        foreach ($def['check'] ?? [] as $f) {
            $store[$f] = $values[$f] = !empty($_POST[$f]) ? '1' : '0';
        }
        return [$store, $values, $errors];
    }

    private function collectAi(): array
    {
        $provider = array_key_exists((string) Request::input('ai_provider'), AI::PROVIDERS) ? (string) Request::input('ai_provider') : 'anthropic';
        $pick = fn(string $f) => preg_replace('/[^A-Za-z0-9._\-\/:]/', '', trim((string) (Request::input($f) === '__other' ? Request::input($f . '_other') : Request::input($f))));
        $base = trim((string) Request::input('ai_base_url'));
        $store = [
            'ai_provider' => $provider,
            'ai_model' => $pick('ai_model') ?: AI::PROVIDERS[$provider]['main'],
            'ai_model_fast' => $pick('ai_model_fast') ?: AI::PROVIDERS[$provider]['fast'],
            'ai_daily_budget' => (string) max(0, round((float) Request::input('ai_daily_budget', '3'), 2)),
            'ai_base_url' => preg_match('#^https://#', $base) ? $base : 'https://api.openai.com/v1',
        ];
        // Older installs kept one shared key: keep it with the provider it belonged to.
        if ($provider !== AI::provider() && Settings::get('ai_key_' . AI::provider()) === '' && Settings::get('ai_api_key') !== '') {
            $store['ai_key_' . AI::provider()] = Settings::get('ai_api_key');
        }
        $typedKey = '';
        foreach (array_keys(AI::PROVIDERS) as $p) {
            if (($k = trim((string) ($_POST['ai_key_' . $p] ?? ''))) !== '') {
                $store['ai_key_' . $p] = Crypt::encrypt($k);
                if ($p === $provider) {
                    $typedKey = $k;
                }
            }
        }
        $values = ['provider' => $provider, 'model' => $store['ai_model'], 'fast' => $store['ai_model_fast'], 'key' => $typedKey, 'base' => $store['ai_base_url']];
        return [$store, $values, []];
    }

    private function collectUsage(): array
    {
        $store = [];
        $errors = [];
        foreach (['haiku', 'sonnet', 'opus'] as $k) {
            $v = (string) Request::input('ai_rate_' . $k);
            if (preg_match('/^\s*\d+(\.\d+)?\s*,\s*\d+(\.\d+)?\s*$/', $v)) {
                $store['ai_rate_' . $k] = preg_replace('/\s+/', '', $v);
            } else {
                $errors[] = 'Write the ' . ucfirst($k) . ' price as two numbers separated by a comma, for example 3,15.';
            }
        }
        if (is_numeric(Request::input('ai_rate_search'))) {
            $store['ai_rate_search'] = (string) (float) Request::input('ai_rate_search');
        }
        $rate = (float) Request::input('ai_credits_per_usd');
        if ($rate <= 0) {
            $errors[] = 'Credits per US dollar must be more than 0.';
        } else {
            $store['ai_credits_per_usd'] = (string) round($rate, 2);
        }
        $store['ai_credits_default'] = (string) max(0, (int) Request::input('ai_credits_default'));
        $fx = (float) Request::input('usd_gbp');
        if ($fx > 0 && $fx < 5) {
            $store['usd_gbp'] = (string) round($fx, 4);
        } else {
            $errors[] = 'Enter the dollar to pound rate as a number such as 0.76.';
        }
        return [$store, [], $errors];
    }

    private function differs(array $store): bool
    {
        foreach ($store as $k => $v) {
            $cur = Settings::get($k);
            $isSecret = str_starts_with((string) $v, 'enc:') || str_starts_with($cur, 'enc:');
            if ($isSecret ? Crypt::decrypt($v) !== Crypt::decrypt($cur) : $v !== $cur) {
                return true;
            }
        }
        return false;
    }

    private function persist(array $store): bool
    {
        $changed = $this->differs($store);
        foreach ($store as $k => $v) {
            Settings::set($k, $v);
        }
        return $changed;
    }

    // ------------------------------------------------------------ the tests

    private function runTest(string $section, array $v): string
    {
        return match ($section) {
            'ai' => $this->testAi($v),
            'companies-house' => $this->testCompaniesHouse($v['ch_api_key']),
            'britishcrm' => $this->testUrl($v['britishcrm_url']),
            'mail-signin' => $this->testMailSignin($v),
            'twilio' => $this->testTwilio($v['twilio_sid'], $v['twilio_token']),
            'meta' => $this->testMeta($v['meta_app_id'], $v['meta_app_secret']),
            'linkedin' => $this->testOAuthClient('LinkedIn', 'https://www.linkedin.com/oauth/v2/accessToken', $v['linkedin_client_id'], $v['linkedin_client_secret'], url('/oauth/linkedin/callback'), false),
            'x' => $this->testOAuthClient('X', 'https://api.x.com/2/oauth2/token', $v['x_client_id'], $v['x_client_secret'], url('/oauth/x/callback'), true),
            'tiktok' => $this->testTikTok($v['tiktok_client_key'], $v['tiktok_client_secret']),
        };
    }

    private function need(array $pairs): void
    {
        foreach ($pairs as $label => $value) {
            if (trim((string) $value) === '') {
                throw new \RuntimeException("Enter the $label first.");
            }
        }
    }

    private function testAi(array $v): string
    {
        if ($v['key'] === '' && AI::key($v['provider']) === '') {
            throw new \RuntimeException('Enter the ' . AI::PROVIDERS[$v['provider']]['name'] . ' API key first.');
        }
        AI::label('general');
        $ask = fn(string $model) => AI::withConfig(['provider' => $v['provider'], 'model' => $model, 'key' => $v['key'], 'base' => $v['base']],
            fn() => trim(AI::complete('You are a helpful assistant.', 'Reply with exactly: Connected.', 20)));
        $main = $ask($v['model']);
        if ($v['fast'] === $v['model']) {
            return "{$v['model']} replied: " . mb_substr($main, 0, 40);
        }
        $fast = $ask($v['fast']);
        return "Main model ({$v['model']}) replied: " . mb_substr($main, 0, 40) . " Fast model ({$v['fast']}) replied: " . mb_substr($fast, 0, 40);
    }

    private function testCompaniesHouse(string $key): string
    {
        $this->need(['API key' => $key]);
        $base = rtrim(\App\Core\Env::get('CH_API_BASE', 'https://api.company-information.service.gov.uk'), '/');
        $res = Http::request('GET', $base . '/search/companies?' . http_build_query(['q' => 'tesco', 'items_per_page' => 1]), ['Authorization: Basic ' . base64_encode($key . ':')], null, 20);
        if ($res['status'] === 401) {
            throw new \RuntimeException('Companies House did not accept the key. Check you copied the REST API key, not the stream key.');
        }
        if ($res['status'] >= 400) {
            throw new \RuntimeException('Companies House answered HTTP ' . $res['status'] . '.');
        }
        return 'Companies House answered a search (' . number_format((int) ($res['json']['total_results'] ?? 0)) . ' results for a sample name).';
    }

    private function testUrl(string $url): string
    {
        $this->need(['web address' => $url]);
        $res = Http::request('GET', $url, ['User-Agent: BritishAIAgents/1.0'], null, 15);
        if ($res['status'] >= 400 || $res['status'] === 0) {
            throw new \RuntimeException('The site answered HTTP ' . $res['status'] . '. Check the address.');
        }
        return 'The site is reachable (HTTP ' . $res['status'] . ').';
    }

    private function testMailSignin(array $v): string
    {
        $done = [];
        $providers = [
            'Google' => ['https://oauth2.googleapis.com/token', $v['google_client_id'], $v['google_client_secret'], url('/oauth/mail/google/callback')],
            'Microsoft' => ['https://login.microsoftonline.com/common/oauth2/v2.0/token', $v['ms_client_id'], $v['ms_client_secret'], url('/oauth/mail/microsoft/callback')],
        ];
        foreach ($providers as $label => [$endpoint, $id, $secret, $redirect]) {
            if ($id === '' && $secret === '') {
                continue;
            }
            $done[] = $this->testOAuthClient($label, $endpoint, $id, $secret, $redirect, false);
        }
        if (!$done) {
            throw new \RuntimeException('Enter the Google or Microsoft client ID and secret first.');
        }
        return implode(' ', $done);
    }

    private function testTwilio(string $sid, string $token): string
    {
        $this->need(['Account SID' => $sid, 'Auth Token' => $token]);
        $base = rtrim(Settings::get('twilio_api_base', 'https://api.twilio.com'), '/') ?: 'https://api.twilio.com';
        $res = Http::request('GET', $base . '/2010-04-01/Accounts/' . rawurlencode($sid) . '.json', ['Authorization: Basic ' . base64_encode($sid . ':' . $token), 'Accept: application/json'], null, 20);
        if ($res['status'] === 401 || $res['status'] === 404) {
            throw new \RuntimeException('Twilio did not accept the Account SID and Auth Token.');
        }
        if ($res['status'] >= 400) {
            throw new \RuntimeException('Twilio answered HTTP ' . $res['status'] . ': ' . (string) ($res['json']['message'] ?? ''));
        }
        $status = (string) ($res['json']['status'] ?? 'active');
        if ($status !== 'active') {
            throw new \RuntimeException('Twilio accepted the details, but the account is ' . $status . '.');
        }
        return 'Connected to Twilio account "' . (string) ($res['json']['friendly_name'] ?? $sid) . '".';
    }

    /** TikTok gives an app-only token for a correct client key and secret. */
    private function testTikTok(string $key, string $secret): string
    {
        $this->need(['Client key' => $key, 'Client secret' => $secret]);
        $res = Http::request('POST', rtrim(\App\Core\Env::get('TIKTOK_API_BASE', 'https://open.tiktokapis.com'), '/') . '/v2/oauth/token/', ['Content-Type: application/x-www-form-urlencoded', 'Cache-Control: no-cache'],
            http_build_query(['client_key' => $key, 'client_secret' => $secret, 'grant_type' => 'client_credentials']), 20);
        if ($res['status'] < 300 && !empty($res['json']['access_token'])) {
            return 'TikTok accepted the client key and secret.';
        }
        $why = (string) ($res['json']['error_description'] ?? $res['json']['error'] ?? 'HTTP ' . $res['status']);
        throw new \RuntimeException('TikTok did not accept the client key and secret: ' . rtrim($why, '.') . '.');
    }

    private function testMeta(string $appId, string $secret): string
    {
        $this->need(['App ID' => $appId, 'App secret' => $secret]);
        $res = Http::request('GET', 'https://graph.facebook.com/oauth/access_token?' . http_build_query(['client_id' => $appId, 'client_secret' => $secret, 'grant_type' => 'client_credentials']), [], null, 20);
        if ($res['status'] >= 400 || empty($res['json']['access_token'])) {
            throw new \RuntimeException('Meta did not accept the App ID and secret: ' . (string) ($res['json']['error']['message'] ?? 'HTTP ' . $res['status']));
        }
        return 'Meta accepted the App ID and secret.';
    }

    /**
     * Checks a client ID and secret without a real sign-in: we ask for a token with a made-up code.
     * A wrong ID or secret is refused as "invalid_client"; correct ones get past that and are refused only for the code.
     */
    private function testOAuthClient(string $label, string $endpoint, string $id, string $secret, string $redirect, bool $basic): string
    {
        $this->need(["$label client ID" => $id, "$label client secret" => $secret]);
        $params = ['grant_type' => 'authorization_code', 'code' => 'connection-test', 'redirect_uri' => $redirect];
        $headers = ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'];
        if ($basic) {
            $headers[] = 'Authorization: Basic ' . base64_encode($id . ':' . $secret);
            $params += ['client_id' => $id, 'code_verifier' => 'connection-test-verifier-0000000000000000000'];
        } else {
            $params += ['client_id' => $id, 'client_secret' => $secret];
        }
        $res = Http::request('POST', $endpoint, $headers, http_build_query($params), 20);
        $err = (string) ($res['json']['error'] ?? '');
        $desc = (string) ($res['json']['error_description'] ?? '');
        if ($res['status'] < 300) {
            return "$label accepted the client ID and secret.";
        }
        // Refused only because of our made-up code: the ID and secret got through. LinkedIn says this with HTTP 401,
        // so read the message before the status.
        $codeOnly = in_array($err, ['invalid_grant'], true)
            || preg_match('/authori[sz]ation code|code verifier|code (was )?(not found|invalid|expired)|value passed for the authorization code/i', $desc);
        $badClient = $err === 'invalid_client' || preg_match('/client authentication failed|invalid client|client.*(secret|credentials).*(invalid|wrong)|AADSTS7000215|AADSTS700016/i', $desc);
        if ($codeOnly && !$badClient) {
            return "$label accepted the client ID and secret.";
        }
        if ($badClient || $err === 'unauthorized_client' || $res['status'] === 401) {
            throw new \RuntimeException("$label did not accept the client ID and secret" . ($desc !== '' ? ': ' . mb_strimwidth($desc, 0, 160, '...') : '.'));
        }
        if (in_array($err, ['invalid_grant', 'invalid_request'], true)) {
            return "$label accepted the client ID and secret.";
        }
        throw new \RuntimeException("$label answered HTTP {$res['status']}" . ($desc !== '' ? ': ' . mb_strimwidth($desc, 0, 160, '...') : '.'));
    }
}
