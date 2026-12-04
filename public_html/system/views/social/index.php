<header class="admin-head">
  <div><h1><?= e(agent_title($agent['name'], $agent['role'])) ?></h1>
  <p class="muted"><?= e($ctx['limits']['plan']) ?> plan: <?= count($brands) ?> of <?= (int) $ctx['limits']['brands'] ?> brand<?= $ctx['limits']['brands'] == 1 ? '' : 's' ?>, <?= (int) $used ?> of <?= number_format((int) $ctx['limits']['posts_per_month']) ?> posts used this month.</p></div>
</header>
<?php if ($brands): ?>
  <div class="agent-cards">
    <?php foreach ($brands as $b): ?>
      <a class="glass admin-card agent-card link-card" href="<?= e($base) ?>/brands/<?= (int) $b['id'] ?>">
        <h2><?= e($b['name']) ?></h2>
        <p class="muted small mb-0"><?= e($b['industry'] ?: 'Brand') ?><?= $b['location'] ? ', ' . e($b['location']) : '' ?></p>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if (count($brands) < (int) $ctx['limits']['brands']): ?>
  <form class="glass admin-card mt-1" id="new" method="post" action="<?= e($base) ?>/brands" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <h2><?= $brands ? 'Add a brand' : 'Tell ' . e($agent['name']) . ' about your business' ?></h2>
    <p class="muted small"><?= e($agent['name']) ?> uses these details to write posts that sound like you. You can change them any time.</p>
    <?= partial('../social/brand-fields', ['brand' => null]) ?>
    <button class="btn btn-primary mt-2" type="submit">Save and continue</button>
  </form>
<?php else: ?>
  <p class="muted small mt-1">You have used all brands on your plan. <a class="link" href="/app/billing">Upgrade your plan</a> to add more.</p>
<?php endif; ?>
