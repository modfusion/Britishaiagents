<?php $max = (int) $ctx['limits']['mailboxes']; ?>
<header class="admin-head">
  <div><h1><?= e(agent_title($agent['name'], $agent['role'])) ?></h1>
  <p class="muted"><?php if ($ctx['layout'] === 'admin'): ?>Internal workspace for our own inbox.<?php else: ?><?= e($ctx['limits']['plan']) ?> plan: <?= count($boxes) ?> of <?= $max ?> mailbox<?= $max === 1 ? '' : 'es' ?>, <?= number_format((int) $used) ?> of <?= number_format((int) $ctx['limits']['emails_per_month']) ?> emails sorted this month.<?php endif; ?></p></div>
  <?php if (count($boxes) < $max): ?><a class="btn btn-primary btn-sm" href="<?= e($base) ?>/mailboxes/new">Connect a mailbox</a><?php endif; ?>
</header>
<?= partial('draft-stats', ['stats' => $stats, 'name' => $agent['name']]) ?>
<?php if ($boxes): ?>
  <div class="agent-cards">
    <?php foreach ($boxes as $b):
      $waiting = (int) App\Core\DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND status = 'new' AND needs_reply = 1", [$b['id']]); ?>
      <a class="glass admin-card agent-card link-card" href="<?= e($base) ?>/mailboxes/<?= (int) $b['id'] ?>">
        <h2><?= e($b['label']) ?></h2>
        <p class="muted small mb-0"><?= e($b['email']) ?></p>
        <p class="small mb-0 mt-1"><?= $waiting ? '<span class="pill s-new">' . $waiting . ' to reply</span>' : '<span class="pill s-won">All clear</span>' ?><?= !empty($b['sync_error']) ? ' <span class="pill s-proposal">Connection problem</span>' : '' ?><?= (int) $b['active'] ? '' : ' <span class="pill">Paused</span>' ?></p>
      </a>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="glass admin-card">
    <h2>Connect your first mailbox</h2>
    <p class="muted"><?= e($agent['name']) ?> reads new email, sorts it, writes reply drafts in your tone and chases people who have not replied. Nothing is sent without your say-so unless you switch on automatic replies.</p>
    <p class="muted small">You will need the email address, its password (or an app password for Gmail and iCloud) and the server names. We fill these in for 20i, Gmail, Zoho, Fastmail and iCloud.</p>
    <a class="btn btn-primary" href="<?= e($base) ?>/mailboxes/new">Connect a mailbox</a>
  </div>
<?php endif; ?>
