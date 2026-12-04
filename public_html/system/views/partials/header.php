<?php
$links = ['/industries' => 'Industries', '/how-it-works' => 'How it works', '/pricing' => 'Pricing', '/roi-calculator' => 'ROI calculator'];
if (setting('show_pricing', '1') !== '1') {
    unset($links['/pricing']);
}
$menuAgents = agents_live();
?>
<header class="site-header" data-header>
  <div class="wrap header-row">
    <a class="brand" href="/" aria-label="<?= e(setting('company_name', 'British AI Agents')) ?> home">
      <?= partial('mark', ['size' => 34]) ?>
      <span>British <b>AI</b> Agents</span>
    </a>
    <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-nav" data-menu-toggle>Menu</button>
    <nav class="nav" id="site-nav" aria-label="Main">
      <div class="nav-drop" data-drop>
        <button class="nav-drop-btn<?= is_active('/agents') ? ' is-current' : '' ?>" type="button" aria-expanded="false" aria-controls="agents-menu" data-drop-btn>Agents <span aria-hidden="true" class="caret"></span></button>
        <div class="agents-menu" id="agents-menu" data-drop-panel>
          <div class="agents-menu-grid">
            <?php foreach ($menuAgents as $s => $a): ?>
              <a class="menu-agent" href="/agents/<?= e($s) ?>">
                <?= partial('avatar', ['agent' => $a]) ?>
                <span class="menu-agent-text"><strong><?= e($a['name']) ?> <span><?= e($a['role']) ?></span></strong><small><?= e($a['line']) ?></small></span>
              </a>
            <?php endforeach; ?>
          </div>
          <div class="agents-menu-foot">
            <a href="/agents">Compare all agents</a>
            <a href="/book">Need something different? We build custom agents</a>
          </div>
        </div>
      </div>
      <?php foreach ($links as $href => $label): ?>
        <a href="<?= $href ?>"<?= is_active($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if (App\Core\CustomerAuth::user()): ?>
        <a href="/app" class="nav-account">Your account</a>
      <?php else: ?>
        <a href="/login" class="nav-account">Sign in</a>
      <?php endif; ?>
      <a class="nav-book" href="/book">Book a free review</a>
    </nav>
    <?= partial('theme-toggle') ?>
    <a class="btn btn-primary btn-sm header-cta" href="/book">Book a free review</a>
  </div>
</header>
