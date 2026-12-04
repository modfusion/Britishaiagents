<?php
$status = App\Core\Session::getFlash('status');
$newCount = 0;
try { $newCount = (int) App\Core\DB::value("SELECT COUNT(*) FROM leads WHERE status = 'new'"); } catch (\Throwable) {}
$nav = ['/admin' => 'Overview', '/admin/leads' => 'Leads', '/admin/agents' => 'Agents and plans', '/admin/customers' => 'Customers', '/admin/credits' => 'AI credits', '/admin/payments' => 'Payments', '/admin/growth' => 'Our marketing', '/admin/numbers' => 'Phone numbers', '/admin/integrations' => 'Integrations', '/admin/users' => 'Team', '/admin/settings' => 'Settings'];
$navMatch = ['/admin/growth' => ['/admin/growth', '/admin/marketing']];
$path = App\Core\Request::path();
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Admin') ?> | British AI Agents admin</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<meta name="theme-color" content="#F5F6FA">
<script src="<?= asset('js/theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="admin-body">
<div class="backdrop" aria-hidden="true"></div>
<div class="admin-shell">
  <aside class="admin-side glass">
    <a class="brand" href="/admin"><?= partial('mark', ['size' => 30]) ?><span>British <b>AI</b> Agents</span></a>
    <nav class="admin-nav" aria-label="Admin">
      <?php foreach ($nav as $href => $label):
        $active = $href === '/admin' ? $path === '/admin' : (bool) array_filter($navMatch[$href] ?? [$href], fn($m) => str_starts_with($path, $m)); ?>
        <a href="<?= $href ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($href === '/admin/leads' && $newCount): ?><span class="count"><?= $newCount ?></span><?php endif; ?></a>
      <?php endforeach; ?>
      <a href="/" target="_blank" rel="noopener">View website</a>
    </nav>
    <div class="admin-user">
      <div class="row-between"><span class="small muted">Appearance</span><?= partial('theme-toggle') ?></div>
      <span><?= e($user['name'] ?? '') ?><small><?= e($user['email'] ?? '') ?></small></span>
      <form method="post" action="/admin/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Sign out</button></form>
      <p class="muted small mt-1 mb-0">Version <?= e(app_version()) ?></p>
    </div>
  </aside>
  <main class="admin-main" id="main">
    <?php if ($status): ?><div class="alert alert-ok" role="status"><?= e($status) ?></div><?php endif; ?>
    <?php if ($er = App\Core\Session::getFlash('error')): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endif; ?>
    <?= $content ?>
  </main>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
