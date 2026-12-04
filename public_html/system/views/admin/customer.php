<header class="admin-head">
  <div><p class="crumbs mb-0"><a href="/admin/customers">Customers</a></p><h1><?= e($c['company'] ?: $c['name']) ?></h1><p class="muted"><?= e($c['name']) ?>, joined <?= e(uk_date($c['created_at'])) ?></p></div>
  <a class="btn btn-primary" href="mailto:<?= e($c['email']) ?>">Email <?= e(explode(' ', $c['name'])[0]) ?></a>
</header>
<div class="admin-grid">
  <div class="stack">
    <?php
    $howText = function (array $s): string {
        return match ((string) $s['billing_interval']) {
            'free' => $s['current_period_end'] ? 'free until ' . uk_date($s['current_period_end']) : 'free, no end date',
            'manual' => 'billed by us, ' . pounds(App\Services\Billing::monthlyValue($s + ['price_monthly' => $s['price_monthly'] ?? 0, 'price_yearly' => 0]), true) . ' a month',
            'year' => 'card, yearly',
            default => 'card, monthly',
        };
    };
    ?>
    <section class="glass admin-card" id="value"><div class="card-head"><h2>Value and cost</h2><span class="muted small"><?= e(date('F Y')) ?></span></div>
      <?php $margin = $money['value'] - $money['ai']; ?>
      <div class="money-grid">
        <div><span>Subscriptions</span><strong><?= pounds($money['value'], true) ?></strong><em>a month</em></div>
        <div><span>AI cost so far</span><strong><?= pounds($money['ai'], true) ?></strong><em>last month <?= pounds($money['ai_last'], true) ?></em></div>
        <div><span>Margin so far</span><strong class="<?= $margin < 0 ? 'field-error' : '' ?>"><?= pounds($margin, true) ?></strong><em>before VAT, Stripe and phone costs</em></div>
        <?php if ($money['free_value'] > 0): ?><div><span>Free access worth</span><strong><?= pounds($money['free_value'], true) ?></strong><em>a month at list price</em></div><?php endif; ?>
      </div>
      <?php if ($money['agents']): ?>
      <div class="table-wrap mt-1"><table class="lead-table">
        <thead><tr><th>Agent</th><th>How they pay</th><th>Value a month</th><th>AI cost this month</th></tr></thead>
        <tbody><?php foreach ($money['agents'] as $ag): ?>
          <tr><td><?= e($ag['agent_name']) ?> <span class="muted small"><?= e($ag['plan_name']) ?></span></td>
            <td class="small"><?= e(['free' => 'Free', 'manual' => 'Billed by us', 'year' => 'Card, yearly', 'month' => 'Card, monthly', 'ended' => 'Ended'][$ag['how']] ?? ucfirst((string) $ag['how'])) ?><?= $ag['status'] === 'trialing' ? ' (trial)' : '' ?></td>
            <td><?= pounds($ag['value'], true) ?></td><td><?= pounds($ag['ai'], true) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
      <p class="muted small mt-1 mb-0">AI cost is our estimate from the tokens each agent used, converted at $1 = £<?= e(rtrim(rtrim(number_format(App\Services\Billing::usdToGbp(), 3), '0'), '.')) ?> (Integrations &gt; AI usage and credits).</p>
    </section>
    <section class="glass admin-card"><h2>Subscriptions</h2>
      <?php if (!$subs): ?><p class="muted small mb-0">No subscriptions.</p><?php else: ?>
      <ul class="mini-list"><?php foreach ($subs as $s): ?><li><span class="row-between"><span><strong><?= e($s['agent_name']) ?></strong> <span class="muted small"><?= e($s['plan_name']) ?>, <?= e($howText($s)) ?></span><?= !empty($s['admin_note']) ? '<br><span class="muted small">' . e($s['admin_note']) . '</span>' : '' ?></span>
        <span class="btn-row"><?= partial('sub-status', ['status' => $s['status']]) ?>
        <?php if (in_array($s['billing_interval'], ['free', 'manual'], true) && in_array($s['status'], ['free', 'active'], true)): ?><form method="post" action="/admin/customers/<?= (int) $c['id'] ?>/free/<?= (int) $s['id'] ?>/end" data-confirm="End <?= e($s['agent_name']) ?> for this customer now?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">End</button></form><?php endif; ?></span></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
    <section class="glass admin-card" id="agents"><h2>AI credits and agent switches</h2>
      <p class="muted small">This month's AI credits for each agent they use. Pausing stops all of that agent's work for this customer (posts, emails, calls, replies, research) and they cannot restart it. Credits reset on the 1st.</p>
      <?php if (!$controls): ?><p class="muted small mb-0">No active agents.</p><?php else: foreach ($controls as $ctl): ?>
        <?= partial('agent-control', ['cid' => $c['id'], 'aid' => $ctl['agent_id'], 'name' => $ctl['agent_name'], 'st' => $ctl, 'back' => '/admin/customers/' . (int) $c['id'] . '#agents']) ?>
      <?php endforeach; endif; ?>
    </section>
    <section class="glass admin-card" id="add-agent"><h2>Add an agent</h2>
      <p class="muted small">Give this customer any agent on any plan. They get the plan's full features and limits.</p>
      <form method="post" action="/admin/customers/<?= (int) $c['id'] ?>/free">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field full"><label for="f-plan">Agent and plan</label>
            <select id="f-plan" name="plan_id"><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['agent_name'] . ': ' . $p['name'] . ((int) $p['price_monthly'] > 0 ? ' (' . pounds((int) $p['price_monthly']) . ' a month)' : '')) ?></option><?php endforeach; ?></select></div>
          <fieldset class="field full how-pay"><legend>How they pay</legend>
            <label class="check"><input type="radio" name="how" value="free" checked> <span><strong>Free</strong>: a trial, demo or partner. No charge.</span></label>
            <label class="check"><input type="radio" name="how" value="invoice"> <span><strong>Billed by us</strong>: they pay by invoice, bank transfer or Direct Debit, outside the website.</span></label>
            <label class="check"><input type="radio" name="how" value="card"> <span><strong>By card</strong>: we email them a link to subscribe through Stripe. The agent starts when they pay.</span></label>
          </fieldset>
          <div class="field"><label for="f-until">Free until <span class="hint">(free only; empty = no end date)</span></label><input id="f-until" name="until" type="date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>"></div>
          <div class="field"><label for="f-price">Agreed price a month, £ <span class="hint">(billed by us; empty = plan price)</span></label><input id="f-price" name="price" type="text" inputmode="decimal" placeholder="For example 99"></div>
          <div class="field"><label for="f-interval">Card payments <span class="hint">(by card only)</span></label><select id="f-interval" name="interval"><option value="month">Monthly</option><option value="year">Yearly</option></select></div>
          <div class="field"><label for="f-note">Note for our team <span class="hint">(optional)</span></label><input id="f-note" name="note" type="text" maxlength="255" placeholder="For example: invoiced quarterly by Xero"></div>
          <label class="check full"><input type="checkbox" name="invite" value="1"<?= $c['last_login_at'] ? '' : ' checked' ?>> Email them a link to sign in and set a password (free and billed by us)</label>
        </div>
        <button class="btn btn-primary btn-sm mt-1" type="submit">Add agent</button>
      </form>
    </section>
    <section class="glass admin-card"><h2>Brands and content</h2>
      <?php if (!$brands): ?><p class="muted small mb-0">No brands set up yet.</p><?php else: ?>
      <ul class="mini-list"><?php foreach ($brands as $b): ?><li><span class="row-between"><strong><?= e($b['name']) ?></strong><span class="muted small"><?= (int) $b['post_count'] ?> posts</span></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>
  <div class="stack">
    <section class="glass admin-card"><h2>Details</h2>
      <dl class="details">
        <div><dt>Email</dt><dd><?= e($c['email']) ?></dd></div>
        <div><dt>Company</dt><dd><?= e($c['company'] ?: 'Not given') ?></dd></div>
        <div><dt>Stripe customer</dt><dd><?= e($c['stripe_customer_id'] ?: 'None yet') ?></dd></div>
        <div><dt>Last sign-in</dt><dd><?= $c['last_login_at'] ? e(uk_date($c['last_login_at'], true)) : 'Never' ?></dd></div>
      </dl>
      <form class="mt-1" method="post" action="/admin/customers/<?= (int) $c['id'] ?>/manage"><?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit">Set up their agents</button></form>
      <p class="muted small mt-1">Opens their dashboard so you can connect pages and mailboxes for them. Your own Facebook or LinkedIn sign-in is used when they have added you to their page.</p>
      <form class="mt-1" method="post" action="/admin/customers/<?= (int) $c['id'] ?>/invite"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Email a sign-in link</button></form>
    </section>
    <section class="glass admin-card"><h2>Payments</h2>
      <?php if (!$payments): ?><p class="muted small mb-0">No payments yet.</p><?php else: ?>
      <ul class="mini-list"><?php foreach ($payments as $p): ?><li><span class="row-between"><span class="small"><?= e(uk_date($p['created_at'])) ?></span><span><?= pounds((int) $p['amount'], true) ?> <span class="pill <?= $p['status'] === 'paid' ? 's-won' : 's-new' ?>"><?= $p['status'] === 'paid' ? 'Paid' : 'Failed' ?></span></span></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>
</div>
