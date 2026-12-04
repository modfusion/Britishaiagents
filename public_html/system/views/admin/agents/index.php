<?php use App\Services\Catalog; ?>
<header class="admin-head">
  <div><h1>Agents and plans</h1><p class="muted">Build agents, set their plans and publish them to the website.</p></div>
  <a class="btn btn-primary" href="/admin/agents/new">New agent</a>
</header>
<section class="glass admin-card">
  <div class="table-wrap"><table class="lead-table">
    <thead><tr><th>Agent</th><th>Powered by</th><th>Plans</th><th>Subscribers</th><th>Website</th></tr></thead>
    <tbody>
    <?php foreach ($agents as $a): ?>
      <tr>
        <td><a class="lead-link" href="/admin/agents/<?= (int) $a['id'] ?>"><strong><?= e($a['name']) ?></strong><span><?= e($a['role']) ?></span></a></td>
        <td class="muted small"><?= e(explode(' (', Catalog::KINDS[$a['kind']] ?? $a['kind'])[0]) ?></td>
        <td class="small"><?= (int) ($planCounts[(int) $a['id']] ?? 0) ?: '<span class="muted">None</span>' ?></td>
        <td class="small"><?= (int) ($subCounts[(int) $a['id']] ?? 0) ?></td>
        <td><span class="pill <?= $a['status'] === 'published' ? 's-won' : 's-lost' ?>"><?= $a['status'] === 'published' ? 'Published' : 'Draft' ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<p class="muted small mt-1">Agents with plans can be bought online. Agents without plans show "Book a review" so you can sell them as a done-for-you service.</p>
