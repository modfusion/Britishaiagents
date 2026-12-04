<?php
/** How Ray's drafts were used in the last 30 days. $stats from InboxEngine::draftStats(), $name the agent's name. */
if (($stats['written'] ?? 0) < 1) { return; }
?>
<section class="glass admin-card mb-2">
  <div class="card-head"><h2><?= e($name) ?>'s drafts, last 30 days</h2><?php if ($stats['as_written_pct'] !== null): ?><span class="pill s-won"><?= (int) $stats['as_written_pct'] ?>% sent as written</span><?php endif; ?></div>
  <div class="draft-stats">
    <div><strong><?= (int) $stats['written'] ?></strong><span>Drafts written</span></div>
    <div><strong><?= (int) $stats['unedited'] ?></strong><span>Sent as written</span></div>
    <div><strong><?= (int) $stats['auto'] ?></strong><span>Sent by <?= e($name) ?></span></div>
    <div><strong><?= (int) $stats['edited'] + (int) $stats['rewritten'] ?></strong><span>Changed before sending</span></div>
    <div><strong><?= (int) $stats['discarded'] ?></strong><span>Not used</span></div>
    <div><strong><?= (int) $stats['to_app'] ?></strong><span>Sent from your mail app</span></div>
    <div><strong><?= (int) $stats['waiting'] ?></strong><span>Waiting for you</span></div>
  </div>
  <p class="muted small mt-1 mb-0">If many drafts are changed or not used, adjust "Which emails <?= e($name) ?> drafts replies for" and "Writing style" in settings.</p>
</section>
