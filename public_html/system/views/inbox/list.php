<?php
use App\Services\InboxEngine;
$tabs = ['reply' => 'Needs a reply', 'urgent' => 'Urgent', 'review' => 'All to review', 'sent' => 'Replied', 'done' => 'Done', 'all' => 'Everything'];
$left = max(0, (int) $ctx['limits']['emails_per_month'] - (int) $used);
?>
<?= partial('../inbox/_nav', ['mb' => $mb, 'boxes' => $boxes, 'base' => $base, 'section' => 'inbox']) ?>
<?php if (!$aiReady): ?><p class="field-error mt-1">Email sorting is not switched on yet<?= $ctx['layout'] === 'admin' ? ': add an AI key in Integrations.' : '. We have been notified.' ?></p><?php endif; ?>
<?php if ($ctx['layout'] !== 'admin' && $left < 50): ?><p class="muted small mt-1"><?= number_format($left) ?> emails left this month. <a class="link" href="/app/billing">Upgrade</a></p><?php endif; ?>

<nav class="tabs mt-1" aria-label="Filter email">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="?tab=<?= e($k) ?><?= $label !== '' ? '&amp;label=' . e(urlencode($label)) : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?><?= isset($counts[$k]) ? ' <span>' . (int) $counts[$k] . '</span>' : '' ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($labels): ?>
  <nav class="label-filter mt-1" aria-label="Filter by label">
    <a class="pill<?= $label === '' ? ' s-won' : '' ?>" href="?tab=<?= e($tab) ?>">All labels</a>
    <?php foreach ($labels as $l): ?><a class="pill<?= $label === $l['name'] ? ' s-won' : '' ?>" href="?tab=<?= e($tab) ?>&amp;label=<?= e(urlencode($l['name'])) ?>"><?= e($l['name']) ?></a><?php endforeach; ?>
  </nav>
<?php endif; ?>
<?php if (!$rows): ?>
  <div class="glass admin-card empty mt-1"><p><?= $tab === 'reply' ? 'Nothing waiting for a reply. ' . e($agent['name']) . ' checks for new email every 10 minutes.' : 'No email here.' ?></p></div>
<?php else: ?>
  <ul class="mail-list mt-1">
    <?php foreach ($rows as $r): ?>
      <li>
        <a class="glass mail-row<?= $r['status'] === 'new' ? ' is-new' : '' ?>" href="<?= e($base) ?>/emails/<?= (int) $r['id'] ?>">
          <span class="mail-from"><?= e($r['from_name'] ?: $r['from_email']) ?></span>
          <span class="mail-subject"><?= e($r['subject'] ?: '(no subject)') ?></span>
          <span class="mail-summary muted small"><?= e($r['summary'] ?: ($r['error'] ? 'Could not sort: ' . $r['error'] : '')) ?></span>
          <span class="mail-meta">
            <?php if ($r['priority'] === 'urgent'): ?><span class="pill s-new">Urgent</span><?php endif; ?>
            <?php if ($r['category']): ?><span class="pill"><?= e(InboxEngine::CATEGORIES[$r['category']] ?? $r['category']) ?></span><?php endif; ?>
            <?php foreach (array_filter(explode(',', (string) $r['labels'])) as $ln): ?><span class="pill s-proposal"><?= e($ln) ?></span><?php endforeach; ?>
            <?php if ($r['status'] === 'auto_sent'): ?><span class="pill s-won">Answered by <?= e($agent['name']) ?></span><?php elseif ($r['status'] === 'replied'): ?><span class="pill s-won">Replied</span><?php elseif ($r['status'] === 'new' && (int) $r['needs_reply']): ?><span class="pill s-contacted">Draft ready</span><?php endif; ?>
            <span class="muted small"><?= e(uk_date($r['received_at'], true)) ?></span>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<div class="mt-2"><?= partial('draft-stats', ['stats' => $stats, 'name' => $agent['name']]) ?></div>
<p class="muted small mt-2"><?= (int) $chaserCount ?> active chaser<?= $chaserCount == 1 ? '' : 's' ?>. <a class="link" href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/chasers">Manage chasers</a></p>

<?= partial('agent-chat', ['notes' => $notes, 'action' => $base . '/mailboxes/' . (int) $mb['id'] . '/chat', 'type' => 'mailbox', 'agentName' => $agent['name'], 'aiReady' => $aiReady]) ?>
