<header class="admin-head"><div><h1>Payments</h1><p class="muted">Stripe connection, subscriptions and revenue.</p></div></header>

<div class="stat-row">
  <div class="glass stat"><span>Monthly recurring revenue</span><strong><?= pounds($mrr) ?></strong></div>
  <div class="glass stat"><span>Active subscriptions</span><strong><?= $activeSubs ?></strong></div>
  <div class="glass stat"><span>On free trial</span><strong><?= $trialing ?></strong></div>
  <div class="glass stat"><span>Paid in the last 30 days</span><strong><?= pounds($revenue30) ?></strong></div>
</div>

<div class="admin-grid">
  <section class="glass admin-card">
    <div class="card-head"><h2>Stripe</h2><?php if ($configured): ?><span class="pill <?= $mode === 'live' ? 's-won' : 's-proposal' ?>"><?= $mode === 'live' ? 'Live mode' : 'Test mode' ?></span><?php endif; ?></div>
    <?php if ($configured): ?>
      <dl class="details">
        <div><dt>Account</dt><dd><?= e(setting('stripe_account_name') ?: 'Connected') ?></dd></div>
        <div><dt>Secret key</dt><dd><?= e($keyMask) ?></dd></div>
        <div><dt>Webhook</dt><dd><?= $webhookOk ? 'Connected (' . e($webhookId) . ')' : '<span class="field-error">Not connected</span>' ?></dd></div>
        <div><dt>Last event</dt><dd><?= e($lastWebhook ?: 'None yet') ?></dd></div>
      </dl>
    <?php else: ?>
      <p class="muted">Paste your Stripe secret key to start selling. We will create the webhook and push every plan to Stripe for you.</p>
    <?php endif; ?>
    <form method="post" action="/admin/payments" class="mt-1" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="secret_key"><?= $configured ? 'Replace secret key' : 'Stripe secret key' ?></label><input id="secret_key" name="secret_key" type="password" autocomplete="off" placeholder="sk_live_... or sk_test_..."></div>
      <p class="muted small" style="margin:.4rem 0 0">Find it in Stripe under Developers, API keys. Use the <b>secret key</b> (sk_) or a <b>restricted key</b> (rk_). The publishable key is not needed, because customers pay on Stripe's own checkout page. Start with a test key to try a payment, then switch to your live key.</p>
      <label class="check mt-1"><input type="checkbox" name="stripe_tax" value="1"<?= $tax ? ' checked' : '' ?>> Use Stripe Tax to add VAT at checkout (set up Stripe Tax in your Stripe account first)</label>
      <button class="btn btn-primary mt-1" type="submit"><?= $configured ? 'Save' : 'Connect Stripe' ?></button>
    </form>
    <?php if ($configured): ?>
      <div class="btn-row mt-1">
        <form method="post" action="/admin/payments/webhook"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Reconnect webhook</button></form>
        <form method="post" action="/admin/payments/sync"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Sync all plans</button></form>
        <form method="post" action="/admin/payments/disconnect" data-confirm="Disconnect Stripe? Checkout stops working until you add a key again."><?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Disconnect</button></form>
      </div>
    <?php endif; ?>
  </section>
  <div class="stack">
  <section class="glass admin-card">
    <h2>Using a restricted key?</h2>
    <p class="muted small">In Stripe, edit the restricted key and set these permissions:</p>
    <dl class="details">
      <div><dt>Write</dt><dd>Products, Prices, Customers, Checkout Sessions, Customer portal, Webhook Endpoints</dd></div>
      <div><dt>Read</dt><dd>Subscriptions, Invoices</dd></div>
      <div><dt>Optional</dt><dd>Accounts: Read, to show your account name here</dd></div>
    </dl>
  </section>
  <section class="glass admin-card">
    <h2>Before you take live payments</h2>
    <ul class="ticks small">
      <li>In Stripe, open Settings, Billing, Customer portal and press Save once, so customers can manage their plans.</li>
      <li>Set your business name, logo and colours in Stripe branding settings for checkout.</li>
      <li>Add your company details and VAT number in Admin, Settings.</li>
      <li>Make a test purchase with a test key and the card 4242 4242 4242 4242.</li>
    </ul>
  </section>
  </div>
</div>

<section class="glass admin-card mt-1">
  <h2>Subscriptions</h2>
  <?php if (!$subs): ?><p class="muted small mb-0">No subscriptions yet.</p><?php else: ?>
  <div class="table-wrap"><table class="lead-table">
    <thead><tr><th>Customer</th><th>Agent and plan</th><th>Status</th><th>Renews or ends</th></tr></thead>
    <tbody>
    <?php foreach ($subs as $s): ?>
      <tr>
        <td><a class="lead-link" href="/admin/customers/<?= (int) $s['customer_id'] ?>"><strong><?= e($s['company'] ?: $s['customer_name']) ?></strong><span><?= e($s['email']) ?></span></a></td>
        <td class="small"><?= e(($s['agent_name'] ?? '') . ', ' . ($s['plan_name'] ?? '')) ?> <span class="muted">(<?= $s['billing_interval'] === 'year' ? 'yearly' : 'monthly' ?>)</span></td>
        <td><?= partial('sub-status', ['status' => $s['status']]) ?></td>
        <td class="muted small"><?= $s['current_period_end'] ? ($s['cancel_at_period_end'] ? 'Ends ' : '') . e(uk_date($s['current_period_end'])) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="glass admin-card mt-1">
  <h2>Recent payments</h2>
  <?php if (!$payments): ?><p class="muted small mb-0">No payments yet.</p><?php else: ?>
  <div class="table-wrap"><table class="lead-table">
    <thead><tr><th>Date</th><th>Customer</th><th>Amount</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr><td class="muted small nowrap"><?= e(uk_date($p['created_at'], true)) ?></td><td class="small"><?= e($p['customer_name'] ?? 'Unknown') ?></td><td><?= pounds((int) $p['amount'], true) ?></td>
      <td><span class="pill <?= $p['status'] === 'paid' ? 's-won' : 's-new' ?>"><?= $p['status'] === 'paid' ? 'Paid' : 'Failed' ?></span></td>
      <td class="right"><?php if ($p['invoice_url']): ?><a class="link small" href="<?= e($p['invoice_url']) ?>" target="_blank" rel="noopener">Invoice</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
