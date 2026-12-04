<?php
/**
 * Our team's controls for one customer's agent: credits, pause/resume.
 * Needs $cid (customer id), $aid (agent id), $name (agent name), $st (AgentControl::status) and $back (where to return).
 */
$action = '/admin/customers/' . (int) $cid . '/agents/' . (int) $aid;
$src = ['custom' => 'set for this customer', 'plan' => 'from the plan', 'default' => 'default for all customers', 'none' => 'no limit set'][$st['source']] ?? '';
?>
<div class="control-row">
  <div class="row-between"><strong><?= e($name) ?></strong><?= partial('agent-state', ['st' => $st]) ?></div>
  <?= partial('credits', ['st' => $st]) ?>
  <form class="inline-form" method="post" action="<?= e($action) ?>"><?= csrf_field() ?>
    <input type="hidden" name="action" value="allowance"><input type="hidden" name="back" value="<?= e($back) ?>">
    <div class="field"><label class="small" for="cr-<?= (int) $cid ?>-<?= (int) $aid ?>">Monthly credits <span class="hint">(<?= e($src) ?>)</span></label>
      <input id="cr-<?= (int) $cid ?>-<?= (int) $aid ?>" name="credits" type="number" min="0" step="1" value="<?= $st['custom'] !== null ? (int) $st['custom'] : '' ?>" placeholder="<?= $st['source'] !== 'custom' && $st['allowance'] > 0 ? number_format($st['allowance']) . ' (plan/default)' : 'Empty = plan or default' ?>"></div>
    <button class="btn btn-ghost btn-sm" type="submit">Save credits</button>
  </form>
  <?php if ($st['admin_paused']): ?>
    <p class="small mb-0">Paused by our team<?= $st['admin_note'] !== '' ? ': ' . e($st['admin_note']) : '' ?>.</p>
    <form method="post" action="<?= e($action) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="resume"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-primary btn-sm" type="submit">Resume <?= e($name) ?></button></form>
  <?php else: ?>
    <form class="inline-form" method="post" action="<?= e($action) ?>" data-confirm="Pause <?= e($name) ?> for this customer? It stops all work and the customer cannot start it until you resume it."><?= csrf_field() ?>
      <input type="hidden" name="action" value="pause"><input type="hidden" name="back" value="<?= e($back) ?>">
      <div class="field"><label class="small" for="pn-<?= (int) $cid ?>-<?= (int) $aid ?>">Reason <span class="hint">(the customer sees this)</span></label><input id="pn-<?= (int) $cid ?>-<?= (int) $aid ?>" name="note" type="text" maxlength="255" placeholder="For example: waiting for payment"></div>
      <button class="btn btn-danger btn-sm" type="submit">Pause <?= e($name) ?></button>
    </form>
  <?php endif; ?>
  <?php if ($st['owner_paused']): ?>
    <form class="inline-form" method="post" action="<?= e($action) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="back" value="<?= e($back) ?>">
      <span class="small muted">Stopped by <?= e($st['paused_by'] ?: 'the customer') ?><?= $st['paused_at'] ? ' on ' . e(uk_date($st['paused_at'])) : '' ?>.</span>
      <button class="btn btn-ghost btn-sm" type="submit">Start it for them</button></form>
  <?php endif; ?>
</div>
