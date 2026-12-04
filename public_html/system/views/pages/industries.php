<section class="page-head">
  <div class="wrap">
    <h1>Industries we work with</h1>
    <p class="lede">Every sector has its own deadlines, rules and busy seasons. We start from workflows we already know, so your agents are useful from the first week.</p>
  </div>
</section>
<section class="section-tight">
  <div class="wrap">
    <?php foreach ($industries as $slug => $i): ?>
      <div class="glass feature-panel" style="margin-bottom:1.25rem">
        <div>
          <h2 style="font-size:var(--fs-2xl)"><?= e($i['name']) ?></h2>
          <p class="muted"><?= e($i['headline']) ?>.</p>
          <a class="btn btn-ghost mt-1" href="/industries/<?= e($slug) ?>">See how agents help <?= e(strtolower($i['short'])) ?></a>
        </div>
        <ul class="ticks">
          <?php foreach (array_slice($i['pains'], 0, 3) as $p): ?><li class="muted"><?= e($p) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?= partial('cta', ['heading' => 'Your sector is not listed?', 'text' => 'The agents work for any business with repetitive calls, messages, research or admin. Book a review and we will tell you if we can help.']) ?>
