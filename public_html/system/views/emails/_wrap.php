<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:0;background:#EEF1F8;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#0B0F1F">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF1F8;padding:32px 12px"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden">
<tr><td style="background:#0B1533;padding:20px 32px;color:#FFFFFF;font-family:Georgia,'Times New Roman',serif;font-size:21px;font-weight:700;border-bottom:3px solid #C9A24A"><img src="<?= e(url('/assets/img/icon-192.png')) ?>" width="30" height="30" alt="" style="vertical-align:middle;border-radius:7px;margin-right:10px">British <span style="color:#C9A24A">AI</span> Agents</td></tr>
<tr><td style="padding:32px;font-size:15px;line-height:1.6"><?= $body ?></td></tr>
<tr><td style="padding:20px 32px;background:#F4F7FD;color:#6B7189;font-size:12px;line-height:1.5"><?= e(setting('legal_name') ?: setting('company_name', 'British AI Agents')) ?><?= setting('company_number') ? ', company number ' . e(setting('company_number')) : '' ?>. <?= e(url('/')) ?></td></tr>
</table></td></tr></table>
</body></html>
