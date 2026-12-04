<?php
/** AI credits meter for one agent. $st comes from AgentControl::status(). */
$pct = (int) ($st['pct'] ?? 0);
$cls = $st['out'] ? ' is-out' : ($st['pct'] !== null && $pct >= 80 ? ' is-warn' : '');
?>
<div class="credits">
  <div class="row-between small"><span class="muted">AI credits this month</span><strong><?= $st['allowance'] > 0 ? number_format($st['used_display']) . ' of ' . number_format($st['allowance']) : number_format($st['used_display']) . ' used' ?></strong></div>
  <?php if ($st['allowance'] > 0): ?>
    <div class="credit-meter<?= $cls ?>" role="progressbar" aria-label="AI credits used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>"><span style="width:<?= $pct ?>%"></span></div>
    <p class="muted small mb-0"><?= $st['out'] ? 'All used. Starts again on ' . e($st['resets']) . '.' : number_format((int) $st['left']) . ' left. Resets on ' . e($st['resets']) . '.' ?></p>
  <?php else: ?>
    <p class="muted small mb-0">No monthly limit.</p>
  <?php endif; ?>
</div>
