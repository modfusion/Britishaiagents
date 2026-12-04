<section class="page-head">
  <div class="wrap">
    <h1>How it works</h1>
    <p class="lede">We map the workflow before we build anything. You see exactly what the agent will do, which tools it touches and where a person stays in charge, and you approve the plan before we start.</p>
  </div>
</section>
<section class="section-tight">
  <div class="wrap split">
    <ol class="steps">
      <?php foreach ($site['steps'] as [$h, $p]): ?>
        <li><div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div></li>
      <?php endforeach; ?>
    </ol>
    <div class="glass panel sticky">
      <h2>What you get before we build</h2>
      <ul class="ticks mt-1">
        <li>A one-page workflow map showing every step and decision</li>
        <li>A list of the actions that need your approval</li>
        <li>The tools the agent will connect to and the data it will use</li>
        <li>A fixed setup price and the monthly fee</li>
        <li>How we will measure whether it is working</li>
      </ul>
      <a class="btn btn-primary mt-2" href="/book">Book a free review</a>
    </div>
  </div>
</section>
<section class="section-tight">
  <div class="wrap">
    <div class="section-head"><h2>Safeguards in every agent</h2></div>
    <div class="rails">
      <?php foreach ($site['guardrails'] as [$h, $p]): ?>
        <div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?= partial('cta') ?>
