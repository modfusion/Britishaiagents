<?php
/** Header and tabs for Brian, Grace and Max. Needs $ctx, $base, $agent, $line, $allowance, $section. */
$num = $line['number'] ? ($line['channel'] === 'whatsapp' ? 'WhatsApp ' : '') . $line['number'] : '';
?>
<header class="admin-head">
  <div>
    <h1><?= e(agent_title($agent['name'], $agent['role'])) ?></h1>
    <p class="muted small mb-0">
      <?php if ($num !== ''): ?><span class="pill s-won"><?= (int) $line['active'] ? 'Live on ' : 'Paused on ' ?><?= e($num) ?></span>
      <?php else: ?><span class="pill s-new">Number being set up</span><?php endif; ?>
      <?php if ($allowance['limit'] > 0): ?>
        &nbsp;<?= number_format($allowance['used']) ?> of <?= number_format($allowance['limit']) ?> <?= $line['channel'] === 'whatsapp' ? 'replies' : 'call minutes' ?> used this month
      <?php endif; ?>
    </p>
    <?php if (!empty($line['last_error'])): ?><p class="field-error small mb-0">Last problem: <?= e($line['last_error']) ?></p><?php endif; ?>
  </div>
  <div class="btn-row"><a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/setup">Settings</a></div>
</header>
<nav class="tabs" aria-label="<?= e($agent['name']) ?> sections">
  <a href="<?= e($base) ?>"<?= $section === 'inbox' ? ' aria-current="page"' : '' ?>><?= $line['channel'] === 'whatsapp' ? 'Conversations' : 'Calls' ?></a>
  <?php if ($ctx['calls']): ?><a href="<?= e($base) ?>/campaigns"<?= $section === 'campaigns' ? ' aria-current="page"' : '' ?>>Call lists</a><?php endif; ?>
  <a href="<?= e($base) ?>/setup"<?= $section === 'setup' ? ' aria-current="page"' : '' ?>>Settings and test</a>
</nav>
