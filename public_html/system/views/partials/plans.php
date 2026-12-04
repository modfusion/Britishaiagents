<div class="plans">
  <?php foreach ($plans as $p): ?>
    <div class="glass plan<?= !empty($p['featured']) ? ' featured' : '' ?>">
      <?php if (!empty($p['featured'])): ?><span class="badge">Most chosen</span><?php endif; ?>
      <h3><?= e($p['name']) ?></h3>
      <p class="for"><?= e($p['for']) ?></p>
      <?php if ($p['price'] !== null): ?>
        <p class="price">From <?= money($p['price']) ?><small> a month</small></p>
        <p class="setup">Plus a one-off setup fee from <?= money($p['setup']) ?>. Prices exclude VAT.</p>
      <?php else: ?>
        <p class="price">From <?= money($p['setup']) ?><small> a project</small></p>
        <p class="setup">Fixed quote after a scoping call. Prices exclude VAT.</p>
      <?php endif; ?>
      <ul>
        <?php foreach ($p['includes'] as $i): ?><li><?= e($i) ?></li><?php endforeach; ?>
      </ul>
      <a class="btn <?= !empty($p['featured']) ? 'btn-primary' : 'btn-ghost' ?>" href="/book"><?= e($p['cta']) ?></a>
    </div>
  <?php endforeach; ?>
</div>
