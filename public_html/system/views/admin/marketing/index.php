<?php
/** What each agent does for our own business, by kind. */
$jobs = [
    'social_media' => 'Plans and writes posts for British AI Agents on LinkedIn, Facebook, Instagram and X, with a poster for each one. Switch on autopilot in the brand settings and %s writes every week.',
    'inbox' => 'Connect hello@britishaiagents.com. %s sorts new email, drafts replies, chases people who have not replied and sends a morning summary.',
    'lead_scout' => 'Finds newly registered UK companies by area and industry, researches and scores each one, and sends the good ones to our BritishCRM, where first emails are written and sent.',
    'assistant' => 'Chat with %s or give it scheduled tasks for our team.',
];
?>
<header class="admin-head"><div><h1>Our marketing</h1><p class="muted">Run our own agents to grow British AI Agents.</p></div></header>
<div class="agent-cards">
  <?php foreach ($social as $a): ?>
    <section class="glass admin-card agent-card">
      <?= partial('avatar', ['agent' => $a]) ?>
      <h2 class="mt-1"><?= e(agent_title((string) $a['name'], (string) ($a['role'] ?? ''))) ?></h2>
      <p class="muted small"><?= e(isset($jobs[$a['kind']]) ? sprintf($jobs[$a['kind']], (string) $a['name']) : (string) ($a['line'] ?? '')) ?></p>
      <?php if ($a['kind'] === 'lead_scout' && (!$chOk || !$aiOk)): ?><p class="field-error small">Add <?= !$chOk ? 'a Companies House key' : '' ?><?= !$chOk && !$aiOk ? ' and ' : '' ?><?= !$aiOk ? 'an AI key' : '' ?> in <a class="link" href="/admin/integrations">Integrations</a>.</p><?php endif; ?>
      <a class="btn btn-primary mt-1" href="/admin/marketing/<?= e($a['slug']) ?>">Open <?= e($a['name']) ?></a>
    </section>
  <?php endforeach; ?>
</div>
