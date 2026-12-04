<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\Billing;
use App\Services\Catalog;
use App\Services\Stripe;

/** Admin > Agents: build agents and the plans customers can buy. */
final class AdminAgentController
{
    private function render(string $view, array $data): void
    {
        echo View::render($view, $data + ['user' => Auth::user()], 'layouts/admin');
    }

    public function index(): void
    {
        Auth::require();
        $agents = Catalog::agents(false);
        $plans = [];
        foreach (DB::select('SELECT agent_id, COUNT(*) c FROM plans WHERE status = ? GROUP BY agent_id', ['active']) as $r) {
            $plans[(int) $r['agent_id']] = (int) $r['c'];
        }
        $subs = [];
        foreach (DB::select("SELECT agent_id, COUNT(*) c FROM subscriptions WHERE status IN ('active','trialing','past_due','free') GROUP BY agent_id") as $r) {
            $subs[(int) $r['agent_id']] = (int) $r['c'];
        }
        $this->render('admin/agents/index', ['title' => 'Agents', 'agents' => $agents, 'planCounts' => $plans, 'subCounts' => $subs]);
    }

    public function create(): void
    {
        Auth::require();
        $this->render('admin/agents/form', ['title' => 'New agent', 'agent' => null, 'plans' => []]);
    }

    public function edit(string $id): void
    {
        Auth::require();
        $agent = Catalog::agentById((int) $id) ?? throw new HttpException(404);
        $this->render('admin/agents/form', ['title' => $agent['name'], 'agent' => $agent, 'plans' => Catalog::plans((int) $agent['id'], false)]);
    }

    /** "Left | right" lines from a textarea. */
    private function pairs(string $field): array
    {
        $out = [];
        foreach ($this->lines($field) as $line) {
            [$a, $b] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($a !== '') {
                $out[] = [$a, str_replace('\\n', "\n", $b)];
            }
        }
        return $out;
    }

    private function lines(string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($_POST[$field] ?? '')))));
    }

    public function save(string $id = ''): void
    {
        Auth::require();
        Session::verifyCsrf();
        $existing = $id !== '' ? (Catalog::agentById((int) $id) ?? throw new HttpException(404)) : null;
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string) Request::input('slug') ?: (string) Request::input('name')), '-'));
        $day = [];
        foreach ($this->lines('day') as $line) {
            [$t, $d] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($d !== '') {
                $day[] = [$t, $d];
            }
        }
        $d = [
            'slug' => $slug,
            'name' => trim((string) Request::input('name')),
            'role' => trim((string) Request::input('role')),
            'kind' => (string) Request::input('kind'),
            'hue' => Request::input('hue') === 'red' ? 'red' : 'violet',
            'line' => trim((string) Request::input('line')),
            'summary' => trim((string) Request::input('summary')),
            'handles' => json_encode($this->lines('handles')),
            'approval' => trim((string) Request::input('approval')),
            'connects' => json_encode($this->lines('connects')),
            'day' => json_encode($day),
            'details' => json_encode(['features' => $this->pairs('d_features'), 'stats' => array_slice($this->pairs('d_stats'), 0, 4), 'faqs' => $this->pairs('d_faqs'),
                'sample' => $this->pairs('d_sample')], JSON_UNESCAPED_UNICODE),
            'instructions' => trim((string) ($_POST['instructions'] ?? '')),
            'knowledge' => mb_substr(trim((string) ($_POST['knowledge'] ?? '')), 0, 60000) ?: null,
            'status' => Request::input('status') === 'published' ? 'published' : 'draft',
            'sort' => (int) Request::input('sort'),
        ];
        $v = (new Validator($d))
            ->required('name', 'Enter the agent\'s name.')
            ->required('role', 'Enter the agent\'s job title, for example Social Media Manager.')
            ->required('line', 'Write one sentence about what the agent does.')
            ->in('kind', array_keys(Catalog::KINDS), 'Choose what powers this agent.')
            ->check($slug !== '', 'slug', 'Enter a web address for the agent.');
        $dupe = DB::first('SELECT id FROM agents WHERE slug = ?' . ($existing ? ' AND id != ?' : ''), $existing ? [$slug, $existing['id']] : [$slug]);
        $v->check(!$dupe, 'slug', 'Another agent already uses this web address.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $_POST);
            redirect($existing ? '/admin/agents/' . $existing['id'] : '/admin/agents/new');
        }
        if ($existing) {
            DB::update('agents', $d + ['updated_at' => now()], 'id = :id', ['id' => $existing['id']]);
            $agentId = (int) $existing['id'];
            // Product names and availability in Stripe follow the agent.
            if (Stripe::configured() && ($existing['name'] !== $d['name'] || $existing['status'] !== $d['status'])) {
                foreach (DB::select('SELECT id FROM plans WHERE agent_id = ? AND stripe_product_id IS NOT NULL', [$agentId]) as $p) {
                    try {
                        Billing::syncPlan((int) $p['id']);
                    } catch (\Throwable) {
                    }
                }
            }
            Session::flash('status', 'Agent saved.' . ($d['status'] === 'published' ? ' It is live on the website.' : ' It is a draft and hidden from the website.'));
        } else {
            $agentId = DB::insert('agents', $d + ['created_at' => now(), 'updated_at' => now()]);
            Session::flash('status', 'Agent created. Add plans below to sell it online.');
        }
        redirect('/admin/agents/' . $agentId);
    }

    public function delete(string $id): void
    {
        Auth::require();
        Session::verifyCsrf();
        $agent = Catalog::agentById((int) $id) ?? throw new HttpException(404);
        if (DB::value("SELECT COUNT(*) FROM subscriptions WHERE agent_id = ? AND status IN ('active','trialing','past_due','free')", [$agent['id']]) > 0) {
            Session::flash('error', 'This agent has active subscribers. Set it to draft instead, so existing customers keep access.');
            redirect('/admin/agents/' . $agent['id']);
        }
        foreach (DB::select('SELECT id, stripe_product_id FROM plans WHERE agent_id = ?', [$agent['id']]) as $p) {
            if ($p['stripe_product_id'] && Stripe::configured()) {
                try {
                    \App\Services\Stripe::request('POST', 'products/' . $p['stripe_product_id'], ['active' => false]);
                } catch (\Throwable) {
                }
            }
        }
        DB::run('DELETE FROM plans WHERE agent_id = ?', [$agent['id']]);
        DB::run('DELETE FROM agents WHERE id = ?', [$agent['id']]);
        Session::flash('status', $agent['name'] . ' was deleted.');
        redirect('/admin/agents');
    }

    // ------------------------------------------------------------ Plans

    public function planForm(string $agentId, string $planId = ''): void
    {
        Auth::require();
        $agent = Catalog::agentById((int) $agentId) ?? throw new HttpException(404);
        $plan = $planId !== '' ? Catalog::plan((int) $planId) : null;
        if ($planId !== '' && (!$plan || (int) $plan['agent_id'] !== (int) $agent['id'])) {
            throw new HttpException(404);
        }
        $this->render('admin/agents/plan', ['title' => $plan ? $plan['name'] : 'New plan', 'agent' => $agent, 'plan' => $plan, 'stripeReady' => Stripe::configured()]);
    }

    private static function pence(string $field): int
    {
        $v = str_replace([',', '£', ' '], '', (string) ($_POST[$field] ?? ''));
        return $v === '' ? 0 : (int) round(((float) $v) * 100);
    }

    public function savePlan(string $agentId, string $planId = ''): void
    {
        Auth::require();
        Session::verifyCsrf();
        $agent = Catalog::agentById((int) $agentId) ?? throw new HttpException(404);
        $limits = [];
        foreach ($this->lines('limits') as $line) {
            [$k, $val] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
            if ($k !== '') {
                $limits[preg_replace('/[^a-z0-9_]/', '_', strtolower($k))] = is_numeric($val) ? (int) $val : $val;
            }
        }
        $d = [
            'agent_id' => $agent['id'],
            'name' => trim((string) Request::input('name')),
            'description' => mb_substr(trim((string) Request::input('description')), 0, 255) ?: null,
            'price_monthly' => self::pence('price_monthly'),
            'price_yearly' => self::pence('price_yearly'),
            'setup_fee' => self::pence('setup_fee'),
            'currency' => 'gbp',
            'features' => json_encode($this->lines('features')),
            'limits' => json_encode($limits),
            'trial_days' => max(0, min(60, (int) Request::input('trial_days'))),
            'featured' => !empty($_POST['featured']) ? 1 : 0,
            'status' => Request::input('status') === 'archived' ? 'archived' : 'active',
            'sort' => (int) Request::input('sort'),
        ];
        $v = (new Validator($d))
            ->required('name', 'Enter a plan name, for example Starter.')
            ->check($d['price_monthly'] > 0 || $d['price_yearly'] > 0, 'price_monthly', 'Enter a monthly or yearly price.')
            ->check($d['price_monthly'] === 0 || $d['price_monthly'] >= 30, 'price_monthly', 'Stripe needs at least £0.30.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $_POST);
            redirect('/admin/agents/' . $agent['id'] . '/plans/' . ($planId !== '' ? (int) $planId : 'new'));
        }
        if ($planId !== '') {
            DB::update('plans', $d + ['updated_at' => now()], 'id = :id AND agent_id = :aid', ['id' => (int) $planId, 'aid' => $agent['id']]);
            $id = (int) $planId;
        } else {
            $id = DB::insert('plans', $d + ['created_at' => now(), 'updated_at' => now()]);
        }
        $msg = 'Plan saved.';
        if (Stripe::configured()) {
            try {
                $msg .= ' ' . Billing::syncPlan($id);
            } catch (\Throwable $e) {
                Session::flash('error', 'Plan saved, but Stripe sync failed: ' . $e->getMessage());
            }
        } else {
            $msg .= ' Add your Stripe key in Payments to start selling it.';
        }
        Session::flash('status', $msg);
        redirect('/admin/agents/' . $agent['id']);
    }

    public function syncPlan(string $agentId, string $planId): void
    {
        Auth::require();
        Session::verifyCsrf();
        try {
            Session::flash('status', Billing::syncPlan((int) $planId));
        } catch (\Throwable $e) {
            Session::flash('error', 'Stripe sync failed: ' . $e->getMessage());
        }
        redirect('/admin/agents/' . (int) $agentId);
    }
}
