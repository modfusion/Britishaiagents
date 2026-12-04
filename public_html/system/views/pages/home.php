<?php
$orbitNodes = [
    ['mark', -140, 'end'], ['scout', 180, 'end'], ['grace', 135, 'end'], ['brian', 85, 'middle'], ['luca', 30, 'start'],
];
$orbitNodes = array_values(array_filter($orbitNodes, fn($n) => isset($agents[$n[0]])));
$cx = 220; $cy = 200; $R = 150;
?>
<section class="hero">
  <?= partial('lattice') ?>
  <div class="wrap hero-grid">
    <div>
      <h1>AI agents that do the work, and check with you first.</h1>
      <p class="lede">We design, build and run AI agents for UK businesses. They answer calls, find leads, publish content and chase paperwork, and a person approves anything that matters.</p>
      <div class="btn-row">
        <a class="btn btn-primary btn-lg" href="/book">Book a free workflow review</a>
        <a class="btn btn-ghost btn-lg" href="/agents">Meet the agents</a>
      </div>
      <ul class="hero-points">
        <li>Free 20-minute review</li>
        <li>Live in as little as two weeks</li>
        <li>Approval switched on from day one</li>
      </ul>
    </div>

    <div class="glass console" data-orbit>
      <div class="console-top">
        <span>Orbit dispatch</span>
        <span class="live">Working for you</span>
      </div>
      <svg class="orbit-svg" viewBox="-40 0 500 410" role="img" aria-labelledby="orbit-title">
        <title id="orbit-title">Orbit, our orchestrator, sending tasks to agents Mark, Scout, Grace, Brian and Luca</title>
        <circle class="ring-faint" cx="<?= $cx ?>" cy="<?= $cy ?>" r="190"/>
        <path class="ring" d="M233.07 50.57 A150 150 0 1 0 370 200"/>
        <circle class="halo" cx="<?= $cx ?>" cy="<?= $cy ?>" r="56"/>
        <line class="spoke" x1="<?= $cx ?>" y1="<?= $cy ?>" x2="384.7" y2="61.8" stroke="rgba(255,61,90,.55)"/>
        <?php foreach ($orbitNodes as [$slug, $deg]):
            $rad = deg2rad($deg); $x = $cx + $R * cos($rad); $y = $cy + $R * sin($rad); ?>
          <line class="spoke" data-spoke="<?= e($slug) ?>" x1="<?= $cx ?>" y1="<?= $cy ?>" x2="<?= round($x, 1) ?>" y2="<?= round($y, 1) ?>"/>
        <?php endforeach; ?>
        <circle cx="384.7" cy="61.8" r="11" fill="#FF3D5A"/>
        <?php foreach ($orbitNodes as [$slug, $deg, $anchor]):
            $a = $agents[$slug]; $rad = deg2rad($deg);
            $x = $cx + $R * cos($rad); $y = $cy + $R * sin($rad);
            $lx = $cx + ($R + 30) * cos($rad); $ly = $cy + ($R + 30) * sin($rad) + ($deg === 85 ? 12 : 4); ?>
          <g class="node" data-node="<?= e($slug) ?>">
            <circle cx="<?= round($x, 1) ?>" cy="<?= round($y, 1) ?>" r="16"/>
            <text class="initial" x="<?= round($x, 1) ?>" y="<?= round($y + 4, 1) ?>" text-anchor="middle"><?= e($a['name'][0]) ?></text>
            <text x="<?= round($lx, 1) ?>" y="<?= round($ly, 1) ?>" text-anchor="<?= $anchor ?>"><?= e($a['name']) ?></text>
          </g>
        <?php endforeach; ?>
        <circle class="core" cx="<?= $cx ?>" cy="<?= $cy ?>" r="34"/>
        <text class="core-label" x="<?= $cx ?>" y="<?= $cy + 4 ?>" text-anchor="middle">Orbit</text>
      </svg>
      <ol class="log" data-log aria-label="Recent agent activity">
        <li><time>09:40</time><div><b>Mark</b> <span>drafted three LinkedIn posts about the April MTD changes.</span><span class="state">Waiting for your approval</span></div></li>
        <li><time>09:15</time><div><b>Grace</b> <span>answered a missed call and booked a consultation for Tuesday at 10:30.</span><span class="state">Summary emailed to you</span></div></li>
        <li><time>09:02</time><div><b>Scout</b> <span>found a new limited company registered in Leeds and drafted a welcome letter.</span><span class="state">Waiting for your approval</span></div></li>
      </ol>
    </div>
  </div>
</section>

<section class="strip" aria-label="How we work">
  <div class="wrap strip-grid">
    <div class="strip-item"><strong>You stay in control</strong><span>Agents ask before anything leaves your name.</span></div>
    <div class="strip-item"><strong>Built around your tools</strong><span>Inbox, phone, calendar, CRM and accounts software.</span></div>
    <div class="strip-item"><strong>UK GDPR in mind</strong><span>Data processing agreement as standard.</span></div>
    <div class="strip-item"><strong>London-based team</strong><span>Real people who answer when you call.</span></div>
  </div>
</section>

<?php if (isset($agents['luca'])): $luca = $agents['luca']; ?>
<section class="section luca-band" id="luca" aria-labelledby="luca-title">
  <div class="wrap luca-grid">
    <div>
      <p class="luca-kicker">New from British AI Agents</p>
      <h2 id="luca-title">Meet Luca, the AI bookkeeper for UK practices</h2>
      <p class="luca-lead"><?= e($luca['summary']) ?></p>
      <ul class="luca-ticks">
        <li>Bank statements in, categorised books out</li>
        <li>Works in Xero, QuickBooks and your clients' portals</li>
        <li>Drafts client replies, with a private note to you on what to check</li>
        <li>Asks before anything final. HMRC filing is never automated</li>
      </ul>
      <div class="btn-row mt-2">
        <a class="btn btn-primary btn-lg" href="<?= e(setting('luca_url', 'https://luca.britishaiagents.com')) ?>" rel="noopener">Start a free trial</a>
        <a class="btn btn-ghost btn-lg" href="/agents/luca">See what Luca does</a>
      </div>
    </div>
    <figure class="glass luca-card" aria-label="Example of a Luca job report">
      <div class="luca-card-head"><span class="avatar-dot">L</span><div><b>Luca – AI Bookkeeper</b><small>Job report, Harbour Lane Coffee Ltd</small></div></div>
      <ol>
        <li><span class="ok"></span>212 transactions categorised from the March statement</li>
        <li><span class="ok"></span>18 receipts matched and filed in Google Drive</li>
        <li><span class="flag"></span>4 items flagged for your decision</li>
        <li><span class="ok"></span>Reply to the client drafted in accounts@</li>
        <li><span class="wait"></span>VAT summary ready: waiting for your approval</li>
      </ol>
      <figcaption>Every job ends with a report you can download.</figcaption>
    </figure>
  </div>
</section>
<?php endif; ?>

<section class="section" id="agents">
  <div class="wrap">
    <div class="section-head">
      <h2>Meet your new team</h2>
      <p>Each agent does one job well. Start with the one that saves you the most time, then add others as they prove themselves.</p>
    </div>
    <div class="roster">
      <?php foreach ($agents as $slug => $a): ?>
        <a class="roster-row" href="/agents/<?= e($slug) ?>">
          <?= partial('avatar', ['agent' => $a]) ?>
          <div><h3><?= e($a['name']) ?></h3><span class="role"><?= e($a['role']) ?></span></div>
          <p><?= e($a['line']) ?></p>
          <span class="go">See what <?= e($a['name']) ?> does</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" id="how">
  <div class="wrap split">
    <div class="sticky">
      <h2>From first call to a working agent</h2>
      <p class="lede">We map the workflow before we build anything, so you know exactly what the agent will do and where a person stays in charge.</p>
      <a class="link" href="/how-it-works">Read the full process</a>
    </div>
    <ol class="steps">
      <?php foreach ($site['steps'] as [$h, $p]): ?>
        <li><div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div></li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<section class="section" id="industries">
  <div class="wrap">
    <div class="section-head">
      <h2>Built for the way your sector works</h2>
      <p>We start from the workflows we know well, so your agent understands your deadlines, your clients and your rules from day one.</p>
    </div>
    <?php $acc = $industries['accountants']; ?>
    <div class="glass feature-panel">
      <div>
        <h3><?= e($acc['headline']) ?></h3>
        <p class="muted"><?= e($acc['intro']) ?></p>
        <a class="btn btn-ghost mt-1" href="/industries/accountants">See agents for accountants</a>
      </div>
      <ul class="chip-list" aria-label="Recommended agents for accountants">
        <?php foreach ($acc['agents'] as $s): if (!isset($agents[$s])) continue; $a = $agents[$s]; ?>
          <li><a class="chip" href="/agents/<?= e($s) ?>"><span class="dot <?= $a['hue'] === 'red' ? 'red' : '' ?>"><?= e($a['name'][0]) ?></span><?= e(agent_title($a['name'], $a['role'])) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="industry-list">
      <?php foreach ($industries as $slug => $i): if ($slug === 'accountants') continue; ?>
        <a href="/industries/<?= e($slug) ?>"><strong><?= e($i['name']) ?></strong><span><?= e($i['pains'][0]) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" id="control">
  <div class="wrap split-even split">
    <div>
      <h2>You stay in charge</h2>
      <p class="lede">An agent is only useful if you can trust it. These rules are built into every agent we deliver.</p>
    </div>
    <div class="rails">
      <?php foreach ($site['guardrails'] as [$h, $p]): ?>
        <div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if (setting('show_pricing', '1') === '1'): ?>
<section class="section" id="pricing">
  <div class="wrap">
    <div class="section-head">
      <h2>Clear monthly pricing</h2>
      <p>One setup fee to map and build your workflow, then a monthly fee that covers running, monitoring and improving the agent.</p>
    </div>
    <?= partial('plans', ['plans' => $site['plans']]) ?>
    <p class="muted small mt-2">Not sure what you would save? <a class="link" href="/roi-calculator">Try the ROI calculator</a>.</p>
  </div>
</section>
<?php endif; ?>

<section class="section" id="faq">
  <div class="wrap split">
    <div><h2>Questions we are often asked</h2><p class="muted">Something else on your mind? <a class="link" href="/contact">Ask us directly</a>.</p></div>
    <div class="faq">
      <?php foreach ($site['faqs'] as [$q, $a]): ?>
        <details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?= partial('cta') ?>
