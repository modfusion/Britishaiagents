<?php
/** Agent badge: the agent's initial inside an orbit ring, echoing the logo. */
$size = $size ?? '';
$hue = $agent['hue'] ?? 'violet';
?>
<span class="avatar <?= e($hue) ?> <?= e($size) ?>" aria-hidden="true">
  <svg viewBox="0 0 52 52"><circle class="a-bg" cx="26" cy="26" r="21"/><path class="a-ring" d="M27.5 4.05 A22 22 0 1 0 48 26"/><circle class="a-dot" cx="43" cy="9" r="4"/></svg>
  <span><?= e(mb_substr($agent['name'], 0, 1)) ?></span>
</span>
