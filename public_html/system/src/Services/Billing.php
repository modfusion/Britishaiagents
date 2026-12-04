<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/** Keeps Stripe in step with our plans, and our subscriptions in step with Stripe. */
final class Billing
{
    public const WEBHOOK_EVENTS = [
        'checkout.session.completed',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.paid',
        'invoice.payment_failed',
    ];

    public const ACTIVE_STATUSES = ['active', 'trialing', 'past_due', 'free'];

    // ---------------------------------------------------------------- Plans -> Stripe

    /** Create or update the Stripe product and prices for a plan. Returns a human summary. */
    public static function syncPlan(int $planId): string
    {
        $plan = Catalog::plan($planId) ?? throw new \RuntimeException('Plan not found.');
        $agent = Catalog::agentById((int) $plan['agent_id']);
        $mode = Stripe::mode();
        // Switching between test and live keys means the stored IDs belong to another account mode.
        if ($plan['stripe_mode'] && $plan['stripe_mode'] !== $mode) {
            foreach (['stripe_product_id', 'stripe_price_monthly', 'stripe_amount_monthly', 'stripe_price_yearly', 'stripe_amount_yearly', 'stripe_price_setup', 'stripe_amount_setup'] as $k) {
                $plan[$k] = null;
            }
        }
        $name = ($agent['name'] ?? 'Agent') . ' – ' . $plan['name'];
        $active = $plan['status'] === 'active' && ($agent['status'] ?? '') === 'published';
        $meta = ['metadata' => ['plan_id' => (string) $plan['id'], 'agent' => (string) ($agent['slug'] ?? '')]];

        try {
            if (!$plan['stripe_product_id']) {
                $product = Stripe::request('POST', 'products', ['name' => $name, 'description' => $plan['description'] ?: null, 'active' => $active] + $meta, 'product-plan-' . $plan['id'] . '-' . $mode . '-' . bin2hex(random_bytes(4)));
                $plan['stripe_product_id'] = $product['id'];
            } else {
                Stripe::request('POST', 'products/' . $plan['stripe_product_id'], ['name' => $name, 'description' => $plan['description'] ?: '', 'active' => $active]);
            }

            $update = ['stripe_mode' => $mode, 'stripe_product_id' => $plan['stripe_product_id']];
            $prices = [
                'monthly' => [(int) $plan['price_monthly'], ['interval' => 'month']],
                'yearly' => [(int) $plan['price_yearly'], ['interval' => 'year']],
                'setup' => [(int) $plan['setup_fee'], null],
            ];
            $defaultPrice = null;
            foreach ($prices as $key => [$amount, $recurring]) {
                $idCol = 'stripe_price_' . $key;
                $amtCol = 'stripe_amount_' . $key;
                $existing = $plan[$idCol];
                if ($amount > 0 && $existing && (int) $plan[$amtCol] === $amount) {
                    $defaultPrice ??= $key === 'monthly' ? $existing : null;
                    continue; // unchanged
                }
                if ($existing) {
                    // Stripe prices cannot change amount: archive the old one.
                    try {
                        Stripe::request('POST', 'prices/' . $existing, ['active' => false]);
                    } catch (StripeException $e) {
                        Log::info('Could not archive price ' . $existing . ': ' . $e->getMessage());
                    }
                }
                if ($amount > 0) {
                    $price = Stripe::request('POST', 'prices', [
                        'product' => $plan['stripe_product_id'],
                        'currency' => $plan['currency'] ?: 'gbp',
                        'unit_amount' => $amount,
                        'recurring' => $recurring,
                        'nickname' => $plan['name'] . ' ' . $key,
                    ] + $meta);
                    $update[$idCol] = $price['id'];
                    $update[$amtCol] = $amount;
                    if ($key === 'monthly') {
                        $defaultPrice = $price['id'];
                    }
                } else {
                    $update[$idCol] = null;
                    $update[$amtCol] = null;
                }
            }
            if ($defaultPrice) {
                Stripe::request('POST', 'products/' . $plan['stripe_product_id'], ['default_price' => $defaultPrice]);
            }
            $update['synced_at'] = now();
            $update['sync_error'] = null;
            DB::update('plans', $update, 'id = :id', ['id' => $plan['id']]);
            return 'Synced ' . $name . ' to Stripe (' . $mode . ' mode).';
        } catch (\Throwable $e) {
            DB::update('plans', ['sync_error' => mb_substr($e->getMessage(), 0, 250)], 'id = :id', ['id' => $plan['id']]);
            throw $e;
        }
    }

    public static function syncAll(): array
    {
        $done = [];
        foreach (DB::select('SELECT id FROM plans') as $p) {
            try {
                $done[] = self::syncPlan((int) $p['id']);
            } catch (\Throwable $e) {
                $done[] = 'Plan ' . $p['id'] . ': ' . $e->getMessage();
            }
        }
        return $done;
    }

    /** Create the webhook endpoint in Stripe and store its signing secret. */
    public static function connectWebhook(string $url): string
    {
        $existing = Settings::get('stripe_webhook_id');
        if ($existing && Settings::get('stripe_webhook_mode') === Stripe::mode()) {
            try {
                Stripe::request('DELETE', 'webhook_endpoints/' . $existing);
            } catch (StripeException) {
            }
        }
        $ep = Stripe::request('POST', 'webhook_endpoints', [
            'url' => $url,
            'enabled_events' => self::WEBHOOK_EVENTS,
            'description' => 'British AI Agents website',
        ]);
        Settings::set('stripe_webhook_id', $ep['id']);
        Settings::set('stripe_webhook_secret', Crypt::encrypt((string) $ep['secret']));
        Settings::set('stripe_webhook_mode', Stripe::mode());
        return $ep['id'];
    }

    // ---------------------------------------------------------------- Checkout

    public static function stripeCustomerId(array $customer): string
    {
        $mode = Stripe::mode();
        if ($customer['stripe_customer_id'] && $customer['stripe_mode'] === $mode) {
            return $customer['stripe_customer_id'];
        }
        $c = Stripe::request('POST', 'customers', [
            'email' => $customer['email'],
            'name' => $customer['name'],
            'metadata' => ['customer_id' => (string) $customer['id'], 'company' => (string) $customer['company']],
        ]);
        DB::update('customers', ['stripe_customer_id' => $c['id'], 'stripe_mode' => $mode, 'updated_at' => now()], 'id = :id', ['id' => $customer['id']]);
        return $c['id'];
    }

    public static function checkoutUrl(array $customer, array $plan, string $interval): string
    {
        if ($plan['stripe_mode'] !== Stripe::mode() || !$plan['stripe_product_id']) {
            self::syncPlan((int) $plan['id']);
            $plan = Catalog::plan((int) $plan['id']);
        }
        $priceId = $interval === 'year' ? $plan['stripe_price_yearly'] : $plan['stripe_price_monthly'];
        if (!$priceId) {
            throw new \RuntimeException('This plan is not available with ' . ($interval === 'year' ? 'yearly' : 'monthly') . ' billing.');
        }
        $items = [['price' => $priceId, 'quantity' => 1]];
        if ($plan['stripe_price_setup']) {
            $items[] = ['price' => $plan['stripe_price_setup'], 'quantity' => 1];
        }
        $params = [
            'mode' => 'subscription',
            'customer' => self::stripeCustomerId($customer),
            'client_reference_id' => (string) $customer['id'],
            'line_items' => $items,
            'success_url' => url('/app?checkout=success&session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => url('/pricing?checkout=cancelled'),
            'allow_promotion_codes' => true,
            'billing_address_collection' => 'auto',
            'customer_update' => ['address' => 'auto', 'name' => 'auto'],
            'metadata' => ['plan_id' => (string) $plan['id'], 'customer_id' => (string) $customer['id']],
            'subscription_data' => ['metadata' => ['plan_id' => (string) $plan['id'], 'customer_id' => (string) $customer['id']]],
        ];
        if ((int) $plan['trial_days'] > 0) {
            $params['subscription_data']['trial_period_days'] = (int) $plan['trial_days'];
        }
        if (Settings::get('stripe_tax') === '1') {
            $params['automatic_tax'] = ['enabled' => true];
            $params['tax_id_collection'] = ['enabled' => true];
        }
        $session = Stripe::request('POST', 'checkout/sessions', $params);
        return (string) $session['url'];
    }

    public static function portalUrl(array $customer): string
    {
        $s = Stripe::request('POST', 'billing_portal/sessions', [
            'customer' => self::stripeCustomerId($customer),
            'return_url' => url('/app/billing'),
        ]);
        return (string) $s['url'];
    }

    // ---------------------------------------------------------------- Stripe -> us

    public static function handleEvent(array $event): void
    {
        $seen = DB::first('SELECT id FROM webhook_events WHERE stripe_event_id = ?', [$event['id']]);
        if ($seen) {
            return;
        }
        $obj = $event['data']['object'] ?? [];
        switch ($event['type']) {
            case 'checkout.session.completed':
                if (!empty($obj['subscription'])) {
                    self::syncSubscription(Stripe::request('GET', 'subscriptions/' . $obj['subscription']));
                }
                break;
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                self::syncSubscription($obj);
                break;
            case 'invoice.paid':
            case 'invoice.payment_failed':
                self::recordInvoice($obj, $event['type'] === 'invoice.paid' ? 'paid' : 'failed');
                break;
        }
        DB::insert('webhook_events', ['stripe_event_id' => $event['id'], 'type' => $event['type'], 'created_at' => now()]);
    }

    private static function customerFromStripe(string $stripeCustomerId, array $metadata = []): ?array
    {
        $c = DB::first('SELECT * FROM customers WHERE stripe_customer_id = ?', [$stripeCustomerId]);
        if (!$c && !empty($metadata['customer_id'])) {
            $c = DB::first('SELECT * FROM customers WHERE id = ?', [(int) $metadata['customer_id']]);
        }
        return $c;
    }

    public static function syncSubscription(array $sub): ?int
    {
        $customer = self::customerFromStripe((string) ($sub['customer'] ?? ''), $sub['metadata'] ?? []);
        if (!$customer) {
            Log::error('Stripe subscription ' . ($sub['id'] ?? '?') . ' has no matching customer.');
            return null;
        }
        $item = $sub['items']['data'][0] ?? [];
        $priceId = (string) ($item['price']['id'] ?? '');
        $plan = null;
        if (!empty($sub['metadata']['plan_id'])) {
            $plan = Catalog::plan((int) $sub['metadata']['plan_id']);
        }
        if (!$plan && $priceId) {
            $plan = Catalog::hydratePlan(DB::first('SELECT * FROM plans WHERE stripe_price_monthly = ? OR stripe_price_yearly = ?', [$priceId, $priceId]));
        }
        $periodEnd = $sub['current_period_end'] ?? ($item['current_period_end'] ?? null);
        $data = [
            'customer_id' => $customer['id'],
            'plan_id' => $plan['id'] ?? null,
            'agent_id' => $plan['agent_id'] ?? null,
            'stripe_price_id' => $priceId ?: null,
            'billing_interval' => $item['price']['recurring']['interval'] ?? null,
            'status' => (string) ($sub['status'] ?? 'incomplete'),
            'current_period_end' => $periodEnd ? date('Y-m-d H:i:s', (int) $periodEnd) : null,
            'cancel_at_period_end' => !empty($sub['cancel_at_period_end']) || !empty($sub['cancel_at']) ? 1 : 0,
            'updated_at' => now(),
        ];
        $existing = DB::first('SELECT id, status FROM subscriptions WHERE stripe_subscription_id = ?', [$sub['id']]);
        if ($existing) {
            DB::update('subscriptions', $data, 'id = :id', ['id' => $existing['id']]);
            return (int) $existing['id'];
        }
        $id = DB::insert('subscriptions', $data + ['stripe_subscription_id' => $sub['id'], 'created_at' => now()]);
        if (in_array($data['status'], self::ACTIVE_STATUSES, true)) {
            self::welcome($customer, $plan);
        }
        return $id;
    }

    private static function recordInvoice(array $inv, string $status): void
    {
        $customer = self::customerFromStripe((string) ($inv['customer'] ?? ''));
        $row = [
            'customer_id' => $customer['id'] ?? null,
            'amount' => (int) ($status === 'paid' ? ($inv['amount_paid'] ?? 0) : ($inv['amount_due'] ?? 0)),
            'currency' => (string) ($inv['currency'] ?? 'gbp'),
            'status' => $status,
            'description' => mb_substr((string) ($inv['lines']['data'][0]['description'] ?? 'Subscription'), 0, 250),
            'invoice_url' => $inv['hosted_invoice_url'] ?? null,
        ];
        $existing = DB::first('SELECT id FROM payments WHERE stripe_invoice_id = ?', [$inv['id']]);
        if ($existing) {
            DB::update('payments', $row, 'id = :id', ['id' => $existing['id']]);
        } else {
            DB::insert('payments', $row + ['stripe_invoice_id' => $inv['id'], 'created_at' => date('Y-m-d H:i:s', (int) ($inv['created'] ?? time()))]);
        }
        if ($status === 'failed' && $customer) {
            Mailer::send($customer['email'], 'Your payment did not go through', View::render('emails/payment-failed', ['customer' => $customer]));
        }
    }

    private static function welcome(array $customer, ?array $plan): void
    {
        $agent = $plan ? Catalog::agentById((int) $plan['agent_id']) : null;
        Mailer::send($customer['email'], 'Welcome to British AI Agents', View::render('emails/welcome', ['customer' => $customer, 'plan' => $plan, 'agent' => $agent]));
        $notify = Settings::get('notify_email') ?: Settings::get('contact_email');
        if ($notify) {
            Mailer::send($notify, 'New subscription: ' . ($customer['company'] ?: $customer['name']), View::render('emails/new-subscriber', ['customer' => $customer, 'plan' => $plan, 'agent' => $agent]));
        }
    }

    // ---------------------------------------------------------------- Reporting

    public static function mrr(): int
    {
        $total = 0;
        foreach (DB::select("SELECT s.billing_interval, s.custom_price, p.price_monthly, p.price_yearly FROM subscriptions s LEFT JOIN plans p ON p.id = s.plan_id WHERE s.status IN ('active','past_due')") as $r) {
            $total += self::monthlyValue($r);
        }
        return $total;
    }

    /** What a subscription brings in each month, in pence (0 for free access). Needs billing_interval, custom_price, price_monthly, price_yearly. */
    public static function monthlyValue(array $s): int
    {
        return match ((string) $s['billing_interval']) {
            'free' => 0,
            'manual' => $s['custom_price'] !== null ? (int) $s['custom_price'] : (int) $s['price_monthly'],
            'year' => intdiv((int) $s['price_yearly'], 12),
            default => (int) $s['price_monthly'],
        };
    }

    /** US dollars to pounds, for showing AI costs next to prices (Integrations > AI usage and credits). */
    public static function usdToGbp(): float
    {
        $r = (float) \App\Core\Settings::get('usd_gbp', '0.76');
        return $r > 0 ? $r : 0.76;
    }

    /**
     * Value and cost for customers: monthly subscription value, list value of free access, and AI cost in pence.
     * Returns [customerId => ['value' => pence, 'free_value' => pence, 'ai' => pence this month, 'ai_last' => pence last month, 'agents' => [...]]].
     */
    public static function economics(array $customerIds): array
    {
        $out = [];
        $ids = array_values(array_filter(array_map('intval', $customerIds)));
        if (!$ids) {
            return $out;
        }
        $in = implode(',', $ids);
        foreach ($ids as $id) {
            $out[$id] = ['value' => 0, 'free_value' => 0, 'ai' => 0, 'ai_last' => 0, 'agents' => []];
        }
        $rate = self::usdToGbp();
        foreach (DB::select("SELECT s.customer_id, s.agent_id, s.billing_interval, s.custom_price, s.status, p.name AS plan_name, p.price_monthly, p.price_yearly, a.name AS agent_name
            FROM subscriptions s LEFT JOIN plans p ON p.id = s.plan_id LEFT JOIN agents a ON a.id = s.agent_id
            WHERE s.customer_id IN ($in) AND s.status IN ('active','trialing','past_due','free')") as $r) {
            $cid = (int) $r['customer_id'];
            $v = $r['status'] === 'trialing' ? 0 : self::monthlyValue($r);
            $out[$cid]['value'] += $v;
            if ($r['billing_interval'] === 'free') {
                $out[$cid]['free_value'] += (int) $r['price_monthly'];
            }
            $aid = (int) $r['agent_id'];
            $out[$cid]['agents'][$aid] ??= ['agent_name' => $r['agent_name'], 'plan_name' => $r['plan_name'], 'how' => $r['billing_interval'], 'status' => $r['status'], 'value' => 0, 'ai' => 0];
            $out[$cid]['agents'][$aid]['value'] += $v;
        }
        foreach ([[date('Y-m'), 'ai'], [date('Y-m', strtotime('first day of last month')), 'ai_last']] as [$period, $key]) {
            foreach (DB::select("SELECT owner_id, agent_id, cost FROM agent_spend WHERE owner_type = 'customer' AND period = ? AND owner_id IN ($in)", [$period]) as $r) {
                $p = (int) round((float) $r['cost'] * $rate * 100);
                $cid = (int) $r['owner_id'];
                $out[$cid][$key] += $p;
                if ($key === 'ai') {
                    $aid = (int) $r['agent_id'];
                    $out[$cid]['agents'][$aid] ??= ['agent_name' => (string) DB::value('SELECT name FROM agents WHERE id = ?', [$aid]), 'plan_name' => '', 'how' => 'ended', 'status' => 'ended', 'value' => 0, 'ai' => 0];
                    $out[$cid]['agents'][$aid]['ai'] += $p;
                }
            }
        }
        return $out;
    }
}
