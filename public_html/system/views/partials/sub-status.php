<?php
$labels = ['active' => 'Active', 'trialing' => 'Free trial', 'past_due' => 'Payment overdue', 'canceled' => 'Cancelled', 'incomplete' => 'Awaiting payment', 'incomplete_expired' => 'Expired', 'unpaid' => 'Unpaid', 'paused' => 'Paused', 'free' => 'Free access', 'ended' => 'Ended'];
$cls = ['active' => 's-won', 'trialing' => 's-call_booked', 'past_due' => 's-new', 'canceled' => 's-lost', 'unpaid' => 's-new', 'free' => 's-won'][$status] ?? 's-lost';
?><span class="pill <?= $cls ?>"><?= e($labels[$status] ?? ucfirst(str_replace('_', ' ', $status))) ?></span>
