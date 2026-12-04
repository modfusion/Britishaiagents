<?php
$d = agent_details($agent + ['slug' => $slug]);
$kind = $agent['kind'] ?? '';
$sample = $d['sample'];
$from = null;
foreach ($plans as $p) {
    $from = $from === null ? (int) $p['price_monthly'] : min($from, (int) $p['price_monthly']);
}
$first = explode(' ', $agent['name'])[0];
?>
<section class="agent-hero">
  <?= partial('lattice') ?>
  <div class="wrap agent-hero-grid">
    <div class="agent-hero-copy">
      <ol class="crumbs"><li><a href="/agents">Agents</a></li><li><?= e($agent['name']) ?></li></ol>
      <div class="agent-head">
        <?= partial('avatar', ['agent' => $agent, 'size' => 'avatar-lg']) ?>
        <div>
          <h1 class="mb-0"><?= e($agent['name']) ?></h1>
          <p class="role"><?= e($agent['role']) ?></p>
        </div>
      </div>
      <p class="agent-line"><?= e($agent['line']) ?></p>
      <p class="muted"><?= e($agent['summary']) ?></p>
      <div class="btn-row mt-2">
        <?php if ($kind === 'external'): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(setting('luca_url', 'https://luca.britishaiagents.com')) ?>" rel="noopener">Start a free trial of <?= e($first) ?></a>
          <a class="btn btn-ghost btn-lg" href="/book?agent=<?= e($slug) ?>">Book a demo</a>
        <?php elseif ($plans): ?>
          <a class="btn btn-primary btn-lg" href="#plans">Start with <?= e($first) ?><?= $from ? ' from ' . pounds($from) . '/month' : '' ?></a>
          <a class="btn btn-ghost btn-lg" href="/book?agent=<?= e($slug) ?>">Ask us a question</a>
        <?php else: ?>
          <a class="btn btn-primary btn-lg" href="/book?agent=<?= e($slug) ?>">Book a free review about <?= e($first) ?></a>
        <?php endif; ?>
      </div>
      <?php if ($d['stats']): ?>
        <dl class="agent-facts">
          <?php foreach (array_slice($d['stats'], 0, 4) as [$v, $l]): ?><div><dt><?= e($l) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?>
        </dl>
      <?php endif; ?>
    </div>

    <figure class="agent-preview" aria-label="Example of <?= e($first) ?> at work">
      <figcaption class="preview-cap"><span class="live-dot" aria-hidden="true"></span><?= e($first) ?> at work</figcaption>
      <?php if ($kind === 'social_media'): ?>
        <?php $post = $sample[1][1] ?? 'A week of posts in your voice.'; $head = $sample[2][1] ?? $agent['line']; ?>
        <div class="pv-post">
          <div class="pv-meta"><span class="pv-tag li">LinkedIn</span><span class="pv-tag"><?= e($sample[0][1] ?? 'Scheduled') ?></span></div>
          <div class="pv-image"><span class="pv-bar"></span><strong><?= e($head) ?></strong><small>Your business name</small></div>
          <p><?= nl2br(e($post)) ?></p>
          <div class="pv-actions"><span class="pv-btn primary">Approve</span><span class="pv-btn">Rewrite</span><span class="pv-btn">Edit picture</span></div>
        </div>
      <?php elseif ($kind === 'inbox'): ?>
        <ul class="pv-inbox">
          <li class="is-urgent"><b><?= e($sample[0][1] ?? 'New email') ?></b><span><?= e($sample[1][1] ?? 'Urgent') ?></span></li>
          <li><b>Priya Shah: Bookkeeping quote for our cafe</b><span>Enquiry · draft ready</span></li>
          <li class="is-done"><b>Xero: invoice INV-0042 was paid</b><span>Filed automatically</span></li>
        </ul>
        <div class="pv-bubble agent"><span class="pv-who"><?= e($first) ?> drafted</span><?= nl2br(e($sample[2][1] ?? '')) ?></div>
        <div class="pv-actions"><span class="pv-btn primary">Send reply</span><span class="pv-btn">Rewrite</span></div>
      <?php elseif ($kind === 'lead_scout'): ?>
        <div class="pv-lead">
          <div class="pv-score" aria-label="Fit score <?= e($sample[1][1] ?? '8') ?> out of 10"><span><?= e($sample[1][1] ?? '8') ?></span><small>/10</small></div>
          <div><b><?= e($sample[0][1] ?? 'New business') ?></b><p><?= e($sample[2][1] ?? '') ?></p></div>
        </div>
        <div class="pv-actions"><span class="pv-btn primary">Approve introduction</span><span class="pv-btn">Add to leads</span></div>
      <?php else: ?>
        <div class="pv-chat">
          <?php foreach ($sample ?: [['You', 'What can you do for my business?'], [$first, $agent['line']]] as [$who, $text]):
            $isAgent = strcasecmp($who, $first) === 0 || strcasecmp($who, $agent['name']) === 0; ?>
            <div class="pv-bubble <?= $isAgent ? 'agent' : 'them' ?>"><span class="pv-who"><?= e(ucfirst($who)) ?></span><?= nl2br(e($text)) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </figure>
  </div>
</section>

<section class="section-tight">
  <div class="wrap">
    <h2 class="section-title">What <?= e($first) ?> does for you</h2>
    <div class="feature-grid">
      <?php foreach ($d['features'] as [$t, $text]): ?>
        <article class="feature-card">
          <span class="feature-mark" aria-hidden="true"></span>
          <h3><?= e($t) ?></h3>
          <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-tight">
  <div class="wrap split">
    <div>
      <h2>You stay in charge</h2>
      <p class="callout"><?= e($agent['approval']) ?></p>
      <?php if ($agent['connects']): ?>
        <h2 class="mt-3">Works with</h2>
        <ul class="chip-list mt-1">
          <?php foreach ($agent['connects'] as $c): ?><li class="chip" style="padding-left:.8rem"><?= e($c) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php if ($agent['day']): ?>
    <div class="glass panel">
      <h2>A typical day with <?= e($first) ?></h2>
      <ol class="timeline">
        <?php foreach ($agent['day'] as [$t, $dd]): ?>
          <li><time><?= e($t) ?></time><span><?= e($dd) ?></span></li>
        <?php endforeach; ?>
      </ol>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($plans): ?>
<section class="section-tight" id="plans">
  <div class="wrap">
    <h2>Plans for <?= e($agent['name']) ?></h2>
    <p class="muted mb-2">Start online in a few minutes. Cancel any time.</p>
    <?= partial('subscribe-plans', ['agent' => $agent, 'plans' => $plans]) ?>
  </div>
</section>
<?php endif; ?>

<?php if ($d['faqs']): ?>
<section class="section-tight">
  <div class="wrap faq-wrap">
    <h2>Questions about <?= e($first) ?></h2>
    <div class="faq-list">
      <?php foreach ($d['faqs'] as [$q, $a]): ?>
        <details class="faq"><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($industries): ?>
<section class="section-tight">
  <div class="wrap">
    <h2>Popular with</h2>
    <div class="industry-list">
      <?php foreach ($industries as $s => $i): ?>
        <a href="/industries/<?= e($s) ?>"><strong><?= e($i['name']) ?></strong><span><?= e($i['headline']) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section-tight">
  <div class="wrap">
    <h2>Works well alongside</h2>
    <div class="roster mt-1">
      <?php $n = 0; foreach ($agents as $s => $a): if ($s === $slug || $n++ >= 3) continue; ?>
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
<?php if (!$plans): ?><?= partial('cta', ['heading' => 'Would ' . $agent['name'] . ' work in your business?', 'query' => 'agent=' . $slug]) ?><?php endif; ?>
