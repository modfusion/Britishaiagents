<?php
use App\Controllers\AdminController;
$qs = http_build_query(array_filter($filters));
?>
<header class="admin-head">
  <div><h1>Leads</h1><p class="muted"><?= $total ?> <?= $total === 1 ? 'lead' : 'leads' ?><?= $qs ? ' match these filters' : '' ?>.</p></div>
  <a class="btn btn-ghost" href="/admin/leads/export<?= $qs ? '?' . e($qs) : '' ?>">Export to CSV</a>
</header>

<form class="glass filters" method="get" action="/admin/leads">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" placeholder="Name, email, company or phone" value="<?= e($filters['q']) ?>"></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status">
      <option value="">All except spam</option>
      <?php foreach (AdminController::STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field"><label for="type">Type</label>
    <select id="type" name="type">
      <option value="">All types</option>
      <?php foreach (AdminController::TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $filters['type'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="filter-actions"><button class="btn btn-primary btn-sm" type="submit">Apply filters</button><?php if ($qs): ?><a class="btn btn-ghost btn-sm" href="/admin/leads">Clear</a><?php endif; ?></div>
</form>

<section class="glass admin-card mt-1">
  <?php if (!$rows): ?>
    <div class="empty"><p><?= $qs ? 'No leads match these filters. Try a different search or clear the filters.' : 'No leads yet. New bookings and messages from the website will appear here.' ?></p></div>
  <?php else: ?>
    <?= partial('lead-table', ['rows' => $rows]) ?>
    <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="Pages">
        <?php for ($i = 1; $i <= $pages; $i++): $q = http_build_query(array_filter($filters) + ['page' => $i]); ?>
          <a href="/admin/leads?<?= e($q) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
