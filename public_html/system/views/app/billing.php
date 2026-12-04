<header class="admin-head">
  <div><h1>Billing</h1><p class="muted">Subscriptions, invoices and payment details.</p></div>
  <?php if (!empty($customer['stripe_customer_id'])): ?>
    <form method="post" action="/app/billing/portal"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Update card, change or cancel plan</button></form>
  <?php endif; ?>
</header>
<section class="glass admin-card">
  <h2>Subscriptions</h2>
  <?php if (!$subs): ?><div class="empty"><p>You have no subscriptions yet.</p><a class="btn btn-ghost btn-sm" href="/pricing">See plans</a></div>
  <?php else: ?>
    <div class="table-wrap"><table class="lead-table">
      <thead><tr><th>Agent and plan</th><th>Status</th><th>Billing</th><th>Renews or ends</th></tr></thead>
      <tbody>
      <?php foreach ($subs as $s): ?>
        <tr>
          <td><strong><?= e($s['agent_name'] ?? 'Agent') ?></strong><br><span class="muted small"><?= e($s['plan_name'] ?? '') ?></span></td>
          <td><?= partial('sub-status', ['status' => $s['status']]) ?></td>
          <td class="muted small"><?= $s['billing_interval'] === 'free' ? 'Free, no card needed' : ($s['billing_interval'] === 'manual' ? pounds(App\Services\Billing::monthlyValue($s), true) . ' a month, invoiced by us' : ($s['billing_interval'] === 'year' ? pounds((int) $s['price_yearly']) . ' a year' : pounds((int) $s['price_monthly']) . ' a month')) ?></td>
          <td class="muted small"><?= $s['current_period_end'] ? ($s['cancel_at_period_end'] || $s['billing_interval'] === 'free' ? 'Ends ' : '') . e(uk_date($s['current_period_end'])) : ($s['billing_interval'] === 'free' ? 'No end date' : '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<section class="glass admin-card mt-1">
  <h2>Invoices</h2>
  <?php if (!$payments): ?><p class="muted small">Invoices appear here after your first payment.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="lead-table">
      <thead><tr><th>Date</th><th>Description</th><th>Amount</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td class="muted small nowrap"><?= e(uk_date($p['created_at'])) ?></td>
          <td class="small"><?= e($p['description']) ?></td>
          <td class="nowrap"><?= pounds((int) $p['amount'], true) ?></td>
          <td><span class="pill <?= $p['status'] === 'paid' ? 's-won' : 's-new' ?>"><?= $p['status'] === 'paid' ? 'Paid' : 'Failed' ?></span></td>
          <td class="right"><?php if ($p['invoice_url']): ?><a class="link small" href="<?= e($p['invoice_url']) ?>" target="_blank" rel="noopener">View invoice</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
