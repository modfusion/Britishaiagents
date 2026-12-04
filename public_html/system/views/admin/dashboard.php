<?php
use App\Controllers\AdminController;
use App\Controllers\LeadController;
$total = array_sum($byStatus) ?: 1;
?>
<header class="admin-head">
  <div><h1>Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['name'])[0]) ?></h1><p class="muted">Here is what came in through the website.</p></div>
  <a class="btn btn-ghost" href="/admin/leads/export">Export all leads</a>
</header>

<div class="stat-row">
  <a class="glass stat" href="/admin/leads?status=new"><span>New, not yet handled</span><strong><?= $stats['new'] ?></strong></a>
  <div class="glass stat"><span>Leads in the last 7 days</span><strong><?= $stats['week'] ?></strong></div>
  <a class="glass stat" href="/admin/leads?status=call_booked"><span>Calls booked</span><strong><?= $stats['calls'] ?></strong></a>
  <a class="glass stat" href="/admin/leads?status=won"><span>Won this month</span><strong><?= $stats['won_month'] ?></strong></a>
</div>

<div class="admin-grid">
  <section class="glass admin-card">
    <div class="card-head"><h2>Latest leads</h2><a class="link small" href="/admin/leads">See all leads</a></div>
    <?php if (!$recent): ?>
      <div class="empty"><p>No leads yet. When someone books a review or sends a message, it will appear here and be emailed to <?= e(setting('notify_email') ?: setting('contact_email')) ?>.</p><a class="btn btn-ghost btn-sm" href="/book" target="_blank">Open the booking form</a></div>
    <?php else: ?>
      <?= partial('lead-table', ['rows' => $recent, 'compact' => true]) ?>
    <?php endif; ?>
  </section>

  <div class="stack">
    <section class="glass admin-card">
      <h2>Upcoming review calls</h2>
      <?php if (!$upcoming): ?><p class="muted small">No review calls requested for upcoming dates.</p>
      <?php else: ?>
        <ul class="mini-list">
          <?php foreach ($upcoming as $u): ?>
            <li><a href="/admin/leads/<?= (int) $u['id'] ?>"><strong><?= e($u['company'] ?: $u['name']) ?></strong><span><?= e(uk_date($u['preferred_date'])) ?><?= $u['preferred_time'] ? ', ' . e(strtolower(explode(' (', LeadController::TIMES[$u['preferred_time']] ?? '')[0])) : '' ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="glass admin-card">
      <h2>Pipeline</h2>
      <ul class="bars">
        <?php foreach (AdminController::STATUSES as $k => $label): if ($k === 'spam') continue; $c = $byStatus[$k] ?? 0; ?>
          <li><a href="/admin/leads?status=<?= e($k) ?>"><span><?= e($label) ?></span><b><?= $c ?></b></a><i style="width:<?= round($c / $total * 100) ?>%" class="s-<?= e($k) ?>"></i></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="glass admin-card">
      <h2>Most requested agents</h2>
      <?php if (!$interest): ?><p class="muted small">This fills in as people pick agents on the booking form.</p>
      <?php else: ?>
        <ul class="mini-list">
          <?php foreach (array_slice($interest, 0, 5, true) as $slug => $c): ?>
            <li><span class="row-between"><strong><?= e($agents[$slug]['name'] ?? $slug) ?></strong><span class="muted"><?= $c ?> request<?= $c === 1 ? '' : 's' ?></span></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>
