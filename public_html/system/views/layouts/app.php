<?php
$path = App\Core\Request::path();
$nav = ['/app' => 'Overview'] + $agentNav + ['/app/billing' => 'Billing', '/app/account' => 'Account'];
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Your account') ?> | British AI Agents</title>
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
    <a class="brand" href="/"><?= partial('mark', ['size' => 30]) ?><span>British <b>AI</b> Agents</span></a>
    <nav class="admin-nav" aria-label="Account">
      <?php foreach ($nav as $href => $label):
        $active = $href === '/app' ? $path === '/app' : str_starts_with($path, $href); ?>
        <a href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="/pricing">Add an agent</a>
    </nav>
    <div class="admin-user">
      <div class="row-between"><span class="small muted">Appearance</span><?= partial('theme-toggle') ?></div>
      <span><?= e($customer['name'] ?? '') ?><small><?= e($customer['email'] ?? '') ?></small></span>
      <form method="post" action="/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Sign out</button></form>
    </div>
  </aside>
  <main class="admin-main" id="main">
    <?php if (App\Core\Session::get('acting_admin')): ?>
      <div class="acting-bar" role="status">
        <span>Our team is setting up this account. Changes are saved to the customer's account.</span>
        <form method="post" action="/app/stop-managing"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Back to admin</button></form>
      </div>
    <?php endif; ?>
    <?php if ($st = App\Core\Session::getFlash('status')): ?><div class="alert alert-ok" role="status"><?= e($st) ?></div><?php endif; ?>
    <?php if ($er = App\Core\Session::getFlash('error')): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endif; ?>
    <?= $content ?>
  </main>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
