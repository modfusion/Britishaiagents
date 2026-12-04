<?php $old = App\Core\Session::getFlash('old', []); ?>
<header class="admin-head"><div><h1>Customers</h1><p class="muted">Everyone with an account on the website.</p></div></header>
<form class="glass admin-card" method="post" action="/admin/customers" novalidate>
  <?= csrf_field() ?>
  <h2>Add a customer</h2>
  <p class="muted small">Create an account for someone, then add agents to it on the next page: free, billed by us, or paid by card. We email them a link to set their password.</p>
  <div class="form-grid">
    <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="n-name">Name</label><input id="n-name" name="name" type="text" value="<?= e($old['name'] ?? '') ?>"><?= error_for('name') ?></div>
    <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="n-email">Email</label><input id="n-email" name="email" type="email" value="<?= e($old['email'] ?? '') ?>"><?= error_for('email') ?></div>
    <div class="field"><label for="n-company">Company <span class="hint">(optional)</span></label><input id="n-company" name="company" type="text" value="<?= e($old['company'] ?? '') ?>"></div>
  </div>
  <button class="btn btn-primary btn-sm mt-1" type="submit">Create account</button>
</form>
<form class="glass filters" method="get" action="/admin/customers" style="grid-template-columns:1fr auto">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" placeholder="Name, email or company" value="<?= e($q) ?>"></div>
  <div class="filter-actions"><button class="btn btn-primary btn-sm" type="submit">Search</button></div>
</form>
<section class="glass admin-card mt-1">
  <?php if (!$customers): ?><div class="empty"><p>No customers yet. They appear here when someone creates an account.</p></div><?php else: ?>
  <?php $tv = array_sum(array_column($money, 'value')); $ta = array_sum(array_column($money, 'ai')); ?>
  <p class="small mb-1">Shown below: <strong><?= pounds($tv, true) ?></strong> a month in subscriptions, <strong><?= pounds($ta, true) ?></strong> AI cost so far in <?= e(date('F')) ?>, margin <strong><?= pounds($tv - $ta, true) ?></strong>.</p>
  <div class="table-wrap"><table class="lead-table">
    <thead><tr><th>Customer</th><th>Agents</th><th>Value a month</th><th>AI cost, <?= e(date('M')) ?></th><th>Margin</th><th>Joined</th><th>Last sign-in</th></tr></thead>
    <tbody>
    <?php foreach ($customers as $c): $m = $money[(int) $c['id']] ?? ['value' => 0, 'ai' => 0, 'free_value' => 0]; ?>
      <tr>
        <td><a class="lead-link" href="/admin/customers/<?= (int) $c['id'] ?>"><strong><?= e($c['company'] ?: $c['name']) ?></strong><span><?= e($c['name']) ?>, <?= e($c['email']) ?></span></a></td>
        <td class="small"><?= (int) $c['active_subs'] ?></td>
        <td class="small"><?= pounds($m['value'], true) ?><?= $m['free_value'] > 0 ? '<br><span class="muted">+ ' . pounds($m['free_value']) . ' free</span>' : '' ?></td>
        <td class="small"><?= pounds($m['ai'], true) ?></td>
        <td class="small<?= $m['value'] - $m['ai'] < 0 ? ' field-error' : '' ?>"><?= pounds($m['value'] - $m['ai'], true) ?></td>
        <td class="muted small"><?= e(uk_date($c['created_at'])) ?></td>
        <td class="muted small"><?= $c['last_login_at'] ? e(uk_date($c['last_login_at'], true)) : 'Never' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
