<?php ob_start(); ?>
<p style="margin:0 0 16px;font-size:18px;font-weight:700">New subscription</p>
<p><?= e($customer['name']) ?><?= $customer['company'] ? ' from ' . e($customer['company']) : '' ?> (<?= e($customer['email']) ?>) subscribed to <?= e(($agent['name'] ?? 'an agent') . ', ' . ($plan['name'] ?? '')) ?>.</p>
<p><a href="<?= e(url('/admin/customers/' . $customer['id'])) ?>" style="color:#12307A;font-weight:600">View customer</a></p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
