<?php
/** Status pill for a customer's agent. $st comes from AgentControl::status(). */
[$cls, $label] = match ($st['state']) {
    'admin_paused' => ['s-new', 'Paused by our team'],
    'stopped' => ['s-lost', 'Stopped'],
    'no_credits' => ['s-proposal', 'Out of credits'],
    default => ['s-won', 'Working'],
};
?><span class="pill <?= $cls ?>"><?= e($label) ?></span>
