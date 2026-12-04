<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Crypt;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Log;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Services\Billing;
use App\Services\Stripe;

/** Admin > Payments and Customers, plus the scheduled-task buttons on Integrations (see AdminIntegrationsController). */
final class AdminBillingController
{
    private function render(string $view, array $data): void
    {
        echo View::render($view, $data + ['user' => Auth::user()], 'layouts/admin');
    }

    public function payments(): void
    {
        Auth::require();
        $this->render('admin/payments', [
            'title' => 'Payments',
            'configured' => Stripe::configured(),
            'mode' => Stripe::configured() ? Stripe::mode() : null,
            'keyMask' => Crypt::mask(Stripe::secretKey()),
            'webhookId' => Settings::get('stripe_webhook_id'),
            'webhookOk' => Crypt::decrypt(Settings::get('stripe_webhook_secret')) !== '' && Settings::get('stripe_webhook_mode') === (Stripe::configured() ? Stripe::mode() : ''),
            'lastWebhook' => Settings::get('stripe_last_webhook'),
            'mrr' => Billing::mrr(),
            'activeSubs' => (int) DB::value("SELECT COUNT(*) FROM subscriptions WHERE status IN ('active','trialing','past_due','free')"),
            'trialing' => (int) DB::value("SELECT COUNT(*) FROM subscriptions WHERE status = 'trialing'"),
            'revenue30' => (int) DB::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'paid' AND created_at >= ?", [date('Y-m-d H:i:s', strtotime('-30 days'))]),
            'subs' => DB::select('SELECT s.*, c.name AS customer_name, c.email, c.company, p.name AS plan_name, a.name AS agent_name FROM subscriptions s
                JOIN customers c ON c.id = s.customer_id LEFT JOIN plans p ON p.id = s.plan_id LEFT JOIN agents a ON a.id = s.agent_id ORDER BY s.created_at DESC LIMIT 50'),
            'payments' => DB::select('SELECT pm.*, c.name AS customer_name FROM payments pm LEFT JOIN customers c ON c.id = pm.customer_id ORDER BY pm.created_at DESC LIMIT 20'),
            'tax' => Settings::get('stripe_tax') === '1',
        ]);
    }

    public function saveStripe(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $key = trim((string) ($_POST['secret_key'] ?? ''));
        if ($key !== '') {
            if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $key)) {
                Session::flash('error', 'That does not look like a Stripe secret key. It starts with sk_test_ or sk_live_.');
                redirect('/admin/payments');
            }
            $previous = Settings::get('stripe_secret_key');
            Settings::set('stripe_secret_key', Crypt::encrypt($key));
            try {
                // Check the key with an endpoint the site really needs (works for restricted keys).
                Stripe::request('GET', 'products', ['limit' => 1]);
            } catch (\Throwable $e) {
                Settings::set('stripe_secret_key', $previous);
                Session::flash('error', 'Stripe rejected the key: ' . $e->getMessage() . ' If you use a restricted key, give it the permissions listed on this page.');
                redirect('/admin/payments');
            }
            // The account name is a nice-to-have; restricted keys often cannot read it.
            try {
                $acct = Stripe::request('GET', 'account');
                $name = $acct['settings']['dashboard']['display_name'] ?? ($acct['business_profile']['name'] ?? $acct['id'] ?? '');
            } catch (\Throwable) {
                $name = str_starts_with($key, 'rk_') ? 'Connected with a restricted key' : 'Connected';
            }
            Settings::set('stripe_account_name', (string) $name);
            // One key is all you need: connect the webhook and push every plan to Stripe.
            $msgs = ['Stripe connected (' . Stripe::mode() . ' mode).'];
            try {
                Billing::connectWebhook(url('/webhooks/stripe'));
                $msgs[] = 'Webhook created.';
            } catch (\Throwable $e) {
                $msgs[] = 'Webhook not created: ' . $e->getMessage();
            }
            $synced = Billing::syncAll();
            $msgs[] = count($synced) . ' plan(s) synced.';
            Session::flash('status', implode(' ', $msgs));
        }
        Settings::set('stripe_tax', !empty($_POST['stripe_tax']) ? '1' : '0');
        if ($key === '') {
            Session::flash('status', 'Payment settings saved.');
        }
        redirect('/admin/payments');
    }

    public function connectWebhook(): void
    {
        Auth::require();
        Session::verifyCsrf();
        try {
            Billing::connectWebhook(url('/webhooks/stripe'));
            Session::flash('status', 'Webhook connected to ' . url('/webhooks/stripe') . '.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Could not create the webhook: ' . $e->getMessage());
        }
        redirect('/admin/payments');
    }

    public function syncAll(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $res = Billing::syncAll();
        Session::flash('status', $res ? implode(' ', $res) : 'There are no plans to sync.');
        redirect('/admin/payments');
    }

    public function disconnect(): void
    {
        Auth::require();
        Session::verifyCsrf();
        foreach (['stripe_secret_key', 'stripe_webhook_secret', 'stripe_webhook_id', 'stripe_webhook_mode', 'stripe_account_name'] as $k) {
            Settings::set($k, '');
        }
        Session::flash('status', 'Stripe disconnected. Checkout is switched off until you add a key again.');
        redirect('/admin/payments');
    }

    public function customers(): void
    {
        Auth::require();
        $q = Request::query('q');
        $params = [];
        $where = '1=1';
        if ($q !== '') {
            $where = '(c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like];
        }
        $this->render('admin/customers', [
            'title' => 'Customers',
            'q' => $q,
            'customers' => $list = DB::select("SELECT c.*, (SELECT COUNT(*) FROM subscriptions s WHERE s.customer_id = c.id AND s.status IN ('active','trialing','past_due','free')) AS active_subs
                FROM customers c WHERE $where ORDER BY c.created_at DESC LIMIT 200", $params),
            'money' => \App\Services\Billing::economics(array_column($list, 'id')),
        ]);
    }

    public function customer(string $id): void
    {
        Auth::require();
        $c = DB::first('SELECT * FROM customers WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        $this->render('admin/customer', [
            'title' => $c['company'] ?: $c['name'],
            'c' => $c,
            'subs' => \App\Services\Entitlements::subscriptions((int) $c['id']),
            'controls' => \App\Services\AgentControl::forCustomer((int) $c['id']),
            'payments' => DB::select('SELECT * FROM payments WHERE customer_id = ? ORDER BY created_at DESC', [$c['id']]),
            'brands' => DB::select("SELECT b.*, (SELECT COUNT(*) FROM posts p WHERE p.brand_id = b.id) AS post_count FROM brands b WHERE owner_type = 'customer' AND owner_id = ?", [$c['id']]),
            'plans' => DB::select("SELECT p.id, p.name, p.price_monthly, p.price_yearly, a.name AS agent_name FROM plans p JOIN agents a ON a.id = p.agent_id WHERE p.status = 'active' ORDER BY a.sort, a.name, p.sort"),
            'money' => \App\Services\Billing::economics([(int) $c['id']])[(int) $c['id']],
        ]);
    }

    // ------------------------------------------------------------ free access and invitations

    public function createCustomer(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $d = ['name' => trim((string) Request::input('name')), 'email' => strtolower(trim((string) Request::input('email'))), 'company' => trim((string) Request::input('company'))];
        $v = (new \App\Core\Validator($d))
            ->required('name', 'Enter their name.')
            ->required('email', 'Enter their email address.')
            ->email('email', 'Enter a valid email address.')
            ->check(!DB::first('SELECT id FROM customers WHERE email = ?', [$d['email']]), 'email', 'There is already an account with this email. Open it from the list below.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $d);
            redirect('/admin/customers');
        }
        $id = DB::insert('customers', $d + ['company' => $d['company'] ?: null, 'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
        $sent = !empty($_POST['invite']) && $this->invite((int) $id);
        Session::flash('status', 'Account created for ' . $d['name'] . '.' . ($sent ? ' We emailed them a link to set their password.' : '') . ' Now give them access to an agent below.');
        redirect('/admin/customers/' . $id);
    }

    public function sendInvite(string $id): void
    {
        Auth::require();
        Session::verifyCsrf();
        $c = DB::first('SELECT id, email FROM customers WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        if ($this->invite((int) $c['id'])) {
            Session::flash('status', 'Invitation sent to ' . $c['email'] . '. The link works for 7 days.');
        } else {
            Session::flash('error', 'Could not send the email. Check Settings > Email.');
        }
        redirect('/admin/customers/' . $c['id']);
    }

    private function invite(int $customerId): bool
    {
        $c = DB::first('SELECT * FROM customers WHERE id = ?', [$customerId]);
        $token = bin2hex(random_bytes(32));
        DB::run('DELETE FROM password_resets WHERE customer_id = ?', [$customerId]);
        DB::insert('password_resets', ['customer_id' => $customerId, 'token_hash' => hash('sha256', $token), 'created_at' => now(), 'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days'))]);
        $agents = array_column(DB::select("SELECT DISTINCT a.name FROM subscriptions s JOIN agents a ON a.id = s.agent_id WHERE s.customer_id = ? AND s.status IN ('active','trialing','past_due','free')", [$customerId]), 'name');
        $ok = \App\Core\Mailer::send($c['email'], 'Your British AI Agents account is ready', View::render('emails/invite', ['customer' => $c, 'agents' => $agents, 'link' => url('/reset-password/' . $token)]));
        if (!$ok) {
            Log::error('Invite email to customer ' . $customerId . ' failed.');
        }
        return $ok;
    }

    /** Open the customer's dashboard as our team, to connect accounts and set agents up for them. */
    public function manage(string $id): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $c = DB::first('SELECT * FROM customers WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        Log::info('Admin ' . $user['email'] . ' opened the account of customer ' . $c['id'] . ' to set it up.');
        \App\Core\CustomerAuth::actAs($c, (int) $user['id']);
        Session::flash('status', 'You are now setting up ' . ($c['company'] ?: $c['name']) . '\'s agents. Anything you connect is saved to their account.');
        redirect('/app');
    }

    /**
     * Add an agent to a customer's account, three ways:
     *  - free: no charge, optionally until a date (trials, demos, partners);
     *  - invoice: they pay us outside Stripe (invoice, bank transfer, Direct Debit) at an agreed monthly price;
     *  - card: we email them a link to subscribe by card through Stripe (the agent starts when they pay).
     */
    public function grantFree(string $id): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $c = DB::first('SELECT * FROM customers WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        $back = '/admin/customers/' . $c['id'];
        $plan = DB::first('SELECT p.*, a.name AS agent_name FROM plans p JOIN agents a ON a.id = p.agent_id WHERE p.id = ?', [(int) Request::input('plan_id')]);
        if (!$plan) {
            Session::flash('error', 'Choose an agent and plan.');
            redirect($back);
        }
        $how = in_array(Request::input('how'), ['free', 'invoice', 'card'], true) ? (string) Request::input('how') : 'free';
        $note = mb_substr(trim((string) Request::input('note')), 0, 255) ?: null;

        if ($how === 'card') {
            $link = url('/checkout/' . (int) $plan['id']) . (Request::input('interval') === 'year' ? '?interval=year' : '');
            $ok = \App\Core\Mailer::send($c['email'], 'Start ' . $plan['agent_name'] . ' with British AI Agents',
                View::render('emails/pay-link', ['customer' => $c, 'plan' => $plan, 'link' => $link, 'yearly' => Request::input('interval') === 'year']));
            Log::info('Admin ' . $user['email'] . ' sent customer ' . $c['id'] . ' a payment link for plan ' . $plan['id'] . '.');
            Session::flash($ok ? 'status' : 'error', $ok ? 'We emailed ' . $c['email'] . ' a link to start ' . $plan['agent_name'] . ' (' . $plan['name'] . ') by card. The agent starts when they pay. Link: ' . $link : 'Could not send the email. Check Settings > Email. The link is: ' . $link);
            redirect($back);
        }

        $end = null;
        $price = null;
        if ($how === 'free') {
            $until = trim((string) Request::input('until'));
            if ($until !== '') {
                $ts = strtotime($until . ' 23:59:59');
                if (!$ts || $ts < time()) {
                    Session::flash('error', 'Choose an end date in the future, or leave it empty for no end date.');
                    redirect($back);
                }
                $end = date('Y-m-d H:i:s', $ts);
            }
        } else {
            $raw = trim(str_replace([',', '£'], '', (string) Request::input('price')));
            if ($raw !== '' && (!is_numeric($raw) || (float) $raw < 0)) {
                Session::flash('error', 'Enter the agreed monthly price in pounds, for example 99 or 149.50, or leave it empty for the plan price.');
                redirect($back);
            }
            $price = $raw === '' ? (int) $plan['price_monthly'] : (int) round((float) $raw * 100);
        }
        // Replace any earlier access we added to the same agent (free or billed by us). Stripe subscriptions are left alone.
        DB::run("UPDATE subscriptions SET status = 'ended', updated_at = ? WHERE customer_id = ? AND agent_id = ? AND billing_interval IN ('free','manual') AND status IN ('free','active')", [now(), $c['id'], $plan['agent_id']]);
        DB::insert('subscriptions', ['customer_id' => $c['id'], 'plan_id' => $plan['id'], 'agent_id' => $plan['agent_id'],
            'stripe_subscription_id' => ($how === 'free' ? 'free_' : 'manual_') . bin2hex(random_bytes(10)),
            'billing_interval' => $how === 'free' ? 'free' : 'manual', 'status' => $how === 'free' ? 'free' : 'active',
            'current_period_end' => $end, 'cancel_at_period_end' => 0, 'custom_price' => $price, 'admin_note' => $note,
            'created_at' => now(), 'updated_at' => now()]);
        Log::info('Admin ' . $user['email'] . ' added ' . $plan['agent_name'] . ' (' . $how . ') to customer ' . $c['id'] . '.');
        $sent = !empty($_POST['invite']) && $this->invite((int) $c['id']);
        Session::flash('status', $plan['agent_name'] . ' added' . ($how === 'free' ? ' free' . ($end ? ' until ' . uk_date($end) : ', with no end date') : ', billed by us at ' . pounds((int) $price, true) . ' a month') . '.' . ($sent ? ' We emailed them a link to sign in.' : ''));
        redirect($back);
    }

    /** End an agent our team added (free or billed by us). Their saved work stays. */
    public function endFree(string $id, string $sid): void
    {
        Auth::require();
        Session::verifyCsrf();
        DB::run("UPDATE subscriptions SET status = 'ended', updated_at = ? WHERE id = ? AND customer_id = ? AND billing_interval IN ('free','manual') AND status IN ('free','active')", [now(), (int) $sid, (int) $id]);
        Session::flash('status', 'Access ended. Their saved work stays, so it is there if they come back.');
        redirect('/admin/customers/' . (int) $id);
    }

    public function runAutopilot(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $log = \App\Services\Autopilot::run(true);
        Session::flash('status', 'Autopilot ran now. ' . ($log ? implode('. ', array_slice($log, 0, 6)) . '.' : 'Nothing was due.'));
        redirect('/admin/integrations#cron');
    }

    public function newCronKey(): void
    {
        Auth::require();
        Session::verifyCsrf();
        Settings::set('cron_key', bin2hex(random_bytes(16)));
        Session::flash('status', 'New scheduled-task address created. Update it in My20i.');
        redirect('/admin/integrations#cron');
    }
}
