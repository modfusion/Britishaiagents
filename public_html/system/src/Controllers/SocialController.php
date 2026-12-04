<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Http;
use App\Core\Log;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\AI;
use App\Services\Catalog;
use App\Services\Entitlements;
use App\Services\SocialAccounts;
use App\Services\SocialEngine;

/**
 * Workspace for any agent of kind "social_media".
 * Customers use it at /app/agents/{slug}; our own team uses it at /admin/marketing/{slug}.
 */
final class SocialController
{
    /** Resolve who is using the workspace and what they are allowed to do. */
    private function ctx(string $slug, ?bool $admin = null): array
    {
        $agent = Catalog::agent($slug, false);
        if (!$agent || $agent['kind'] !== 'social_media') {
            throw new HttpException(404);
        }
        if ($admin ?? str_starts_with(Request::path(), '/admin')) {
            $user = Auth::require();
            return [
                'agent' => $agent, 'ownerType' => 'internal', 'ownerId' => 0, 'ownerKey' => 'internal',
                'limits' => ['brands' => 100, 'posts_per_month' => 100000, 'plan' => 'Internal'],
                'base' => '/admin/marketing/' . $slug, 'layout' => 'admin', 'user' => $user,
            ];
        }
        $c = CustomerAuth::require();
        $limits = Entitlements::forAgent((int) $c['id'], (int) $agent['id']);
        if (!$limits) {
            Session::flash('error', 'Your plan does not include ' . $agent['name'] . '. Choose a plan to start.');
            redirect('/pricing#' . $slug);
        }
        return [
            'agent' => $agent, 'ownerType' => 'customer', 'ownerId' => (int) $c['id'], 'ownerKey' => 'c' . $c['id'],
            'limits' => $limits, 'base' => '/app/agents/' . $slug, 'layout' => 'app', 'customer' => $c,
        ];
    }

    private function show(array $ctx, string $view, array $data): void
    {
        $data += ['ctx' => $ctx, 'base' => $ctx['base'], 'agent' => $ctx['agent']];
        if ($ctx['layout'] === 'admin') {
            echo View::render($view, $data + ['user' => $ctx['user']], 'layouts/admin');
        } else {
            AppController::render($view, $data);
        }
    }

    private function brands(array $ctx): array
    {
        return DB::select('SELECT * FROM brands WHERE owner_type = ? AND owner_id = ? AND agent_id = ? ORDER BY created_at', [$ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]);
    }

    private function brand(array $ctx, string $id): array
    {
        $b = DB::first('SELECT * FROM brands WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', [(int) $id, $ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]);
        return $b ?? throw new HttpException(404);
    }

    private function post(array $ctx, string $id): array
    {
        $p = DB::first('SELECT p.* FROM posts p JOIN brands b ON b.id = p.brand_id WHERE p.id = ? AND b.owner_type = ? AND b.owner_id = ? AND b.agent_id = ?', [(int) $id, $ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]);
        return $p ?? throw new HttpException(404);
    }

    public function index(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $brands = $this->brands($ctx);
        if (count($brands) === 1 && Request::query('all') === '') {
            redirect($ctx['base'] . '/brands/' . $brands[0]['id']);
        }
        $this->show($ctx, 'social/index', [
            'title' => $ctx['agent']['name'] . ', ' . role_text($ctx['agent']['role']),
            'brands' => $brands,
            'used' => Entitlements::usage($ctx['ownerKey'], 'posts'),
        ]);
    }

    private function brandInput(): array
    {
        $platforms = array_values(array_intersect((array) ($_POST['platforms'] ?? []), array_keys(SocialEngine::PLATFORMS)));
        $d = [];
        $presets = content('brand-presets');
        $d['brand_type'] = isset($presets['types'][(string) Request::input('brand_type')]) ? (string) Request::input('brand_type') : 'business';
        $d['sector'] = isset($presets['sectors'][(string) Request::input('sector')]) ? (string) Request::input('sector') : null;
        $d['seo_keywords'] = mb_substr(trim(preg_replace('/\s+/', ' ', (string) Request::input('seo_keywords'))), 0, 1000) ?: null;
        foreach (['name', 'website', 'industry', 'location', 'audience', 'services', 'voice', 'avoid', 'webhook_url', 'themes'] as $f) {
            $d[$f] = trim((string) ($_POST[$f] ?? ''));
        }
        $d['platforms'] = implode(',', $platforms);
        $d['posts_per_week'] = max(1, min(21, (int) ($_POST['posts_per_week'] ?? 5)));
        $d['autopilot'] = !empty($_POST['autopilot']) ? 1 : 0;
        $d['autopilot_day'] = max(1, min(7, (int) ($_POST['autopilot_day'] ?? 1)));
        $d['auto_schedule'] = !empty($_POST['auto_schedule']) ? 1 : 0;
        $color = strtoupper(trim((string) ($_POST['brand_color'] ?? '')));
        $d['brand_color'] = preg_match('/^#[0-9A-F]{6}$/', $color) ? $color : null;
        $d['images'] = !empty($_POST['images']) ? 1 : 0;
        foreach (['phone' => 40, 'email' => 190, 'tagline' => 120] as $f => $max) {
            $d[$f] = mb_substr(trim((string) ($_POST[$f] ?? '')), 0, $max);
        }
        $accent = strtoupper(trim((string) ($_POST['accent_color'] ?? '')));
        $d['accent_color'] = empty($_POST['use_accent']) ? null : (preg_match('/^#[0-9A-F]{6}$/', $accent) ? $accent : null);
        $tpl = (string) ($_POST['template'] ?? 'rotate');
        $d['template'] = isset(\App\Services\PostImage::CHOICES[$tpl]) ? $tpl : 'rotate';
        $d['contact_in_text'] = !empty($_POST['contact_in_text']) ? 1 : 0;
        return $d;
    }

    private function validateBrand(array $d, string $back): void
    {
        $v = (new Validator($d))
            ->required('name', 'Enter the business or brand name.')
            ->max('name', 150, 'Keep the name under 150 characters.')
            ->required('services', 'Describe what the business offers, so posts stay relevant.')
            ->check($d['platforms'] !== '', 'platforms', 'Choose at least one platform.')
            ->check($d['webhook_url'] === '' || (bool) preg_match('#^https://#', $d['webhook_url']), 'webhook_url', 'The publishing webhook must start with https://')
            ->check($d['email'] === '' || (bool) filter_var($d['email'], FILTER_VALIDATE_EMAIL), 'email', 'Enter a valid email address, such as info@yourcompany.co.uk.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $d + ['platforms_arr' => explode(',', $d['platforms']), '_posted' => 1]);
            redirect($back);
        }
    }

    public function createBrand(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (count($this->brands($ctx)) >= (int) $ctx['limits']['brands']) {
            Session::flash('error', 'Your plan includes ' . $ctx['limits']['brands'] . ' brand' . ($ctx['limits']['brands'] == 1 ? '' : 's') . '. Upgrade to add more.');
            redirect($ctx['base'] . '?all=1');
        }
        $d = $this->brandInput();
        $this->validateBrand($d, $ctx['base'] . '?all=1#new');
        $id = DB::insert('brands', $d + ['owner_type' => $ctx['ownerType'], 'owner_id' => $ctx['ownerId'], 'agent_id' => $ctx['agent']['id'], 'created_at' => now(), 'updated_at' => now()]);
        $problem = $this->saveMedia(DB::first('SELECT * FROM brands WHERE id = ?', [$id]));
        Session::flash('status', $d['name'] . ' is set up. Generate your first week of posts.');
        if ($problem) {
            Session::flash('error', $problem);
        }
        redirect($ctx['base'] . '/brands/' . $id);
    }

    public function brandBoard(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $brand = $this->brand($ctx, $id);
        SocialEngine::redrawLost((int) $brand['id']);
        $status = Request::query('status');
        $status = isset(SocialEngine::STATUSES[$status]) ? $status : '';
        $platform = Request::query('platform');
        $platform = isset(SocialEngine::PLATFORMS[$platform]) ? $platform : '';
        // Status condition (shared by the platform counts) and the platform condition.
        $statusSql = $status !== '' ? ' AND status = ?' : " AND status != 'rejected'";
        $statusParams = $status !== '' ? [$status] : [];
        $where = 'brand_id = ?' . $statusSql . ($platform !== '' ? ' AND platform = ?' : '');
        $params = array_merge([$brand['id']], $statusParams, $platform !== '' ? [$platform] : []);
        $posts = DB::select("SELECT * FROM posts WHERE $where ORDER BY COALESCE(scheduled_for, created_at) ASC, id ASC", $params);
        $counts = [];
        foreach (DB::select('SELECT status, COUNT(*) c FROM posts WHERE brand_id = ?' . ($platform !== '' ? ' AND platform = ?' : '') . ' GROUP BY status', array_merge([$brand['id']], $platform !== '' ? [$platform] : [])) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        $platformCounts = [];
        foreach (DB::select('SELECT platform, COUNT(*) c FROM posts WHERE brand_id = ?' . $statusSql . ' GROUP BY platform', array_merge([$brand['id']], $statusParams)) as $r) {
            $platformCounts[$r['platform']] = (int) $r['c'];
        }
        $connected = [];
        foreach (array_keys(SocialEngine::PLATFORMS) as $pk) {
            $connected[$pk] = (bool) \App\Services\SocialAccounts::account((int) $brand['id'], $pk);
        }
        $this->show($ctx, 'social/board', [
            'title' => $brand['name'],
            'brand' => $brand,
            'brands' => $this->brands($ctx),
            'posts' => $posts,
            'counts' => $counts,
            'filter' => $status,
            'platform' => $platform,
            'platformCounts' => $platformCounts,
            'connected' => $connected,
            'used' => Entitlements::usage($ctx['ownerKey'], 'posts'),
            'aiReady' => AI::configured(),
            'notes' => \App\Services\AgentChat::notes('brand', (int) $brand['id']),
        ]);
    }

    public function brandSettings(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $brand = $this->brand($ctx, $id);
        $this->show($ctx, 'social/settings', ['title' => 'Brand settings', 'brand' => $brand,
            'accounts' => SocialAccounts::forBrand((int) $brand['id']), 'available' => SocialAccounts::available()]);
    }

    // ------------------------------------------------------------ talk to the agent

    public function chat(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        if (!RateLimiter::hit('chat:' . $ctx['ownerKey'], 40, 3600)) {
            Session::flash('error', 'That is a lot of messages in an hour. Please try again shortly.');
        } elseif (trim((string) Request::input('message')) !== '') {
            \App\Services\AgentChat::ask('brand', 'brands', $brand, $ctx['agent'], $ctx['ownerType'], $ctx['ownerId'], (string) Request::input('message'), $ctx['ownerType'] === 'internal' ? 'Our team' : ($ctx['customer']['name'] . ' (' . $ctx['customer']['email'] . ')'));
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '#talk');
    }

    public function chatUndo(string $slug, string $id, string $nid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        Session::flash(\App\Services\AgentChat::undo('brand', 'brands', $brand, (int) $nid) ? 'status' : 'error', 'Change undone.');
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '#talk');
    }

    // ------------------------------------------------------------ connected accounts

    /** Start the platform's own sign-in. Facebook and Instagram share one Meta sign-in. */
    public function connect(string $slug, string $id, string $platform): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $provider = in_array($platform, ['facebook', 'instagram'], true) ? 'meta' : $platform;
        if (!isset(SocialAccounts::PLATFORMS[$platform]) || empty(SocialAccounts::available()[$platform])) {
            Session::flash('error', $ctx['layout'] === 'admin' ? 'Add the ' . SocialAccounts::PLATFORMS[$platform] . ' app keys in Integrations first.' : 'Connecting ' . (SocialAccounts::PLATFORMS[$platform] ?? 'this platform') . ' is not switched on yet. We have been notified.');
            redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
        }
        $state = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        Session::put('oauth', ['state' => $state, 'verifier' => $verifier, 'provider' => $provider, 'platform' => $platform,
            'brand' => (int) $brand['id'], 'slug' => $slug, 'base' => $ctx['base'], 'owner' => $ctx['ownerType'] . ':' . $ctx['ownerId'], 'at' => time()]);
        redirect(SocialAccounts::authUrl($provider, $state, $verifier));
    }

    /** Back from the platform's sign-in page. */
    public function callback(string $provider): void
    {
        $o = Session::get('oauth');
        Session::forget('oauth');
        if (!is_array($o) || $o['provider'] !== $provider || !hash_equals((string) $o['state'], (string) Request::query('state')) || time() - (int) $o['at'] > 1800) {
            Session::flash('error', 'The sign-in link expired. Press Connect again.');
            redirect(is_array($o) ? $o['base'] . '/brands/' . $o['brand'] . '/settings' : '/');
        }
        $ctx = $this->ctx((string) $o['slug'], str_starts_with((string) $o['base'], '/admin'));
        $back = $ctx['base'] . '/brands/' . (int) $o['brand'] . '/settings';
        if ($ctx['ownerType'] . ':' . $ctx['ownerId'] !== $o['owner']) {
            throw new HttpException(403);
        }
        $brand = $this->brand($ctx, (string) $o['brand']);
        if (Request::query('error') !== '' || Request::query('code') === '') {
            Session::flash('error', 'Connection cancelled. Nothing was changed.');
            redirect($back);
        }
        try {
            $found = SocialAccounts::finish($provider, Request::query('code'), (string) $o['verifier']);
        } catch (\Throwable $e) {
            Log::error('Social connect failed: ' . $e->getMessage());
            Session::flash('error', $e->getMessage());
            redirect($back);
        }
        $wanted = array_values(array_filter($found, fn($c) => $c['platform'] === $o['platform']));
        if (!$wanted) {
            $granted = SocialAccounts::$metaGranted;
            $missing = array_values(array_diff(['instagram_basic', 'instagram_content_publish'], $granted));
            Session::flash('error', $o['platform'] === 'instagram'
                ? ($granted && $missing
                    ? 'Facebook did not give permission for Instagram (' . implode(', ', $missing) . '). Facebook gave only: ' . implode(', ', $granted) . '. Add the missing ones to the Facebook Login for Business configuration ' . \App\Core\Settings::get('meta_config_id') . ' in your Meta app, and tick your Instagram account when Facebook asks, then connect again.'
                    : 'No Instagram account came back with your Facebook Page. Connect again and, on the Facebook screen that asks which Instagram accounts to share, tick yours. If it is not listed: in Meta Business Suite open Settings > Instagram accounts and connect it to the Page (an Instagram Business or Creator account is needed).')
                : 'No account was found to connect.');
            redirect($back);
        }
        if (count($wanted) === 1) {
            SocialAccounts::save((int) $brand['id'], $wanted[0]);
            Session::flash('status', SocialAccounts::PLATFORMS[$o['platform']] . ' connected: ' . $wanted[0]['name'] . '. Scheduled posts now go straight there.');
            redirect($back);
        }
        foreach ($wanted as &$w) {
            $w['token'] = \App\Core\Crypt::encrypt($w['token']);
            $w['refresh_token'] = $w['refresh_token'] ? \App\Core\Crypt::encrypt($w['refresh_token']) : null;
        }
        Session::put('oauth_choices', ['brand' => (int) $brand['id'], 'platform' => $o['platform'], 'items' => $wanted, 'at' => time()]);
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/connect/choose');
    }

    public function chooseForm(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $brand = $this->brand($ctx, $id);
        $c = Session::get('oauth_choices');
        if (!is_array($c) || (int) $c['brand'] !== (int) $brand['id']) {
            redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
        }
        $this->show($ctx, 'social/choose', ['title' => 'Choose where to post', 'brand' => $brand, 'choices' => $c]);
    }

    public function choose(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $c = Session::get('oauth_choices');
        $i = (int) Request::input('choice', '-1');
        if (!is_array($c) || (int) $c['brand'] !== (int) $brand['id'] || !isset($c['items'][$i]) || time() - (int) $c['at'] > 1800) {
            Session::flash('error', 'That choice expired. Press Connect again.');
            redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
        }
        $pick = $c['items'][$i];
        $pick['token'] = \App\Core\Crypt::decrypt($pick['token']);
        $pick['refresh_token'] = $pick['refresh_token'] ? \App\Core\Crypt::decrypt($pick['refresh_token']) : null;
        SocialAccounts::save((int) $brand['id'], $pick);
        Session::forget('oauth_choices');
        Session::flash('status', SocialAccounts::PLATFORMS[$pick['platform']] . ' connected: ' . $pick['name'] . '. Scheduled posts now go straight there.');
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
    }

    /** TikTok asks each creator to choose who can see posts; it is saved per brand. */
    public function tiktokPrivacy(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $acc = SocialAccounts::account((int) $brand['id'], 'tiktok');
        $level = (string) Request::input('privacy');
        if ($acc && SocialAccounts::setTikTokPrivacy((int) $acc['id'], $level)) {
            Session::flash('status', 'TikTok posts will be visible to: ' . SocialAccounts::TIKTOK_PRIVACY[$level] . '.');
        } else {
            Session::flash('error', 'Choose one of the options TikTok offers for this account.');
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings#accounts');
    }

    public function disconnect(string $slug, string $id, string $aid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        DB::run('DELETE FROM social_accounts WHERE id = ? AND brand_id = ?', [(int) $aid, $brand['id']]);
        Session::flash('status', 'Disconnected. Nothing will be posted there until you connect it again.');
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
    }

    public function postImage(string $slug, string $pid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $post = $this->post($ctx, $pid);
        $brand = DB::first('SELECT * FROM brands WHERE id = ?', [$post['brand_id']]);
        $headline = trim((string) Request::input('headline'));
        if ($headline !== '') {
            DB::update('posts', ['headline' => mb_substr($headline, 0, 160)], 'id = :id', ['id' => $post['id']]);
        }
        if (Request::input('subline') !== null) {
            DB::update('posts', [
                'subline' => mb_substr(trim((string) Request::input('subline')), 0, 200) ?: null,
                'points' => mb_substr(trim((string) Request::input('points')), 0, 500) ?: null,
                'accent' => mb_substr(trim((string) Request::input('accent')), 0, 120) ?: null,
                'cta' => mb_substr(trim((string) Request::input('cta')), 0, 40) ?: null,
            ], 'id = :id', ['id' => $post['id']]);
        }
        // A photo for this post only (else the brand photos take turns).
        if (Request::input('remove_photo') === '1' && !empty($post['photo_path'])) {
            \App\Services\Media::delete($post['photo_path']);
            DB::update('posts', ['photo_path' => null], 'id = :id', ['id' => $post['id']]);
        }
        if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $new = \App\Services\PostImage::storeUpload($_FILES['photo'], (int) $post['brand_id'], 'photo');
                \App\Services\Media::delete($post['photo_path'] ?? null);
                DB::update('posts', ['photo_path' => $new], 'id = :id', ['id' => $post['id']]);
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }
        }
        $tpl = (string) Request::input('template');
        if (isset(\App\Services\PostImage::TEMPLATES[$tpl])) {
            DB::update('posts', ['template' => $tpl], 'id = :id', ['id' => $post['id']]);
        }
        if (Request::input('remove') === '1') {
            \App\Services\PostImage::delete($post['image_path']);
            DB::update('posts', ['image_path' => null, 'updated_at' => now()], 'id = :id', ['id' => $post['id']]);
            Session::flash('status', 'Picture removed. This post goes out as text only.');
        } else {
            SocialEngine::refreshImage((int) $post['id'], $brand);
            Session::flash('status', 'Picture updated.');
        }
        redirect($ctx['base'] . '/brands/' . $post['brand_id'] . '?status=' . $post['status'] . '#post-' . $post['id']);
    }

    public function saveBrand(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $d = $this->brandInput();
        $this->validateBrand($d, $ctx['base'] . '/brands/' . $brand['id'] . '/settings');
        DB::update('brands', $d + ['updated_at' => now()], 'id = :id', ['id' => $brand['id']]);
        $problem = $this->saveMedia(DB::first('SELECT * FROM brands WHERE id = ?', [$brand['id']]));
        $msg = 'Brand settings saved.';
        if (!empty($_POST['redraw'])) {
            $fresh = DB::first('SELECT * FROM brands WHERE id = ?', [$brand['id']]);
            $upcoming = DB::select("SELECT id FROM posts WHERE brand_id = ? AND status IN ('draft', 'approved', 'scheduled') AND image_path IS NOT NULL ORDER BY scheduled_for LIMIT 40", [$brand['id']]);
            foreach ($upcoming as $u) {
                SocialEngine::refreshImage((int) $u['id'], $fresh);
            }
            $msg .= ' ' . count($upcoming) . ' upcoming picture' . (count($upcoming) === 1 ? '' : 's') . ' redrawn.';
        }
        Session::flash('status', $msg);
        if ($problem) {
            Session::flash('error', $problem);
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
    }

    /** Logo and photo uploads from the brand form. Returns a problem message, or null. */
    private function saveMedia(array $brand): ?string
    {
        $problem = null;
        $photos = json_decode((string) ($brand['photos'] ?? ''), true) ?: [];
        $logo = $brand['logo_path'];
        if (!empty($_POST['remove_logo']) && $logo) {
            \App\Services\PostImage::delete($logo);
            $logo = null;
        }
        foreach ((array) ($_POST['remove_photos'] ?? []) as $rm) {
            if (($k = array_search($rm, $photos, true)) !== false) {
                \App\Services\PostImage::delete($photos[$k]);
                unset($photos[$k]);
            }
        }
        try {
            if (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $new = \App\Services\PostImage::storeUpload($_FILES['logo'], (int) $brand['id'], 'logo');
                \App\Services\PostImage::delete($logo);
                $logo = $new;
            }
            $files = $_FILES['photos'] ?? null;
            if ($files && is_array($files['name'])) {
                foreach (array_keys($files['name']) as $i) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if (count($photos) >= 12) {
                        $problem = 'You can keep up to 12 photos. Remove some to add more.';
                        break;
                    }
                    $photos[] = \App\Services\PostImage::storeUpload(['name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]], (int) $brand['id'], 'photo');
                }
            }
        } catch (\Throwable $e) {
            $problem = $e->getMessage();
        }
        DB::update('brands', ['logo_path' => $logo, 'photos' => $photos ? json_encode(array_values($photos)) : null], 'id = :id', ['id' => $brand['id']]);
        return $problem;
    }

    public function deleteBrand(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        DB::run('DELETE FROM posts WHERE brand_id = ?', [$brand['id']]);
        DB::run('DELETE FROM brands WHERE id = ?', [$brand['id']]);
        DB::run('DELETE FROM media WHERE brand_id = ?', [$brand['id']]); // its logo, photos and posters
        Session::flash('status', $brand['name'] . ' and its posts were deleted.');
        redirect($ctx['base'] . '?all=1');
    }

    public function generate(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $count = max(1, min(21, (int) ($_POST['count'] ?? $brand['posts_per_week'])));
        $left = (int) $ctx['limits']['posts_per_month'] - Entitlements::usage($ctx['ownerKey'], 'posts');
        if ($left <= 0) {
            Session::flash('error', 'You have used this month\'s ' . $ctx['limits']['posts_per_month'] . ' posts. Your allowance resets on the 1st, or you can upgrade your plan.');
            redirect($ctx['base'] . '/brands/' . $brand['id']);
        }
        $count = min($count, $left);
        if (!RateLimiter::hit('gen:' . $ctx['ownerKey'], 20, 3600)) {
            Session::flash('error', 'You have generated a lot of content in the last hour. Try again shortly.');
            redirect($ctx['base'] . '/brands/' . $brand['id']);
        }
        try {
            @set_time_limit(180);
            $tpl = (string) ($_POST['template'] ?? '');
            $tpl = isset(\App\Services\PostImage::CHOICES[$tpl]) ? $tpl : (string) ($brand['template'] ?? 'rotate');
            if ($tpl !== ($brand['template'] ?? '')) {
                DB::update('brands', ['template' => $tpl], 'id = :id', ['id' => $brand['id']]); // remembered for next week
            }
            $n = SocialEngine::generate($brand, (string) $ctx['agent']['instructions'], $count, mb_substr(trim((string) ($_POST['focus'] ?? '')), 0, 500), $tpl);
            Entitlements::addUsage($ctx['ownerKey'], 'posts', $n);
            Session::flash('status', $ctx['agent']['name'] . ' drafted ' . $n . ' post' . ($n === 1 ? '' : 's') . '. Review and approve them below.');
        } catch (\Throwable $e) {
            Log::error('Generate failed: ' . $e->getMessage());
            Session::flash('error', $e->getMessage());
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '?status=draft');
    }

    public function updatePost(string $slug, string $pid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $post = $this->post($ctx, $pid);
        $action = (string) ($_POST['action'] ?? 'save');
        $upd = ['updated_at' => now()];
        $content = trim((string) ($_POST['content'] ?? $post['content']));
        if ($content !== '') {
            $upd['content'] = $content;
        }
        if (isset($_POST['hashtags'])) {
            $upd['hashtags'] = mb_substr(trim((string) $_POST['hashtags']), 0, 500) ?: null;
        }
        if (isset($_POST['platform']) && isset(SocialEngine::PLATFORMS[$_POST['platform']])) {
            $upd['platform'] = $_POST['platform'];
        }
        if (!empty($_POST['scheduled_for'])) {
            $ts = strtotime((string) $_POST['scheduled_for']);
            if ($ts) {
                $upd['scheduled_for'] = date('Y-m-d H:i:s', $ts);
            }
        }
        $msg = 'Post saved.';
        switch ($action) {
            case 'approve':
                $upd['status'] = 'approved';
                $msg = 'Post approved.';
                break;
            case 'schedule':
                $upd['status'] = 'scheduled';
                $upd['publish_error'] = null;
                $msg = $this->scheduleNote((int) $post['brand_id'], $upd['platform'] ?? $post['platform'], $upd['scheduled_for'] ?? $post['scheduled_for'], 1);
                break;
            case 'published':
                $upd['status'] = 'published';
                $upd['published_at'] = now();
                $msg = 'Marked as published.';
                break;
            case 'reject':
                $upd['status'] = 'rejected';
                $msg = 'Post rejected. Find it under the Rejected filter.';
                break;
            case 'draft':
                $upd['status'] = 'draft';
                $msg = 'Moved back to drafts.';
                break;
        }
        DB::update('posts', $upd, 'id = :id', ['id' => $post['id']]);
        Session::flash('status', $msg);
        redirect($ctx['base'] . '/brands/' . $post['brand_id'] . $this->filterQuery() . '#post-' . $post['id']);
    }

    /** ?status=…&platform=… from the hidden fields, so the board stays filtered after an action. */
    private function filterQuery(): string
    {
        $q = [];
        $st = (string) Request::input('return_status');
        if (isset(SocialEngine::STATUSES[$st])) {
            $q['status'] = $st;
        }
        $pl = (string) Request::input('return_platform');
        if (isset(SocialEngine::PLATFORMS[$pl])) {
            $q['platform'] = $pl;
        }
        return $q ? '?' . http_build_query($q) : '';
    }

    /** What happens to scheduled posts: posted to the connected account, sent to the webhook, or nothing yet. */
    private function scheduleNote(int $brandId, string $platform, ?string $when, int $n): string
    {
        $name = SocialEngine::PLATFORMS[$platform] ?? $platform;
        $what = $n === 1 ? 'Post scheduled' : "$n posts scheduled";
        if (\App\Services\SocialAccounts::account($brandId, $platform)) {
            return $what . ($n === 1 && $when ? ' for ' . uk_date($when, true) : '') . '. ' . ($n === 1 ? 'It' : 'They') . " will be posted to $name automatically.";
        }
        $hook = (string) DB::value('SELECT webhook_url FROM brands WHERE id = ?', [$brandId]);
        if ($hook !== '') {
            return "$what. " . ($n === 1 ? 'It' : 'They') . ' will be sent to your publishing webhook at the set time.';
        }
        return "$what, but $name is not connected yet. Connect $name in brand settings so it posts automatically, or copy the text and mark it as published.";
    }

    /** Approve or schedule every post in the current view (for example all Instagram drafts). */
    public function bulkPosts(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        $action = (string) Request::input('bulk');
        $platform = (string) Request::input('return_platform');
        $status = (string) Request::input('return_status');
        $from = $action === 'approve' ? ['draft'] : ['draft', 'approved'];
        if (isset(SocialEngine::STATUSES[$status])) {
            $from = array_values(array_intersect($from, [$status]));
        }
        $n = 0;
        if ($from && in_array($action, ['approve', 'schedule'], true)) {
            $sql = 'SELECT * FROM posts WHERE brand_id = ? AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')';
            $params = array_merge([$brand['id']], $from);
            if (isset(SocialEngine::PLATFORMS[$platform])) {
                $sql .= ' AND platform = ?';
                $params[] = $platform;
            }
            foreach (DB::select($sql, $params) as $p) {
                $upd = ['status' => $action === 'approve' ? 'approved' : 'scheduled', 'updated_at' => now()];
                if ($action === 'schedule') {
                    $upd['publish_error'] = null;
                    if (empty($p['scheduled_for']) || strtotime($p['scheduled_for']) < time()) {
                        $upd['scheduled_for'] = date('Y-m-d H:i:s', strtotime('+1 hour')); // a past date would post straight away
                    }
                }
                DB::update('posts', $upd, 'id = :id', ['id' => $p['id']]);
                $n++;
            }
        }
        $label = isset(SocialEngine::PLATFORMS[$platform]) ? SocialEngine::PLATFORMS[$platform] . ' ' : '';
        if ($n === 0) {
            Session::flash('status', 'There were no ' . $label . 'posts to ' . ($action === 'approve' ? 'approve' : 'schedule') . ' here.');
        } elseif ($action === 'approve') {
            Session::flash('status', "$n {$label}post" . ($n === 1 ? '' : 's') . ' approved.');
        } elseif ($label !== '') {
            Session::flash('status', $this->scheduleNote((int) $brand['id'], $platform, null, $n));
        } else {
            Session::flash('status', "$n post" . ($n === 1 ? '' : 's') . ' scheduled. Posts for platforms that are connected go out automatically at their times.');
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . $this->filterQuery());
    }

    public function rewritePost(string $slug, string $pid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $post = $this->post($ctx, $pid);
        $brand = DB::first('SELECT * FROM brands WHERE id = ?', [$post['brand_id']]);
        try {
            $new = SocialEngine::rewrite($post, $brand, (string) $ctx['agent']['instructions'], mb_substr(trim((string) ($_POST['request'] ?? '')), 0, 300));
            if ($new !== '') {
                DB::update('posts', ['content' => $new, 'status' => 'draft', 'updated_at' => now()], 'id = :id', ['id' => $post['id']]);
            }
            Session::flash('status', 'Post rewritten. Check it and approve when ready.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect($ctx['base'] . '/brands/' . $post['brand_id'] . '#post-' . $post['id']);
    }

    public function deletePost(string $slug, string $pid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $post = $this->post($ctx, $pid);
        DB::run('DELETE FROM posts WHERE id = ?', [$post['id']]);
        \App\Services\Media::delete($post['image_path'] ?? null);
        \App\Services\Media::delete($post['photo_path'] ?? null);
        Session::flash('status', 'Post deleted.');
        redirect($ctx['base'] . '/brands/' . $post['brand_id']);
    }

    public function testWebhook(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $brand = $this->brand($ctx, $id);
        if (!$brand['webhook_url']) {
            Session::flash('error', 'Add a publishing webhook URL first.');
            redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
        }
        try {
            $res = Http::request('POST', $brand['webhook_url'], ['Content-Type: application/json'], json_encode([
                'test' => true, 'brand' => $brand['name'], 'platform' => 'linkedin',
                'text' => 'Test post from British AI Agents. You can delete this.', 'scheduled_for' => date('c'),
            ]), 15);
            Session::flash($res['status'] < 300 ? 'status' : 'error', $res['status'] < 300 ? 'Test sent. Check your automation received it.' : 'The webhook answered HTTP ' . $res['status'] . '.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect($ctx['base'] . '/brands/' . $brand['id'] . '/settings');
    }

    public function export(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $brand = $this->brand($ctx, $id);
        $rows = DB::select("SELECT scheduled_for, platform, status, topic, content, hashtags, image_idea FROM posts WHERE brand_id = ? AND status != 'rejected' ORDER BY scheduled_for", [$brand['id']]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($brand['name'])) . '-posts.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['scheduled_for', 'platform', 'status', 'topic', 'content', 'hashtags', 'image_idea']);
        foreach ($rows as $r) {
            fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r));
        }
        fclose($out);
    }
}
