<section class="page-head">
  <div class="wrap">
    <h1>Meet the agents</h1>
    <p class="lede">Seven agents, each trained on one kind of work. We configure them with your services, your tone of voice and your rules, and Orbit, our orchestrator, lets them share what they know about your business.</p>
  </div>
</section>
<section class="section-tight">
  <div class="wrap">
    <div class="roster">
      <?php foreach ($agents as $slug => $a): ?>
        <a class="roster-row" href="/agents/<?= e($slug) ?>">
          <?= partial('avatar', ['agent' => $a]) ?>
          <div><h3><?= e($a['name']) ?></h3><span class="role"><?= e($a['role']) ?></span></div>
          <p><?= e($a['line']) ?></p>
          <?php $low = isset($a['id']) ? App\Services\Catalog::lowestPrice((int) $a['id']) : null; ?>
          <span class="go"><?= $low ? 'From ' . pounds($low) . ' a month' : 'Done for you' ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <p class="muted small mt-2">Need something none of these cover? We also build custom agents for workflows unique to your business. <a class="link" href="/contact">Tell us about it</a>.</p>
  </div>
</section>
<?= partial('cta', ['heading' => 'Not sure which agent to start with?', 'text' => 'In a free 20-minute review we will find the job that costs you the most time and recommend the agent that fits.']) ?>
