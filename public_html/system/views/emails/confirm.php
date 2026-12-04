<?php ob_start(); $first = explode(' ', trim($name))[0]; ?>
<p style="margin:0 0 16px">Hi <?= e($first) ?>,</p>
<?php if ($kind === 'booking'): ?>
<p>Thanks for requesting a free workflow review. We will email you within one working day to confirm a time for a 20-minute video call.</p>
<p>No preparation is needed. If it helps, have in mind the tasks that take your team the most time each week.</p>
<?php else: ?>
<p>Thanks for your message. We will reply within one working day.</p>
<?php endif; ?>
<p>If anything changes, just reply to this email.</p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
