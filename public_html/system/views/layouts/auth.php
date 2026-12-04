<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Sign in') ?> | British AI Agents</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<meta name="theme-color" content="#F5F6FA">
<script src="<?= asset('js/theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="auth-body">
<div class="backdrop" aria-hidden="true"></div>
<div class="auth-theme"><?= partial('theme-toggle') ?></div>
<main class="auth-main">
  <a class="brand auth-brand" href="/"><?= partial('mark', ['size' => 34]) ?><span>British <b>AI</b> Agents</span></a>
  <?php if ($st = App\Core\Session::getFlash('status')): ?><div class="alert alert-ok" role="status"><?= e($st) ?></div><?php endif; ?>
  <?php if ($er = App\Core\Session::getFlash('error')): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
