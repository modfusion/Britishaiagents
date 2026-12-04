<?php $back = '/admin/credits' . ($q !== '' || $filter !== '' ? '?' . http_build_query(array_filter(['q' => $q, 'show' => $filter])) : ''); ?>
<header class="admin-head">
  <div><h1>AI credits</h1><p class="muted">Every customer's agents, their AI credits for <?= e(date('F Y')) ?>, and the switch to pause them.</p></div>
  <a class="btn btn-ghost" href="/admin/integrations#usage">Credit settings</a>
</header>

<div class="stat-row">
  <div class="glass stat"><span>Customer AI cost, <?= e(date('F')) ?></span><strong>$<?= number_format($monthCost, 2) ?></strong><span><?= number_format((int) ceil($monthCost * $perUsd)) ?> credits. Our own agents: $<?= number_format($internalCost, 2) ?></span></div>
  <a class="glass stat" href="/admin/credits?show=paused"><span>Paused by us</span><strong><?= (int) $totals['paused'] ?></strong></a>
  <a class="glass stat" href="/admin/credits?show=stopped"><span>Stopped by the customer</span><strong><?= (int) $totals['stopped'] ?></strong></a>
  <a class="glass stat" href="/admin/credits?show=no_credits"><span>Out of credits</span><strong><?= (int) $totals['out'] ?></strong></a>
</div>

<form class="glass filters mb-2" method="get" action="/admin/credits" style="grid-template-columns:2fr 1fr auto">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Customer, email, company or agent"></div>
  <div class="field"><label for="show">Show</label><select id="show" name="show"><?php foreach (App\Controllers\AdminCreditsController::FILTERS as $k => $label): ?><option value="<?= e($k) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
  <div class="filter-actions"><button class="btn btn-primary btn-sm" type="submit">Apply</button><?php if ($q !== '' || $filter !== ''): ?><a class="btn btn-ghost btn-sm" href="/admin/credits">Clear</a><?php endif; ?></div>
</form>

<?php if (!$rows): ?>
  <div class="glass admin-card"><p class="mb-0">No customer agents match.</p></div>
<?php else: ?>
<div class="glass admin-card table-wrap">
  <table class="lead-table credits-table">
    <thead><tr><th>Customer</th><th>Agent</th><th>Status</th><th>Credits this month</th><th class="right">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $st = $r['st']; $action = '/admin/customers/' . (int) $r['customer_id'] . '/agents/' . (int) $r['agent_id']; ?>
      <tr>
        <td><a class="lead-link" href="/admin/customers/<?= (int) $r['customer_id'] ?>#agents"><strong><?= e($r['company'] ?: $r['name']) ?></strong><span><?= e($r['email']) ?></span></a></td>
        <td><?= e($r['agent_name']) ?></td>
        <td><?= partial('agent-state', ['st' => $st]) ?></td>
        <td>
          <span class="small"><?= number_format($st['used_display']) ?><?= $st['allowance'] > 0 ? ' of ' . number_format($st['allowance']) : ' (no limit)' ?></span>
          <?php if ($st['allowance'] > 0): ?><div class="credit-meter<?= $st['out'] ? ' is-out' : (($st['pct'] ?? 0) >= 80 ? ' is-warn' : '') ?>"><span style="width:<?= (int) $st['pct'] ?>%"></span></div><?php endif; ?>
        </td>
        <td class="right"><span class="btn-row" style="justify-content:flex-end;gap:.4rem">
          <a class="btn btn-ghost btn-sm" href="/admin/customers/<?= (int) $r['customer_id'] ?>#agents">Credits</a>
          <?php if ($st['admin_paused']): ?>
            <form method="post" action="<?= e($action) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="resume"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-primary btn-sm" type="submit">Resume</button></form>
          <?php else: ?>
            <form method="post" action="<?= e($action) ?>" data-confirm="Pause <?= e($r['agent_name']) ?> for <?= e($r['company'] ?: $r['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="pause"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-danger btn-sm" type="submit">Pause</button></form>
          <?php endif; ?>
        </span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
