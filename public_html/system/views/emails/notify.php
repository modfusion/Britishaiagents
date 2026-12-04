<?php
$types = App\Controllers\AdminController::TYPES;
$times = App\Controllers\LeadController::TIMES;
$rows = [
    'Type' => $types[$lead['type']] ?? $lead['type'],
    'Name' => $lead['name'],
    'Email' => $lead['email'],
    'Phone' => $lead['phone'],
    'Company' => $lead['company'],
    'Website' => $lead['website'],
    'Industry' => $lead['industry'],
    'Team size' => $lead['team_size'],
    'Agents' => $lead['agents_interest'] ? implode(', ', array_map(fn($s) => $agents[$s]['name'] ?? $s, explode(',', $lead['agents_interest']))) : '',
    'Preferred date' => $lead['preferred_date'] ? uk_date($lead['preferred_date']) : '',
    'Preferred time' => $times[$lead['preferred_time'] ?? ''] ?? '',
    'Came from' => $lead['source_page'],
    'Campaign' => trim(($lead['utm_source'] ?? '') . ' ' . ($lead['utm_campaign'] ?? '')),
];
ob_start(); ?>
<p style="margin:0 0 16px;font-size:18px;font-weight:700">New lead from the website</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px">
<?php foreach ($rows as $k => $v): if ($v === null || $v === '') continue; ?>
<tr><td style="padding:8px 12px 8px 0;color:#6B7189;width:130px;vertical-align:top;border-bottom:1px solid #EEF1F8"><?= e($k) ?></td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8"><?= e($v) ?></td></tr>
<?php endforeach; ?>
</table>
<?php if ($lead['message']): ?><p style="margin:20px 0 6px;color:#6B7189;font-size:13px">Message</p><p style="margin:0;white-space:pre-wrap"><?= e($lead['message']) ?></p><?php endif; ?>
<p style="margin:28px 0 0"><a href="<?= e(url('/admin/leads/' . $lead['id'])) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open in admin</a></p>
<p style="margin:16px 0 0;color:#6B7189;font-size:13px">Reply to this email to answer <?= e($lead['name']) ?> directly.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
