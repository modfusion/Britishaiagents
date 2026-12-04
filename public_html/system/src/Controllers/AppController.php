<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Log;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\Billing;
use App\Services\Catalog;
use App\Services\Entitlements;
use App\Services\Stripe;

/** The customer area: dashboard, checkout, billing and account. */
final class AppController
{
    public static function render(string $view, array $data = []): void
    {
        $customer = CustomerAuth::user();
        $nav = [];
        if ($customer) {
            foreach (Entitlements::subscriptions((int) $customer['id'], true) as $s) {
                if (in_array($s['agent_kind'], Catalog::SELF_SERVE, true)) {
                    $nav['/app/agents/' . $s['agent_slug']] = agent_title((string) $s['agent_name'], (string) $s['agent_role']);
                }
            }
        }
        echo View::render($view, $data + ['customer' => $customer, 'agentNav' => $nav], 'layouts/app');
    }

    public function stopManaging(): void
    {
        Session::verifyCsrf();
        $id = (int) (CustomerAuth::user()['id'] ?? 0);
        Session::forget('customer_id');
        Session::forget('acting_admin');
        Session::flash('status', 'Back in the admin panel.');
        redirect($id ? '/admin/customers/' . $id : '/admin/customers');
    }

    /** How a customer gives our team access so we can connect their pages for them. */
    public function connectHelp(): void
    {
        CustomerAuth::require();
        self::render('app/connect-help', ['title' => 'Let us set it up for you', 'contact' => \App\Core\Settings::get('setup_contact')]);
    }

    public function requestSetup(): void
    {
        $c = CustomerAuth::require();
        Session::verifyCsrf();
        if (\App\Core\RateLimiter::hit('setupreq:' . $c['id'], 3, 86400)) {
            $to = \App\Core\Settings::get('notify_email') ?: \App\Core\Settings::get('contact_email');
            $what = implode(', ', array_intersect((array) ($_POST['platforms'] ?? []), ['Facebook', 'Instagram', 'LinkedIn', 'X', 'Email']));
            if ($to) {
                \App\Core\Mailer::send($to, 'Set-up request: ' . ($c['company'] ?: $c['name']), '<p><b>' . e($c['name']) . '</b> (' . e($c['email']) . ', ' . e($c['company'] ?: 'no company') . ') asked us to connect: <b>' . e($what ?: 'not specified') . '</b>.</p><p>Note: ' . nl2br(e(mb_substr((string) ($_POST['note'] ?? ''), 0, 1000))) . '</p><p>Open them in Admin > Customers and press "Set up their agents".</p>');
            }
        }
        Session::flash('status', 'Thanks. Our team will set it up and email you when it is done, usually within one working day.');
        redirect('/app/help/connect');
    }

    public function dashboard(): void
    {
        $c = CustomerAuth::require();
        // Coming back from Stripe Checkout: sync straight away rather than waiting for the webhook.
        if (Request::query('checkout') === 'success' && ($sid = Request::query('session_id')) !== '' && Stripe::configured()) {
            try {
                $s = Stripe::request('GET', 'checkout/sessions/' . rawurlencode($sid));
                if (($s['customer'] ?? '') === $c['stripe_customer_id'] && !empty($s['subscription'])) {
                    Billing::syncSubscription(Stripe::request('GET', 'subscriptions/' . $s['subscription']));
                }
            } catch (\Throwable $e) {
                Log::error('Checkout return sync: ' . $e->getMessage());
            }
            Session::flash('status', 'Payment complete. Your subscription is active.');
            redirect('/app');
        }
        self::render('app/dashboard', [
            'title' => 'Your agents',
            'controls' => \App\Services\AgentControl::forCustomer((int) $c['id']),
            'subs' => Entitlements::subscriptions((int) $c['id']),
            'sellable' => array_filter(Catalog::sellable(), function ($x) use ($c) {
                foreach (Entitlements::subscriptions((int) $c['id'], true) as $s) {
                    if ((int) $s['agent_id'] === (int) $x['agent']['id']) {
                        return false;
                    }
                }
                return true;
            }),
        ]);
    }

    /** The customer stops or starts one of their agents. A pause by our team cannot be undone here. */
    public function agentPower(string $slug): void
    {
        $c = CustomerAuth::require();
        Session::verifyCsrf();
        $agent = DB::first('SELECT id, name FROM agents WHERE slug = ?', [$slug]) ?? throw new HttpException(404);
        if (!Entitlements::forAgent((int) $c['id'], (int) $agent['id'])) {
            throw new HttpException(404);
        }
        $on = Request::input('power') === 'on';
        $st = \App\Services\AgentControl::status((int) $c['id'], (int) $agent['id']);
        if ($on && $st['admin_paused']) {
            Session::flash('error', $agent['name'] . ' is paused by our team, so it cannot be started here. Reply to any of our emails or contact us and we will sort it out.');
            redirect('/app#agent-' . $agent['id']);
        }
        $adminId = Session::get('acting_admin');
        $by = $adminId ? 'our team (' . (string) (DB::value('SELECT name FROM users WHERE id = ?', [$adminId]) ?: 'admin') . ')' : $c['name'];
        \App\Services\AgentControl::setOwnerPause((int) $c['id'], (int) $agent['id'], !$on, $by);
        Log::info('Customer ' . $c['id'] . ' turned ' . $agent['name'] . ($on ? ' on' : ' off') . ($adminId ? ' (admin ' . $adminId . ')' : '') . '.');
        Session::flash('status', $on
            ? $agent['name'] . ' is working again.' . ($st['out'] ? ' Its AI credits for this month are used up, so it will wait until ' . $st['resets'] . ' unless we add more.' : '')
            : $agent['name'] . ' is stopped. It will not read, write, post, call or reply until you start it again. Your settings and work are kept.');
        redirect('/app#agent-' . $agent['id']);
    }

    public function checkout(string $planId): void
    {
        $plan = Catalog::plan((int) $planId);
        if (!$plan || $plan['status'] !== 'active') {
            throw new HttpException(404);
        }
        $interval = Request::query('interval') === 'year' ? 'year' : 'month';
        if (!CustomerAuth::user()) {
            Session::put('customer_intended', '/checkout/' . (int) $planId . '?interval=' . $interval);
            redirect('/signup?plan=' . (int) $planId . '&interval=' . $interval);
        }
        $c = CustomerAuth::user();
        if (!Stripe::configured()) {
            Session::flash('error', 'Online payments are not switched on yet. Please book a free review and we will set you up.');
            redirect('/app');
        }
        foreach (Entitlements::subscriptions((int) $c['id'], true) as $s) {
            if ((int) $s['plan_id'] === (int) $plan['id'] || (int) $s['agent_id'] === (int) $plan['agent_id']) {
                Session::flash('status', 'You already subscribe to ' . $s['agent_name'] . '. To switch plan, choose "Update card, change or cancel plan" below.');
                redirect('/app/billing');
            }
        }
        try {
            redirect(Billing::checkoutUrl($c, $plan, $interval));
        } catch (\Throwable $e) {
            Log::error('Checkout failed: ' . $e->getMessage());
            Session::flash('error', 'We could not start the payment page: ' . $e->getMessage());
            redirect('/app');
        }
    }

    public function billing(): void
    {
        $c = CustomerAuth::require();
        self::render('app/billing', [
            'title' => 'Billing',
            'subs' => Entitlements::subscriptions((int) $c['id']),
            'payments' => DB::select('SELECT * FROM payments WHERE customer_id = ? ORDER BY created_at DESC LIMIT 24', [$c['id']]),
        ]);
    }

    public function portal(): void
    {
        $c = CustomerAuth::require();
        Session::verifyCsrf();
        try {
            redirect(Billing::portalUrl($c));
        } catch (\Throwable $e) {
            Log::error('Portal failed: ' . $e->getMessage());
            Session::flash('error', 'The billing portal is not available right now. Email us and we will help.');
            redirect('/app/billing');
        }
    }

    public function account(): void
    {
        CustomerAuth::require();
        self::render('app/account', ['title' => 'Account']);
    }

    public function saveAccount(): void
    {
        $c = CustomerAuth::require();
        Session::verifyCsrf();
        $d = ['name' => trim((string) Request::input('name')), 'company' => trim((string) Request::input('company'))];
        $v = (new Validator($d))->required('name', 'Enter your name.');
        $new = (string) ($_POST['new_password'] ?? '');
        if ($new !== '') {
            $v->check(password_verify((string) ($_POST['current_password'] ?? ''), $c['password_hash']), 'current_password', 'Your current password is incorrect.')
              ->check(strlen($new) >= 10, 'new_password', 'Use at least 10 characters.');
        }
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            redirect('/app/account');
        }
        $upd = ['name' => mb_substr($d['name'], 0, 150), 'company' => mb_substr($d['company'], 0, 190) ?: null, 'updated_at' => now()];
        if ($new !== '') {
            $upd['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
        DB::update('customers', $upd, 'id = :id', ['id' => $c['id']]);
        Session::flash('status', 'Account saved.');
        redirect('/app/account');
    }
}
