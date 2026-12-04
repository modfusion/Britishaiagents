<?php
use App\Services\Comms;
$st = ['pending' => 'Waiting', 'calling' => 'Calling now', 'done' => 'Done'];
$done = count(array_filter($contacts, fn($r) => $r['status'] === 'done'));
?>
<header class="admin-head">
  <div>
    <p class="crumbs mb-0"><a href="<?= e($base) ?>/campaigns">Call lists</a></p>
    <h1><?= e($c['name']) ?></h1>
    <p class="muted small mb-0"><?= $done ?> of <?= count($contacts) ?> done. Calls <?= e($c['hours_from'] . ' to ' . $c['hours_to']) ?><?= (int) $c['weekdays_only'] ? ' on weekdays' : '' ?>, up to <?= (int) $c['max_attempts'] ?> tries each.
      <?= $c['status'] === 'running' && !$inHours ? '<b>Outside calling hours now: calling resumes at ' . e($c['hours_from']) . '.</b>' : '' ?></p>
  </div>
  <div class="btn-row">
    <?php if (in_array($c['status'], ['draft', 'paused'], true)): ?>
      <form method="post" action="<?= e($base) ?>/campaigns/<?= (int) $c['id'] ?>" data-confirm="Start calling the people on this list?"><?= csrf_field() ?><input type="hidden" name="action" value="start"><button class="btn btn-primary btn-sm" type="submit"<?= $twilio ? '' : ' disabled' ?>>Start calling</button></form>
    <?php elseif ($c['status'] === 'running'): ?>
      <form method="post" action="<?= e($base) ?>/campaigns/<?= (int) $c['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="pause"><button class="btn btn-primary btn-sm" type="submit">Pause</button></form>
    <?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/campaigns/<?= (int) $c['id'] ?>/export">Download results</a>
    <form method="post" action="<?= e($base) ?>/campaigns/<?= (int) $c['id'] ?>" data-confirm="Delete this list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form>
  </div>
</header>
<?php if (!$twilio): ?><p class="field-error">Phone calls are not switched on yet<?= $ctx['layout'] === 'admin' ? ': connect Twilio in Integrations.' : '. Our team has been told.' ?></p><?php endif; ?>
<details class="glass admin-card mt-1"><summary><b>What <?= e($agent['name']) ?> says these calls are for</b></summary><p class="mt-1 mb-0" style="white-space:pre-wrap"><?= e($c['goal']) ?></p></details>
<div class="table-wrap mt-1"><table class="lead-table">
  <thead><tr><th>Person</th><th>Status</th><th>Outcome</th><th>Summary</th></tr></thead>
  <tbody><?php foreach ($contacts as $r): ?>
    <tr><td><b><?= e($r['name'] ?: '—') ?></b><br><span class="muted small"><?= e($r['phone']) ?></span><?= $r['notes'] ? '<br><span class="muted small">' . e($r['notes']) . '</span>' : '' ?></td>
    <td><?= e($st[$r['status']] ?? $r['status']) ?><?= (int) $r['attempts'] ? '<br><span class="muted small">' . (int) $r['attempts'] . ' tr' . ((int) $r['attempts'] === 1 ? 'y' : 'ies') . '</span>' : '' ?></td>
    <td><?= $r['outcome'] ? '<span class="pill s-contacted">' . e(Comms::OUTCOMES[$r['outcome']] ?? $r['outcome']) . '</span>' : '' ?></td>
    <td class="small"><?= e(mb_strimwidth((string) $r['summary'], 0, 220, '…')) ?><?= $r['conversation_id'] && $r['status'] === 'done' ? ' <a class="link" href="' . e($base) . '/conversations/' . (int) $r['conversation_id'] . '">Transcript</a>' : '' ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
