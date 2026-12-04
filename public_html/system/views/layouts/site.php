<?php
$siteName = setting('company_name', 'British AI Agents');
$pageTitle = isset($title) ? $title . ' | ' . $siteName : $siteName . ' | Custom AI agents, built for your business';
$metaDesc = $description ?? 'Custom AI agents, built for your business.';
$canonical = url(App\Core\Request::path());
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDesc) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex"><?php endif; ?>
<meta name="theme-color" content="#F5F6FA">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($title ?? $siteName) ?>">
<meta property="og:description" content="<?= e($metaDesc) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:image" content="<?= e(url('/assets/img/og.png')) ?>">
<meta property="og:locale" content="en_GB">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/assets/fonts/space-grotesk-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/instrument-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<script src="<?= asset('js/theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => $siteName,
    'url' => url('/'),
    'logo' => url('/assets/img/icon-512.png'),
    'email' => setting('contact_email'),
    'areaServed' => 'GB',
], JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="backdrop" aria-hidden="true"></div>
<?= partial('header') ?>
<main id="main">
<?= $content ?>
</main>
<?= partial('footer') ?>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
