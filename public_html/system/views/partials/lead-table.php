<?php
use App\Controllers\AdminController;
$compact = $compact ?? false;
?>
<div class="table-wrap">
<table class="lead-table">
  <thead><tr><th scope="col">Lead</th><?php if (!$compact): ?><th scope="col">Type</th><?php endif; ?><th scope="col">Status</th><th scope="col">Received</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a class="lead-link" href="/admin/leads/<?= (int) $r['id'] ?>"><strong><?= e($r['company'] ?: $r['name']) ?></strong><span><?= e($r['company'] ? $r['name'] . ', ' : '') ?><?= e($r['email']) ?></span></a></td>
        <?php if (!$compact): ?><td class="muted small"><?= e(AdminController::TYPES[$r['type']] ?? $r['type']) ?></td><?php endif; ?>
        <td><span class="pill s-<?= e($r['status']) ?>"><?= e(AdminController::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
        <td class="muted small nowrap"><?= e(uk_date($r['created_at'], true)) ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
