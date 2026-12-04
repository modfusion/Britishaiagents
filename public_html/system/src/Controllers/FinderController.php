<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Crypt;
use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Services\AI;
use App\Services\Catalog;
use App\Services\CompaniesHouse;
use App\Services\CrmStop;
use App\Services\Entitlements;
use App\Services\LeadFinder;

/**
 * Workspace for agents of kind "lead_scout" (Scout).
 * Customers use it at /app/agents/{slug}; our own team at /admin/marketing/{slug}.
 */
final class FinderController
{
    private function ctx(string $slug): array
    {
        $agent = Catalog::agent($slug, false);
        if (!$agent || $agent['kind'] !== 'lead_scout') {
            throw new HttpException(404);
        }
        if (str_starts_with(Request::path(), '/admin')) {
            $user = Auth::require();
            $ctx = ['agent' => $agent, 'ownerType' => 'internal', 'ownerId' => 0, 'ownerKey' => 'internal',
                'limits' => ['leads_per_month' => 100000, 'plan' => 'Internal'], 'base' => '/admin/marketing/' . $slug, 'layout' => 'admin', 'user' => $user];
        } else {
            $c = CustomerAuth::require();
            $limits = Entitlements::forAgent((int) $c['id'], (int) $agent['id']);
            if (!$limits) {
                Session::flash('error', 'Your plan does not include ' . $agent['name'] . '. Choose a plan to start.');
                redirect('/pricing#' . $slug);
            }
            $limits['leads_per_month'] = (int) ($limits['leads_per_month'] ?? 100);
            $ctx = ['agent' => $agent, 'ownerType' => 'customer', 'ownerId' => (int) $c['id'], 'ownerKey' => 'c' . $c['id'],
                'limits' => $limits, 'base' => '/app/agents/' . $slug, 'layout' => 'app', 'customer' => $c];
        }
        $ctx['finder'] = LeadFinder::forOwner($ctx['ownerType'], $ctx['ownerId'], (int) $agent['id']);
        $ctx['finder']['agent_slug'] = $slug;
        return $ctx;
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

    public function index(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $f = $ctx['finder'];
        $filter = (string) Request::input('show', 'good');
        $where = match ($filter) {
            'all' => "status IN ('researched','failed')",
            'waiting' => "status = 'new'",
            'nocontact' => "status IN ('unreachable','dropped')",
            default => "status = 'researched' AND score >= " . (int) $f['min_score'],
        };
        $rows = DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND $where ORDER BY COALESCE(researched_at, created_at) DESC, id DESC LIMIT 200", [$f['id']]);
        $counts = ['good' => 0, 'all' => 0, 'waiting' => 0, 'nocontact' => 0, 'crm' => 0];
        foreach (DB::select("SELECT status, score, pushed_at FROM found_leads WHERE finder_id = ? AND status NOT IN ('candidate','not_due','skipped')", [$f['id']]) as $r) {
            if ($r['status'] === 'new') {
                $counts['waiting']++;
            } elseif (in_array($r['status'], ['unreachable', 'dropped'], true)) {
                $counts['nocontact']++;
            } else {
                $counts['all']++;
            }
            if ($r['status'] === 'researched' && (int) $r['score'] >= (int) $f['min_score']) {
                $counts['good']++;
            }
            if ($r['pushed_at']) {
                $counts['crm']++;
            }
        }
        $oldCrm = 0;
        if ($ctx['ownerType'] === 'internal') {
            try {
                $oldCrm = (int) DB::value("SELECT COUNT(*) FROM crm_contacts WHERE stage <> 'opted_out'");
            } catch (\Throwable) {
                $oldCrm = 0;
            }
        }
        $this->show($ctx, 'finder/index', [
            'title' => $ctx['agent']['name'],
            'f' => $f,
            'rows' => $rows,
            'counts' => $counts,
            'filter' => $filter,
            'used' => Entitlements::usage($ctx['ownerKey'], 'leads'),
            'industries' => LeadFinder::INDUSTRIES,
            'sourceList' => LeadFinder::SOURCES,
            'oldCrm' => $oldCrm,
            'notes' => \App\Services\AgentChat::notes('finder', (int) $f['id']),
            'chOk' => CompaniesHouse::configured(),
            'aiOk' => AI::configured(),
            'crmSignup' => Settings::get('britishcrm_url', 'https://britishcrm.com'),
            'defaultEmail' => $ctx['ownerType'] === 'internal' ? (Settings::get('notify_email') ?: Settings::get('contact_email')) : ($ctx['customer']['email'] ?? ''),
        ]);
    }

    public function save(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $f = $ctx['finder'];
        $industries = array_values(array_intersect(array_keys(LeadFinder::INDUSTRIES), (array) ($_POST['industries'] ?? [])));
        $codes = implode(',', array_slice(array_filter(preg_split('/[\s,]+/', (string) Request::input('sic_codes')), fn($c) => preg_match('/^\d{4,5}$/', $c)), 0, 30));
        $areas = implode(', ', array_slice(array_filter(array_map(fn($a) => mb_substr(trim($a), 0, 40), explode(',', (string) Request::input('areas')))), 0, 6));
        $email = trim((string) Request::input('email_to'));
        $sources = array_values(array_intersect(array_keys(LeadFinder::SOURCES), (array) ($_POST['sources'] ?? [])));
        $keywords = implode(', ', array_slice(array_filter(array_map(fn($k) => mb_substr(trim($k), 0, 40), explode(',', (string) Request::input('keywords')))), 0, 12));
        $data = [
            'sources' => implode(',', $sources ?: ['local', 'new']),
            'keywords' => $keywords ?: null,
            'reachable_only' => !empty($_POST['reachable_only']) ? 1 : 0,
            'areas' => $areas ?: null,
            'industries' => implode(',', $industries) ?: null,
            'sic_codes' => $codes ?: null,
            'offer' => mb_substr(trim((string) Request::input('offer')), 0, 1500) ?: null,
            'ideal' => mb_substr(trim((string) Request::input('ideal')), 0, 1000) ?: null,
            'daily' => max(1, min(50, (int) Request::input('daily', '10'))),
            'min_score' => max(1, min(10, (int) Request::input('min_score', '5'))),
            'email_to' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'active' => !empty($_POST['active']) ? 1 : 0,
            'updated_at' => now(),
        ];
        if ($data['active'] && (!$data['areas'] || !$data['offer'])) {
            Session::flash('error', 'Add at least one area and say what you sell, then switch Scout on.');
            $data['active'] = 0;
        } else {
            Session::flash('status', $data['active'] ? 'Saved. Scout looks for new companies every weekday morning and emails you the best ones.' : 'Saved. Scout is paused.');
        }
        DB::update('lead_finders', $data, 'id = :id', ['id' => $f['id']]);
        redirect($ctx['base']);
    }

    /** Fetch now and research the first two, so people see results straight away. */
    public function runNow(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $f = $ctx['finder'];
        if (!LeadFinder::ready($f)) {
            Session::flash('error', 'Add your areas and what you sell first.');
            redirect($ctx['base']);
        }
        if (!CompaniesHouse::configured() || !AI::configured()) {
            Session::flash('error', 'Lead finding is being set up by our team. Please try again later.');
            redirect($ctx['base']);
        }
        @set_time_limit(170);
        try {
            $before = (int) DB::value("SELECT COUNT(*) FROM found_leads WHERE finder_id = ? AND status = 'researched'", [$f['id']]);
            $log = LeadFinder::step($f, microtime(true) + 140, true, (int) $ctx['limits']['leads_per_month'], $ctx['ownerKey'], false);
            $after = (int) DB::value("SELECT COUNT(*) FROM found_leads WHERE finder_id = ? AND status = 'researched'", [$f['id']]);
            $waiting = (int) DB::value("SELECT COUNT(*) FROM found_leads WHERE finder_id = ? AND status = 'new'", [$f['id']]);
            $new = $after - $before;
            if ($new === 0 && \App\Services\AI::overBudget()) {
                Session::flash('status', "Scout has done today's research. He carries on tomorrow morning" . ($waiting > 0 ? " with $waiting " . ($waiting === 1 ? 'company' : 'companies') . ' waiting.' : '.'));
                redirect($ctx['base'] . '?show=all');
            }
            Session::flash('status', $new > 0
                ? "Scout found $new " . ($new === 1 ? 'lead' : 'leads') . ' you can contact.' . ($waiting > 0 ? " $waiting more " . ($waiting === 1 ? 'company is' : 'companies are') . ' waiting for research, which carries on through the day.' : ' He keeps looking every weekday.')
                : ($waiting > 0 ? "Scout is working on it: $waiting " . ($waiting === 1 ? 'company is' : 'companies are') . ' waiting for research. New leads appear here through the day.'
                    : 'No new leads with contact details this time. Scout keeps looking every weekday, and checks companies without contact details again after 3 weeks.'));
        } catch (CrmStop) {
            Session::flash('status', 'Scout found new leads, but BritishCRM did not accept them. See the BritishCRM box.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Scout could not finish: ' . $e->getMessage());
        }
        redirect($ctx['base'] . '?show=all');
    }

    public function connectCrm(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $url = rtrim(trim((string) Request::input('crm_url')), '/');
        $key = trim((string) Request::input('crm_key'));
        if (!preg_match('#^https?://#i', $url) && $url !== '') {
            $url = 'https://' . $url;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^bcrm_[a-f0-9]{40}$/', $key)) {
            Session::flash('error', 'Paste your BritishCRM address and the connection key from BritishCRM > Integrations (it starts with bcrm_).');
            redirect($ctx['base'] . '#crm');
        }
        try {
            $company = LeadFinder::testCrm($url, $key);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            redirect($ctx['base'] . '#crm');
        }
        DB::update('lead_finders', ['crm_url' => $url, 'crm_key' => Crypt::encrypt($key), 'crm_company' => mb_substr($company, 0, 190), 'crm_status' => 'ok',
            'crm_error' => null, 'crm_checked_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $ctx['finder']['id']]);
        DB::run('UPDATE found_leads SET push_error = NULL WHERE finder_id = ? AND pushed_at IS NULL', [$ctx['finder']['id']]);
        Session::flash('status', 'Connected to BritishCRM (' . $company . '). Good leads go there automatically from now on, including the ones already found.');
        redirect($ctx['base'] . '#crm');
    }

    public function disconnectCrm(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        DB::update('lead_finders', ['crm_url' => null, 'crm_key' => null, 'crm_company' => null, 'crm_status' => null, 'crm_error' => null, 'updated_at' => now()], 'id = :id', ['id' => $ctx['finder']['id']]);
        Session::flash('status', 'BritishCRM disconnected. Leads keep arriving here and by email.');
        redirect($ctx['base'] . '#crm');
    }

    /** Talk to Scout: plain-word instructions change his settings, with undo. */
    public function chat(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (!\App\Core\RateLimiter::hit('chat:' . $ctx['ownerKey'], 40, 3600)) {
            Session::flash('error', 'That is a lot of messages in an hour. Please try again shortly.');
        } elseif (trim((string) Request::input('message')) !== '') {
            \App\Services\AgentChat::ask('finder', 'lead_finders', $ctx['finder'], $ctx['agent'], $ctx['ownerType'], $ctx['ownerId'], (string) Request::input('message'),
                $ctx['ownerType'] === 'internal' ? 'Our team' : ($ctx['customer']['name'] . ' (' . $ctx['customer']['email'] . ')'));
        }
        redirect($ctx['base'] . '#talk');
    }

    public function chatUndo(string $slug, string $nid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        Session::flash(\App\Services\AgentChat::undo('finder', 'lead_finders', $ctx['finder'], (int) $nid) ? 'status' : 'error', 'Change undone.');
        redirect($ctx['base'] . '#talk');
    }

    public function pushOne(string $slug, string $lid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $l = DB::first('SELECT * FROM found_leads WHERE id = ? AND finder_id = ?', [(int) $lid, $ctx['finder']['id']]) ?? throw new HttpException(404);
        if (!LeadFinder::crmConnected($ctx['finder'])) {
            Session::flash('error', 'Connect BritishCRM first.');
        } else {
            try {
                LeadFinder::push($ctx['finder'], $l);
            } catch (\Throwable $e) {
                DB::update('found_leads', ['push_error' => mb_substr($e->getMessage(), 0, 255)], 'id = :id', ['id' => $l['id']]);
            }
            $l = DB::first('SELECT * FROM found_leads WHERE id = ?', [$l['id']]);
            Session::flash($l['pushed_at'] ? 'status' : 'error', $l['pushed_at'] ? $l['company_name'] . ' is now in BritishCRM.' : 'Not sent: ' . ($l['push_error'] ?: 'unknown error'));
        }
        redirect($ctx['base'] . '?show=' . urlencode((string) Request::input('show', 'all')));
    }

    public function deleteLead(string $slug, string $lid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        DB::run("UPDATE found_leads SET status = 'skipped', updated_at = ? WHERE id = ? AND finder_id = ?", [now(), (int) $lid, $ctx['finder']['id']]);
        Session::flash('status', 'Removed from your list.');
        redirect($ctx['base'] . '?show=' . urlencode((string) Request::input('show', 'good')));
    }

    public function export(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $rows = DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND status = 'researched' ORDER BY researched_at DESC", [$ctx['finder']['id']]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="oliver-leads-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $cols = ['company_name' => 'Company', 'company_number' => 'Company number', 'source' => 'Found as', 'trigger_note' => 'Why now', 'incorporated_on' => 'Registered', 'contact_name' => 'Contact', 'contact_role' => 'Role',
            'email' => 'Email', 'phone' => 'Phone', 'website' => 'Website', 'linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x_url' => 'X', 'industry' => 'Industry', 'address' => 'Address', 'postcode' => 'Postcode',
            'summary' => 'What they do', 'need' => 'Likely need', 'score' => 'Score', 'reason' => 'Why'];
        fputcsv($out, array_values($cols));
        foreach ($rows as $r) {
            $r['source'] = LeadFinder::SOURCES[$r['source']][0] ?? $r['source'];
            fputcsv($out, array_map(fn($k) => preg_match('/^[=+\-@]/', (string) $r[$k]) ? "'" . $r[$k] : (string) $r[$k], array_keys($cols)));
        }
        fclose($out);
        exit;
    }

    /** One-off for our team: send the contacts from the old built-in CRM to BritishCRM. */
    public function importOld(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $f = $ctx['finder'];
        if ($ctx['ownerType'] !== 'internal' || !LeadFinder::crmConnected($f)) {
            redirect($ctx['base']);
        }
        @set_time_limit(170);
        $sent = 0;
        $failed = 0;
        foreach (DB::select("SELECT * FROM crm_contacts WHERE stage <> 'opted_out' ORDER BY id") as $c) {
            [$first, $last] = array_pad(explode(' ', (string) $c['contact_name'], 2), 2, '');
            $res = \App\Core\Http::request('POST', rtrim((string) $f['crm_url'], '/') . '/api/v1/leads', [
                'Authorization: Bearer ' . Crypt::decrypt((string) $f['crm_key']), 'Content-Type: application/json', 'X-Client: British AI Agents',
            ], json_encode([
                'external_ref' => 'crm-' . $c['id'], 'company' => $c['company_name'], 'company_number' => (string) $c['company_number'],
                'contact' => ['first_name' => $first, 'last_name' => $last, 'email' => (string) $c['email'], 'phone' => (string) $c['phone'], 'job_title' => (string) $c['contact_role']],
                'website' => (string) $c['website'], 'linkedin' => (string) $c['linkedin'], 'industry' => (string) $c['industry'], 'address' => (string) $c['address'],
                'research' => (string) $c['research'], 'need' => (string) $c['need'], 'score' => $c['score'] !== null ? (int) $c['score'] : null, 'score_reason' => (string) $c['score_reason'],
                'source' => 'British AI Agents', 'message' => 'Moved from the old built-in CRM (stage: ' . $c['stage'] . ').',
            ]), 30);
            in_array($res['status'], [200, 201], true) ? $sent++ : $failed++;
            if ($res['status'] === 429 || $res['status'] === 401) {
                break;
            }
        }
        Session::flash($failed ? 'error' : 'status', "$sent contacts sent to BritishCRM" . ($failed ? ", $failed could not be sent." : '.'));
        redirect($ctx['base'] . '#crm');
    }
}
