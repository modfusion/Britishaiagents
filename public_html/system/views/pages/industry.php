<section class="page-head">
  <div class="wrap">
    <ol class="crumbs"><li><a href="/industries">Industries</a></li><li><?= e($industry['short']) ?></li></ol>
    <h1><?= e($industry['headline']) ?></h1>
    <p class="lede"><?= e($industry['intro']) ?></p>
    <div class="btn-row mt-1"><a class="btn btn-primary btn-lg" href="/book?industry=<?= e($slug) ?>">Book a free review</a></div>
  </div>
</section>

<section class="section-tight">
  <div class="wrap split">
    <div>
      <h2>Sound familiar?</h2>
      <ul class="ticks mt-1">
        <?php foreach ($industry['pains'] as $p): ?><li><?= e($p) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php if (!empty($industry['context'])): ?>
      <div class="glass panel">
        <h2><?= e($industry['context_title']) ?></h2>
        <ul class="context-list mt-1">
          <?php foreach ($industry['context'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
        </ul>
        <p class="muted small mb-0">Thresholds from HMRC guidance on GOV.UK. Check the latest guidance before advising clients.</p>
      </div>
    <?php else: ?>
      <div class="glass panel">
        <h2>Recommended agents</h2>
        <ul class="chip-list mt-1">
          <?php foreach ($industry['agents'] as $s): if (!isset($agents[$s])) continue; $a = $agents[$s]; ?>
            <li><a class="chip" href="/agents/<?= e($s) ?>"><span class="dot <?= $a['hue'] === 'red' ? 'red' : '' ?>"><?= e($a['name'][0]) ?></span><?= e(agent_title($a['name'], $a['role'])) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="section-tight">
  <div class="wrap">
    <h2>What the agents do for <?= e(strtolower($industry['short'])) ?></h2>
    <div class="uses mt-1">
      <?php foreach ($industry['uses'] as [$h, $p]): ?>
        <div class="glass panel"><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-tight">
  <div class="wrap">
    <h2>Your recommended team</h2>
    <div class="roster mt-1">
      <?php foreach ($industry['agents'] as $s): if (!isset($agents[$s])) continue; $a = $agents[$s]; ?>
        <a class="roster-row" href="/agents/<?= e($s) ?>">
          <?= partial('avatar', ['agent' => $a]) ?>
          <div><h3><?= e($a['name']) ?></h3><span class="role"><?= e($a['role']) ?></span></div>
          <p><?= e($a['line']) ?></p>
          <span class="go">See what <?= e($a['name']) ?> does</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?= partial('cta', ['heading' => 'See which agent fits your ' . strtolower($industry['short'] === 'E-commerce' ? 'shop' : 'firm'), 'query' => 'industry=' . $slug]) ?>
