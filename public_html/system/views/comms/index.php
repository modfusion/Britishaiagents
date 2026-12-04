<?php
use App\Services\Comms;
$isChat = $line['channel'] === 'whatsapp';
$tabs = $isChat ? ['all' => 'All', 'handover' => 'Needs you', 'open' => 'Brian answering'] : ['all' => 'All calls', 'in' => 'Incoming', 'out' => 'Outgoing'];
if ($isChat) { $tabs['open'] = $agent['name'] . ' answering'; }
$fresh = !$line['business_name'] && !$line['about'];
?>
<?= partial('../comms/_nav', compact('ctx', 'base', 'agent', 'line', 'allowance') + ['section' => 'inbox']) ?>

<?php if (!$aiReady): ?><p class="field-error mt-1">The AI is not switched on yet<?= $ctx['layout'] === 'admin' ? ': add an AI key in Integrations.' : '. We have been notified.' ?></p><?php endif; ?>
<?php if ($fresh): ?>
  <section class="glass admin-card mt-1 getting-started">
    <h2>Get <?= e($agent['name']) ?> ready in three steps</h2>
    <ol class="steps-mini">
      <li><b>Tell <?= e($agent['name']) ?> about your business:</b> what you do, your hours, prices you are happy to share and the answers to common questions.</li>
      <li><b>Test <?= $agent['kind'] === 'receptionist' ? 'her' : 'him' ?> by typing</b> on the settings page, and adjust the answers until you are happy.</li>
      <li><b>Go live:</b> <?= $line['number'] ? 'your number is ready' : 'our team assigns your ' . ($isChat ? 'WhatsApp number' : 'phone number') . ' and emails you when it is live' ?>.</li>
    </ol>
    <a class="btn btn-primary" href="<?= e($base) ?>/setup">Start with step 1</a>
  </section>
<?php endif; ?>

<nav class="tabs mt-1" aria-label="Filter">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="?tab=<?= e($k) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?><?= $k === 'handover' && $counts['handover'] ? ' <span>' . (int) $counts['handover'] . '</span>' : '' ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="glass admin-card empty mt-1"><p><?= $isChat ? 'No WhatsApp conversations yet. When customers message your number, they appear here.' : 'No calls yet. Every call ' . e($agent['name']) . ' answers or makes appears here with a summary.' ?></p></div>
<?php else: ?>
  <ul class="mail-list mt-1">
    <?php foreach ($rows as $r): ?>
      <li>
        <a class="glass mail-row<?= $r['status'] === 'handover' ? ' is-new' : '' ?>" href="<?= e($base) ?>/conversations/<?= (int) $r['id'] ?>">
          <span class="mail-from"><?= $r['channel'] === 'voice' ? ($r['direction'] === 'out' ? '↗ ' : '↙ ') : '' ?><?= e($r['contact_name'] ?: $r['contact']) ?></span>
          <span class="mail-subject"><?= e(mb_strimwidth((string) ($r['summary'] ?: ($r['status'] === 'handover' ? 'Waiting for your reply' : ($r['channel'] === 'voice' && $r['status'] !== 'closed' ? 'Call in progress' : 'Conversation'))), 0, 140, '…')) ?></span>
          <span class="mail-meta">
            <?php if ($r['status'] === 'handover'): ?><span class="pill s-new">Needs you</span>
            <?php elseif ($r['outcome']): ?><span class="pill s-contacted"><?= e(Comms::OUTCOMES[$r['outcome']] ?? $r['outcome']) ?></span><?php endif; ?>
            <time><?= e(uk_date($r['last_at'], true)) ?></time>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
