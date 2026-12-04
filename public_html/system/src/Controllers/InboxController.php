<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Crypt;
use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Log;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\AI;
use App\Services\Catalog;
use App\Services\Entitlements;
use App\Services\InboxEngine;
use App\Services\MailOAuth;

/**
 * Workspace for agents powered by the Inbox engine (Ray).
 * Customers: /app/agents/{slug}/...   Our team: /admin/marketing/{slug}/...
 */
final class InboxController
{
    public const PRESETS = [
        '20i' => ['20i email (StackMail)', 'imap.stackmail.com', 993, 'ssl', 'smtp.stackmail.com', 465, 'ssl'],
        'gmail' => ['Gmail (app password)', 'imap.gmail.com', 993, 'ssl', 'smtp.gmail.com', 465, 'ssl'],
        'zoho' => ['Zoho Mail (UK/EU)', 'imap.zoho.eu', 993, 'ssl', 'smtp.zoho.eu', 465, 'ssl'],
        'fastmail' => ['Fastmail', 'imap.fastmail.com', 993, 'ssl', 'smtp.fastmail.com', 465, 'ssl'],
        'icloud' => ['iCloud Mail (app password)', 'imap.mail.me.com', 993, 'ssl', 'smtp.mail.me.com', 587, 'tls'],
        'other' => ['Other provider', '', 993, 'ssl', '', 465, 'ssl'],
    ];

    private function ctx(string $slug): array
    {
        $agent = Catalog::agent($slug, false);
        if (!$agent || $agent['kind'] !== 'inbox') {
            throw new HttpException(404);
        }
        if (str_starts_with(Request::path(), '/admin')) {
            $user = Auth::require();
            return ['agent' => $agent, 'ownerType' => 'internal', 'ownerId' => 0, 'ownerKey' => 'internal',
                'limits' => ['mailboxes' => 50, 'emails_per_month' => 1000000, 'plan' => 'Internal'],
                'base' => '/admin/marketing/' . $slug, 'layout' => 'admin', 'user' => $user];
        }
        $c = CustomerAuth::require();
        $limits = Entitlements::forAgent((int) $c['id'], (int) $agent['id']);
        if (!$limits) {
            Session::flash('error', 'Your plan does not include ' . $agent['name'] . '. Choose a plan to start.');
            redirect('/pricing#' . $slug);
        }
        $limits += ['mailboxes' => 1, 'emails_per_month' => 500];
        return ['agent' => $agent, 'ownerType' => 'customer', 'ownerId' => (int) $c['id'], 'ownerKey' => 'c' . $c['id'],
            'limits' => $limits, 'base' => '/app/agents/' . $slug, 'layout' => 'app', 'customer' => $c];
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

    private function mailboxes(array $ctx): array
    {
        return DB::select('SELECT * FROM mailboxes WHERE owner_type = ? AND owner_id = ? AND agent_id = ? ORDER BY created_at', [$ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]);
    }

    private function mailbox(array $ctx, string $id): array
    {
        return DB::first('SELECT * FROM mailboxes WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', [(int) $id, $ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]) ?? throw new HttpException(404);
    }

    private function email(array $ctx, string $id): array
    {
        $e = DB::first('SELECT e.* FROM emails e JOIN mailboxes m ON m.id = e.mailbox_id WHERE e.id = ? AND m.owner_type = ? AND m.owner_id = ? AND m.agent_id = ?', [(int) $id, $ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]);
        return $e ?? throw new HttpException(404);
    }

    // ------------------------------------------------------------ mailboxes

    public function index(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $boxes = $this->mailboxes($ctx);
        if (count($boxes) === 1 && Request::query('all') === '') {
            redirect($ctx['base'] . '/mailboxes/' . $boxes[0]['id']);
        }
        $this->show($ctx, 'inbox/index', ['title' => $ctx['agent']['name'] . ', ' . role_text($ctx['agent']['role']), 'boxes' => $boxes, 'used' => Entitlements::usage($ctx['ownerKey'], 'emails'),
            'stats' => InboxEngine::draftStats(array_column($boxes, 'id'))]);
    }

    private function input(?array $existing): array
    {
        $d = [];
        foreach (['label', 'email', 'from_name', 'imap_host', 'smtp_host', 'username', 'about', 'tone', 'rules', 'signature'] as $f) {
            $d[$f] = trim((string) ($_POST[$f] ?? ''));
        }
        $d['email'] = strtolower($d['email']);
        $d['username'] = $d['username'] ?: $d['email'];
        $d['imap_port'] = (int) ($_POST['imap_port'] ?? 993);
        $d['smtp_port'] = (int) ($_POST['smtp_port'] ?? 465);
        $d['imap_enc'] = in_array($_POST['imap_enc'] ?? '', ['ssl', 'tls'], true) ? $_POST['imap_enc'] : 'ssl';
        $d['smtp_enc'] = in_array($_POST['smtp_enc'] ?? '', ['ssl', 'tls'], true) ? $_POST['smtp_enc'] : 'ssl';
        $d['auto_send'] = !empty($_POST['auto_send']) ? 1 : 0;
        $d['save_drafts'] = !empty($_POST['save_drafts']) ? 1 : 0;
        $d['digest'] = !empty($_POST['digest']) ? 1 : 0;
        $d['active'] = $existing ? (!empty($_POST['active']) ? 1 : 0) : 1;
        $pw = InboxEngine::cleanPassword((string) ($_POST['password'] ?? ''), $d['imap_host'] . ' ' . $d['email']);
        $d['password'] = $pw !== '' ? Crypt::encrypt($pw) : ($existing['password'] ?? '');
        $d['label'] = $d['label'] ?: $d['email'];
        $labels = [];
        foreach (preg_split('/\r?\n/', (string) ($_POST['labels_text'] ?? '')) as $line) {
            [$name, $rule] = array_pad(array_map('trim', explode(':', $line, 2)), 2, '');
            if ($name !== '') {
                $labels[] = ['name' => $name, 'rule' => $rule];
            }
        }
        $d['labels'] = json_encode(InboxEngine::labels(['labels' => json_encode($labels)]));
        $d['label_mode'] = in_array($_POST['label_mode'] ?? '', ['auto', 'folders', 'off'], true) ? $_POST['label_mode'] : 'auto';
        if (isset($_POST['_draft_controls'])) {
            // Which emails Ray drafts for, and how it writes (only when the form showed these settings).
            $allowed = array_diff(array_keys(InboxEngine::CATEGORIES), InboxEngine::NEVER_DRAFT);
            $d['draft_categories'] = implode(',', array_values(array_intersect($allowed, (array) ($_POST['draft_categories'] ?? []))));
            $d['send_categories'] = implode(',', array_values(array_intersect($allowed, (array) ($_POST['send_categories'] ?? []))));
            $d['draft_priority'] = array_key_exists($_POST['draft_priority'] ?? '', InboxEngine::PRIORITIES) ? $_POST['draft_priority'] : 'low';
            $d['reply_length'] = array_key_exists($_POST['reply_length'] ?? '', InboxEngine::LENGTHS) ? $_POST['reply_length'] : 'medium';
            $d['skip_senders'] = mb_substr(trim((string) ($_POST['skip_senders'] ?? '')), 0, 4000) ?: null;
            $d['use_voice'] = !empty($_POST['use_voice']) ? 1 : 0;
            $d['voice'] = mb_substr(trim((string) ($_POST['voice'] ?? '')), 0, 2000) ?: null;
        }
        return $d;
    }

    /** Work out a mailbox's server settings from its email address, so customers never see IMAP or SMTP. */
    public static function detect(string $email): array
    {
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        if ($domain === '') {
            return ['key' => null];
        }
        $direct = ['gmail.com' => 'gmail', 'googlemail.com' => 'gmail', 'icloud.com' => 'icloud', 'me.com' => 'icloud', 'mac.com' => 'icloud',
            'outlook.com' => 'microsoft', 'hotmail.com' => 'microsoft', 'hotmail.co.uk' => 'microsoft', 'live.com' => 'microsoft', 'live.co.uk' => 'microsoft',
            'zoho.com' => 'zoho', 'zohomail.eu' => 'zoho', 'fastmail.com' => 'fastmail'];
        $key = $direct[$domain] ?? null;
        if (!$key && function_exists('dns_get_record')) {
            $mx = strtolower(implode(' ', array_column(@dns_get_record($domain, DNS_MX) ?: [], 'target')));
            $key = match (true) {
                str_contains($mx, 'google.com') || str_contains($mx, 'googlemail.com') => 'gmail',
                str_contains($mx, 'stackmail.com') || str_contains($mx, '20i.com') => '20i',
                str_contains($mx, 'outlook.com') || str_contains($mx, 'office365') => 'microsoft',
                str_contains($mx, 'zoho') => 'zoho',
                str_contains($mx, 'messagingengine.com') => 'fastmail',
                str_contains($mx, 'icloud.com') => 'icloud',
                default => null,
            };
        }
        if ($key === 'microsoft') {
            return ['key' => 'microsoft'];
        }
        if ($key && isset(self::PRESETS[$key])) {
            $p = self::PRESETS[$key];
            return ['key' => $key, 'imap_host' => $p[1], 'imap_port' => $p[2], 'imap_enc' => $p[3], 'smtp_host' => $p[4], 'smtp_port' => $p[5], 'smtp_enc' => $p[6]];
        }
        return ['key' => 'guess', 'imap_host' => 'mail.' . $domain, 'imap_port' => 993, 'imap_enc' => 'ssl', 'smtp_host' => 'mail.' . $domain, 'smtp_port' => 465, 'smtp_enc' => 'ssl'];
    }

    private function validateAndTest(array &$d, string $back): void
    {
        $guessed = false;
        if ($d['imap_host'] === '' && $d['smtp_host'] === '' && filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $found = self::detect($d['email']);
            if ($found['key'] === 'microsoft') {
                Session::flash('errors', ['email' => MailOAuth::available()['microsoft']
                    ? 'Microsoft 365, Outlook and Hotmail mailboxes connect with the "Sign in with Microsoft" button above. No password needed.'
                    : 'Microsoft 365, Outlook and Hotmail mailboxes need "Sign in with Microsoft", which is not switched on yet. Please contact us and we will set it up.']);
                Session::flash('old', ['email' => $d['email'], 'label' => $d['label'], '_posted' => 1]);
                redirect($back);
            }
            $guessed = $found['key'] === 'guess';
            unset($found['key']);
            $d = array_merge($d, $found);
        }
        $v = (new Validator($d))
            ->required('email', 'Enter the email address.')
            ->email('email', 'Enter a valid email address.')
            ->required('imap_host', 'We could not find the server settings for this address. Open "Advanced settings" and enter them, or ask your email provider.')
            ->required('smtp_host', 'We could not find the server settings for this address. Open "Advanced settings" and enter them.')
            ->check($d['password'] !== '', 'password', 'Enter the mailbox password or app password.')
            ->check((bool) preg_match('/^[a-z0-9.-]+$/i', $d['imap_host'] . $d['smtp_host']), 'imap_host', 'Server names can only contain letters, numbers, dots and dashes.');
        if (!$v->fails()) {
            try {
                $t = InboxEngine::test($d);
                $_POST['_drafts'] = $t['drafts'];
            } catch (\Throwable $e) {
                $msg = $e->getMessage();
                if ($guessed && str_starts_with($msg, 'Could not connect')) {
                    $v->check(false, 'imap_host', 'We could not find the email server for this address automatically. Ask your email provider (or IT person) for the incoming and outgoing server names and enter them here.');
                    $d['imap_host'] = $d['smtp_host'] = '';
                    $msg = '';
                }
                if (str_contains($d['imap_host'], 'gmail') && stripos($msg, 'rejected') !== false) {
                    $msg = 'Gmail needs an app password, not your normal password. Open myaccount.google.com/apppasswords, create one called "British AI Agents" and paste the 16 letters here.';
                }
                if ($msg !== '') {
                    $v->check(false, 'password', 'Could not connect: ' . $msg);
                }
            }
        }
        if ($v->fails()) {
            $old = $_POST;
            unset($old['password'], $old['_token']);
            Session::flash('errors', $v->errors());
            Session::flash('old', $old + ['_posted' => 1]);
            redirect($back);
        }
    }

    public function newForm(string $slug): void
    {
        $ctx = $this->ctx($slug);
        if (count($this->mailboxes($ctx)) >= (int) $ctx['limits']['mailboxes']) {
            Session::flash('error', 'Your plan includes ' . $ctx['limits']['mailboxes'] . ' mailbox' . ($ctx['limits']['mailboxes'] == 1 ? '' : 'es') . '. Upgrade to add more.');
            redirect($ctx['base'] . '?all=1');
        }
        $this->show($ctx, 'inbox/connect', ['title' => 'Connect a mailbox', 'mb' => null, 'boxes' => $this->mailboxes($ctx)]);
    }

    public function create(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (count($this->mailboxes($ctx)) >= (int) $ctx['limits']['mailboxes']) {
            Session::flash('error', 'Your plan includes ' . $ctx['limits']['mailboxes'] . ' mailbox' . ($ctx['limits']['mailboxes'] == 1 ? '' : 'es') . '. Upgrade to add more.');
            redirect($ctx['base'] . '?all=1');
        }
        if (!RateLimiter::hit('mbtest:' . $ctx['ownerKey'], 15, 3600)) {
            Session::flash('error', 'Too many connection attempts. Try again in an hour.');
            redirect($ctx['base'] . '/mailboxes/new');
        }
        $d = $this->input(null);
        $this->validateAndTest($d, $ctx['base'] . '/mailboxes/new');
        $id = DB::insert('mailboxes', $d + ['owner_type' => $ctx['ownerType'], 'owner_id' => $ctx['ownerId'], 'agent_id' => $ctx['agent']['id'], 'drafts_folder' => $_POST['_drafts'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        Session::flash('status', 'Connected. ' . $ctx['agent']['name'] . ' will read new email from the last 3 days onwards. Press "Check now" or wait a few minutes.');
        redirect($ctx['base'] . '/mailboxes/' . $id);
    }

    // ------------------------------------------------------------ Sign in with Google / Microsoft

    /** Step 1: send the customer to Google's or Microsoft's sign-in page. */
    public function oauthStart(string $slug, string $provider): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (!isset(MailOAuth::PROVIDERS[$provider]) || !MailOAuth::available()[$provider]) {
            Session::flash('error', 'Sign-in with ' . ucfirst($provider) . ' is not switched on yet. Please contact us.');
            redirect($ctx['base'] . '/mailboxes/new');
        }
        $mailboxId = (int) ($_POST['mailbox'] ?? 0);
        if ($mailboxId) {
            $this->mailbox($ctx, (string) $mailboxId);
        } elseif (count($this->mailboxes($ctx)) >= (int) $ctx['limits']['mailboxes']) {
            Session::flash('error', 'Your plan includes ' . $ctx['limits']['mailboxes'] . ' mailbox' . ($ctx['limits']['mailboxes'] == 1 ? '' : 'es') . '. Upgrade to add more.');
            redirect($ctx['base'] . '?all=1');
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['mail_oauth'] = ['state' => $state, 'provider' => $provider, 'base' => $ctx['base'], 'mailbox' => $mailboxId, 'at' => time()];
        $hint = trim((string) ($_POST['email'] ?? ''));
        header('Location: ' . MailOAuth::authUrl($provider, $state, filter_var($hint, FILTER_VALIDATE_EMAIL) ? $hint : ''), true, 302);
        exit;
    }

    /** Step 2: Google or Microsoft sends the customer back here. Hand over to the workspace page. */
    public static function oauthCallback(string $provider): void
    {
        $s = $_SESSION['mail_oauth'] ?? null;
        if (!$s || !hash_equals((string) $s['state'], (string) Request::query('state')) || $s['provider'] !== $provider || time() - (int) $s['at'] > 1800) {
            Session::flash('error', 'That sign-in link has expired. Please press the sign-in button again.');
            redirect(is_array($s) ? $s['base'] . '/mailboxes/new' : '/app');
        }
        if (Request::query('error') !== '') {
            unset($_SESSION['mail_oauth']);
            Session::flash('error', Request::query('error') === 'access_denied' ? 'Sign-in was cancelled. Nothing was connected.' : 'Sign-in did not finish: ' . mb_substr((string) Request::query('error_description', Request::query('error')), 0, 200));
            redirect($s['base'] . ($s['mailbox'] ? '/mailboxes/' . $s['mailbox'] . '/settings' : '/mailboxes/new'));
        }
        $_SESSION['mail_oauth']['code'] = (string) Request::query('code');
        redirect($s['base'] . '/mailboxes/signin/finish');
    }

    /** Step 3: swap the code for tokens, test the mailbox and save it. */
    public function oauthFinish(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $s = $_SESSION['mail_oauth'] ?? null;
        unset($_SESSION['mail_oauth']);
        if (!$s || empty($s['code']) || $s['base'] !== $ctx['base']) {
            redirect($ctx['base'] . '/mailboxes/new');
        }
        $provider = (string) $s['provider'];
        $back = $ctx['base'] . ($s['mailbox'] ? '/mailboxes/' . (int) $s['mailbox'] . '/settings' : '/mailboxes/new');
        try {
            $r = MailOAuth::finish($provider, (string) $s['code']);
            $fields = MailOAuth::mailboxFields($provider, $r);
            $test = InboxEngine::test($fields);
        } catch (\Throwable $e) {
            Log::error('Mail sign-in: ' . $e->getMessage());
            Session::flash('error', 'Could not connect the mailbox: ' . $e->getMessage());
            redirect($back);
        }
        $fields += ['drafts_folder' => $test['drafts'], 'sync_error' => null, 'updated_at' => now()];
        if ($s['mailbox']) {
            $mb = $this->mailbox($ctx, (string) $s['mailbox']);
            if ($mb['email'] !== $fields['email']) {
                $fields['last_uid'] = 0;
                $fields['uidvalidity'] = 0;
            }
            DB::update('mailboxes', $fields, 'id = :id', ['id' => $mb['id']]);
            Session::flash('status', 'Signed in again with ' . MailOAuth::PROVIDERS[$provider]['name'] . '. ' . $ctx['agent']['name'] . ' is reading ' . $fields['email'] . '.');
            redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
        }
        $existing = DB::first('SELECT id FROM mailboxes WHERE owner_type = ? AND owner_id = ? AND agent_id = ? AND email = ?', [$ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id'], $fields['email']]);
        if ($existing) {
            DB::update('mailboxes', $fields, 'id = :id', ['id' => $existing['id']]);
            Session::flash('status', $fields['email'] . ' was already connected. Its sign-in has been renewed.');
            redirect($ctx['base'] . '/mailboxes/' . $existing['id']);
        }
        $id = DB::insert('mailboxes', $fields + [
            'owner_type' => $ctx['ownerType'], 'owner_id' => $ctx['ownerId'], 'agent_id' => $ctx['agent']['id'],
            'label' => $fields['email'], 'from_name' => $r['name'] ?: null, 'labels' => json_encode(InboxEngine::labels([])), 'label_mode' => 'auto',
            'auto_send' => 0, 'save_drafts' => 0, 'digest' => 1, 'active' => 1, 'created_at' => now(),
        ]);
        Session::flash('status', 'Connected with ' . MailOAuth::PROVIDERS[$provider]['name'] . '. ' . $ctx['agent']['name'] . ' will read new email from the last 3 days onwards. Next, tell ' . $ctx['agent']['name'] . ' about your business in Settings.');
        redirect($ctx['base'] . '/mailboxes/' . $id);
    }

    /** Learn the owner's writing style from their sent email now. */
    public function learnVoice(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        @set_time_limit(120);
        try {
            InboxEngine::learnVoice($mb);
            Session::flash('status', $ctx['agent']['name'] . ' has learned how you write from your sent email. You can read and edit it below.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Could not learn your style: ' . $e->getMessage());
        }
        redirect($ctx['base'] . '/mailboxes/' . $mb['id'] . '/settings#voice');
    }

    public function settings(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $mb = $this->mailbox($ctx, $id);
        $this->show($ctx, 'inbox/connect', ['title' => 'Mailbox settings', 'mb' => $mb, 'boxes' => $this->mailboxes($ctx)]);
    }

    public function save(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        $d = $this->input($mb);
        if (InboxEngine::usesOAuth($mb)) {
            foreach (['email', 'username', 'password', 'imap_host', 'imap_port', 'imap_enc', 'smtp_host', 'smtp_port', 'smtp_enc'] as $k) {
                $d[$k] = $mb[$k];
            }
        }
        $connChanged = $d['imap_host'] !== $mb['imap_host'] || $d['email'] !== $mb['email'] || $d['username'] !== $mb['username'] || !empty($_POST['password']) || $d['smtp_host'] !== $mb['smtp_host'];
        if ($connChanged) {
            $this->validateAndTest($d, $ctx['base'] . '/mailboxes/' . $mb['id'] . '/settings');
            $d['drafts_folder'] = $_POST['_drafts'] ?? null;
            $d['sync_error'] = null;
        }
        DB::update('mailboxes', $d + ['updated_at' => now()], 'id = :id', ['id' => $mb['id']]);
        Session::flash('status', 'Mailbox settings saved.');
        redirect($ctx['base'] . '/mailboxes/' . $mb['id'] . '/settings');
    }

    public function delete(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        DB::run('DELETE FROM emails WHERE mailbox_id = ?', [$mb['id']]);
        DB::run('DELETE FROM chasers WHERE mailbox_id = ?', [$mb['id']]);
        DB::run('DELETE FROM mailboxes WHERE id = ?', [$mb['id']]);
        Session::flash('status', 'Mailbox disconnected and its stored emails deleted. Nothing in the mailbox itself was changed.');
        redirect($ctx['base'] . '?all=1');
    }

    public function syncNow(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        if (!RateLimiter::hit('mbsync:' . $mb['id'], 6, 600)) {
            Session::flash('error', 'Checked a moment ago. New email is also picked up automatically every 10 minutes.');
            redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
        }
        if (!AI::configured()) {
            Session::flash('error', $ctx['ownerType'] === 'internal' ? 'Add a Claude API key in Integrations first.' : 'Email sorting is not switched on yet. We have been notified.');
            redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
        }
        if ($ctx['ownerType'] === 'customer' && Entitlements::usage($ctx['ownerKey'], 'emails') >= (int) $ctx['limits']['emails_per_month']) {
            Session::flash('error', 'You have used this month\'s email allowance. It resets on the 1st, or you can upgrade.');
            redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
        }
        try {
            @set_time_limit(180);
            $n = InboxEngine::sync($mb, (string) $ctx['agent']['instructions'], 8);
            Entitlements::addUsage($ctx['ownerKey'], 'emails', $n);
            Session::flash('status', $n ? $ctx['agent']['name'] . " sorted $n new email" . ($n === 1 ? '' : 's') . '.' : 'No new email since the last check.');
        } catch (\Throwable $e) {
            DB::update('mailboxes', ['sync_error' => mb_substr($e->getMessage(), 0, 250)], 'id = :id', ['id' => $mb['id']]);
            Session::flash('error', $e->getMessage());
        }
        redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
    }

    // ------------------------------------------------------------ emails

    public function inbox(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $mb = $this->mailbox($ctx, $id);
        $tab = Request::query('tab', 'reply');
        $where = 'mailbox_id = ?';
        $params = [$mb['id']];
        switch ($tab) {
            case 'urgent': $where .= " AND priority = 'urgent' AND status = 'new'"; break;
            case 'review': $where .= " AND status = 'new'"; break;
            case 'sent': $where .= " AND status IN ('replied','auto_sent')"; break;
            case 'done': $where .= " AND status = 'done'"; break;
            case 'all': break;
            default: $tab = 'reply'; $where .= " AND status = 'new' AND needs_reply = 1";
        }
        $label = trim((string) Request::query('label'));
        if ($label !== '') {
            $where .= ' AND (labels = ? OR labels LIKE ? OR labels LIKE ? OR labels LIKE ?)';
            array_push($params, $label, $label . ',%', '%,' . $label, '%,' . $label . ',%');
        }
        $counts = [
            'reply' => (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND status = 'new' AND needs_reply = 1", [$mb['id']]),
            'urgent' => (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND status = 'new' AND priority = 'urgent'", [$mb['id']]),
            'review' => (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND status = 'new'", [$mb['id']]),
        ];
        $this->show($ctx, 'inbox/list', [
            'title' => $mb['label'], 'mb' => $mb, 'boxes' => $this->mailboxes($ctx), 'tab' => $tab, 'counts' => $counts,
            'label' => $label, 'labels' => InboxEngine::labels($mb),
            'rows' => DB::select("SELECT id, from_name, from_email, subject, summary, category, priority, status, needs_reply, received_at, error, labels FROM emails WHERE $where ORDER BY priority = 'urgent' DESC, received_at DESC LIMIT 100", $params),
            'chaserCount' => (int) DB::value("SELECT COUNT(*) FROM chasers WHERE mailbox_id = ? AND status = 'active'", [$mb['id']]),
            'used' => Entitlements::usage($ctx['ownerKey'], 'emails'),
            'aiReady' => AI::configured(),
            'notes' => \App\Services\AgentChat::notes('mailbox', (int) $mb['id']),
            'stats' => InboxEngine::draftStats([(int) $mb['id']]),
        ]);
    }

    public function view(string $slug, string $eid): void
    {
        $ctx = $this->ctx($slug);
        $email = $this->email($ctx, $eid);
        $mb = DB::first('SELECT * FROM mailboxes WHERE id = ?', [$email['mailbox_id']]);
        $this->show($ctx, 'inbox/email', ['title' => $email['subject'] ?: 'Email', 'email' => $email, 'mb' => $mb, 'aiReady' => AI::configured()]);
    }

    public function act(string $slug, string $eid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $email = $this->email($ctx, $eid);
        $mb = DB::first('SELECT * FROM mailboxes WHERE id = ?', [$email['mailbox_id']]);
        $text = trim((string) ($_POST['draft'] ?? (string) $email['draft']));
        $action = (string) ($_POST['action'] ?? 'save');
        $back = $ctx['base'] . '/emails/' . $email['id'];
        try {
            switch ($action) {
                case 'send':
                    if ($text === '') {
                        throw new \RuntimeException('Write a reply before sending.');
                    }
                    InboxEngine::send($email, $mb, $text);
                    DB::update('emails', ['outcome' => InboxEngine::outcomeFor($email, 'send', $text)], 'id = :id', ['id' => $email['id']]);
                    Session::flash('status', 'Reply sent to ' . ($email['reply_to'] ?: $email['from_email']) . '.');
                    redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
                case 'drafts':
                    InboxEngine::saveToDrafts($email, $mb, $text);
                    DB::update('emails', ['status' => 'done', 'outcome' => InboxEngine::outcomeFor($email, 'drafts')], 'id = :id', ['id' => $email['id']]);
                    Session::flash('status', 'Saved to the Drafts folder in your mail app. Send it from there.');
                    redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
                case 'done':
                    DB::update('emails', ['status' => 'done', 'draft' => $text ?: null, 'outcome' => InboxEngine::outcomeFor($email, 'done')], 'id = :id', ['id' => $email['id']]);
                    Session::flash('status', 'Marked as done.');
                    redirect($ctx['base'] . '/mailboxes/' . $mb['id']);
                case 'reopen':
                    DB::update('emails', ['status' => 'new', 'outcome' => null], 'id = :id', ['id' => $email['id']]);
                    Session::flash('status', 'Moved back to review.');
                    break;
                default:
                    DB::update('emails', ['draft' => $text ?: null], 'id = :id', ['id' => $email['id']]);
                    Session::flash('status', 'Draft saved.');
            }
        } catch (\Throwable $e) {
            DB::update('emails', ['draft' => $text ?: null, 'error' => mb_substr($e->getMessage(), 0, 250)], 'id = :id', ['id' => $email['id']]);
            Log::error('Ray action failed: ' . $e->getMessage());
            Session::flash('error', $e->getMessage());
        }
        redirect($back);
    }

    public function redraft(string $slug, string $eid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $email = $this->email($ctx, $eid);
        $mb = DB::first('SELECT * FROM mailboxes WHERE id = ?', [$email['mailbox_id']]);
        try {
            InboxEngine::redraft($email, $mb, (string) $ctx['agent']['instructions'], mb_substr(trim((string) ($_POST['request'] ?? '')), 0, 300));
            Session::flash('status', ($email['draft'] ? 'New draft written.' : 'Reply written.') . ' Check it before sending.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect($ctx['base'] . '/emails/' . $email['id']);
    }

    // ------------------------------------------------------------ talk to the agent

    public function chat(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        if (!RateLimiter::hit('chat:' . $ctx['ownerKey'], 40, 3600)) {
            Session::flash('error', 'That is a lot of messages in an hour. Please try again shortly.');
        } elseif (trim((string) Request::input('message')) !== '') {
            \App\Services\AgentChat::ask('mailbox', 'mailboxes', $mb, $ctx['agent'], $ctx['ownerType'], $ctx['ownerId'], (string) Request::input('message'), $ctx['ownerType'] === 'internal' ? 'Our team' : ($ctx['customer']['name'] . ' (' . $ctx['customer']['email'] . ')'));
        }
        redirect($ctx['base'] . '/mailboxes/' . $mb['id'] . '#talk');
    }

    public function chatUndo(string $slug, string $id, string $nid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        Session::flash(\App\Services\AgentChat::undo('mailbox', 'mailboxes', $mb, (int) $nid) ? 'status' : 'error', 'Change undone.');
        redirect($ctx['base'] . '/mailboxes/' . $mb['id'] . '#talk');
    }

    // ------------------------------------------------------------ chasers

    public function chasers(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $mb = $this->mailbox($ctx, $id);
        $this->show($ctx, 'inbox/chasers', [
            'title' => 'Chasers', 'mb' => $mb, 'boxes' => $this->mailboxes($ctx),
            'rows' => DB::select("SELECT * FROM chasers WHERE mailbox_id = ? ORDER BY status = 'active' DESC, next_at", [$mb['id']]),
        ]);
    }

    public function createChaser(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $mb = $this->mailbox($ctx, $id);
        $people = trim((string) ($_POST['people'] ?? ''));
        $request = trim((string) ($_POST['request'] ?? ''));
        $cadence = max(1, min(30, (int) ($_POST['cadence_days'] ?? 4)));
        $max = max(1, min(10, (int) ($_POST['max_reminders'] ?? 4)));
        $start = !empty($_POST['start_now']) ? now() : date('Y-m-d 09:30:00', strtotime('+1 day'));
        $added = 0;
        $bad = [];
        foreach (preg_split('/\r?\n/', $people) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$name, $email] = array_pad(array_map('trim', preg_split('/[,;\t]/', $line, 2)), 2, '');
            if ($email === '' && filter_var($name, FILTER_VALIDATE_EMAIL)) {
                [$name, $email] = [explode('@', $name)[0], $name];
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $bad[] = $line;
                continue;
            }
            DB::insert('chasers', ['mailbox_id' => $mb['id'], 'name' => mb_substr($name, 0, 150), 'email' => strtolower($email), 'request' => mb_substr($request, 0, 2000),
                'cadence_days' => $cadence, 'max_reminders' => $max, 'next_at' => $start, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $added++;
        }
        if ($request === '' || $added === 0) {
            Session::flash('error', $request === '' ? 'Describe what you need from them.' : 'Add at least one person as: Name, email@example.com');
            Session::flash('old', ['people' => $people, 'request' => $request]);
        } else {
            Session::flash('status', "$added chaser" . ($added === 1 ? '' : 's') . ' set up.' . ($bad ? ' Skipped lines without a valid email: ' . implode('; ', array_slice($bad, 0, 3)) : ''));
        }
        redirect($ctx['base'] . '/mailboxes/' . $mb['id'] . '/chasers');
    }

    public function chaserAction(string $slug, string $cid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $c = DB::first('SELECT c.* FROM chasers c JOIN mailboxes m ON m.id = c.mailbox_id WHERE c.id = ? AND m.owner_type = ? AND m.owner_id = ? AND m.agent_id = ?', [(int) $cid, $ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']]) ?? throw new HttpException(404);
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'stop') {
            DB::update('chasers', ['status' => 'stopped', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
        } elseif ($action === 'resume') {
            DB::update('chasers', ['status' => 'active', 'next_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
        } elseif ($action === 'replied') {
            DB::update('chasers', ['status' => 'replied', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
        } elseif ($action === 'delete') {
            DB::run('DELETE FROM chasers WHERE id = ?', [$c['id']]);
        }
        Session::flash('status', 'Chaser updated.');
        redirect($ctx['base'] . '/mailboxes/' . $c['mailbox_id'] . '/chasers');
    }
}
