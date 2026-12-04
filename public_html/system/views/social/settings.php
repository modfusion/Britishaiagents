<header class="admin-head">
  <div><p class="crumbs mb-0"><a href="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>"><?= e($brand['name']) ?></a></p><h1>Brand settings</h1></div>
</header>
<?php
use App\Services\SocialAccounts;
$byPlatform = [];
foreach ($accounts as $a) { $byPlatform[$a['platform']] = $a; }
?>
<section class="glass admin-card" id="accounts">
  <h2>Where <?= e($agent['name']) ?> posts</h2>
  <p class="muted small">Connect each account once. You sign in on the platform's own page, so we never see your password. Scheduled posts then go out by themselves.</p>
  <ul class="connect-list">
    <?php foreach (SocialAccounts::PLATFORMS as $k => $label): $a = $byPlatform[$k] ?? null; ?>
      <li class="connect-row">
        <span class="plat plat-<?= e($k) ?>"><?= e($label) ?></span>
        <?php if ($a): ?>
          <span class="connect-name"><span class="pill s-won">Connected</span> <?= e($a['name']) ?><?= $a['error'] ? '<br><span class="field-error small">Last problem: ' . e($a['error']) . '</span>' : '' ?><?= $k === 'linkedin' && $a['expires_at'] ? '<br><span class="muted small">LinkedIn asks to reconnect every 60 days. Next: ' . e(uk_date($a['expires_at'])) . '</span>' : '' ?>
            <?php if ($k === 'tiktok'): $tm = json_decode((string) $a['meta'], true) ?: []; ?>
              <?php if (SocialAccounts::tiktokMode() === 'direct' && ($tm['mode'] ?? '') === 'direct'): ?>
                <form class="tiktok-privacy" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/tiktok-privacy"><?= csrf_field() ?>
                  <label class="small" for="tt-privacy">Who can see posts on <?= e($tm['nickname'] ?? $a['name']) ?></label>
                  <select id="tt-privacy" name="privacy"><option value="">Choose…</option><?php foreach (SocialAccounts::TIKTOK_PRIVACY as $pv => $pl): if (!empty($tm['options']) && !in_array($pv, $tm['options'], true)) continue; ?><option value="<?= e($pv) ?>"<?= ($tm['privacy'] ?? '') === $pv ? ' selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?></select>
                  <button class="btn btn-ghost btn-sm" type="submit">Save</button>
                </form>
                <?php if (empty($tm['privacy'])): ?><span class="field-error small">Choose who can see posts before TikTok posts can go out.</span><?php endif; ?>
                <span class="muted small">Posts go straight to TikTok with music added automatically. By approving posts you agree to TikTok's Music Usage Confirmation.</span>
              <?php elseif (SocialAccounts::tiktokMode() === 'direct'): ?>
                <span class="field-error small">TikTok is now set to post directly. Press Reconnect to allow it.</span>
              <?php else: ?>
                <span class="muted small">Approved posts arrive in your TikTok inbox as drafts. Open TikTok, check the notification and tap Post.</span>
              <?php endif; ?>
            <?php endif; ?></span>
          <span class="btn-row">
            <form method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/connect/<?= e($k) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Reconnect</button></form>
            <form method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/accounts/<?= (int) $a['id'] ?>/delete" data-confirm="Stop posting to <?= e($a['name']) ?>?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Disconnect</button></form>
          </span>
        <?php else: ?>
          <span class="connect-name muted small"><?= $k === 'instagram' ? 'Needs an Instagram Business or Creator account linked to your Facebook Page.' : ($k === 'tiktok' ? 'Posts your branded pictures with their captions as TikTok photo posts.' : 'Not connected') ?></span>
          <form method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/connect/<?= e($k) ?>"><?= csrf_field() ?>
            <button class="btn btn-primary btn-sm" type="submit"<?= empty($available[$k]) ? ' disabled title="Not switched on yet"' : '' ?>>Connect <?= e(explode(' ', $label)[0]) ?></button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (in_array(false, $available, true)): ?><p class="muted small mb-0"><?= $ctx['layout'] === 'admin' ? 'Greyed-out buttons need their app keys in Integrations.' : 'Greyed-out platforms are coming soon.' ?></p><?php endif; ?>
  <?php if ($ctx['layout'] !== 'admin'): ?><p class="small mt-1 mb-0"><b>Prefer we do it?</b> <a class="link" href="/app/help/connect">Give our team access and we will connect everything for you</a>.</p><?php endif; ?>
</section>
<form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/settings" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <?= partial('../social/brand-fields', ['brand' => $brand]) ?>
  <button class="btn btn-primary mt-2" type="submit">Save settings</button>
</form>
<div class="admin-grid mt-1">
  <?php if (!empty($brand['webhook_url'])): ?>
  <form class="glass admin-card" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/test-webhook">
    <?= csrf_field() ?>
    <h2>Test automatic publishing</h2>
    <p class="muted small">Sends a sample post to your webhook so you can finish setting up your Zapier, Make or n8n scenario.</p>
    <button class="btn btn-ghost btn-sm" type="submit">Send a test post</button>
  </form>
  <?php endif; ?>
  <form class="glass admin-card" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/delete" data-confirm="Delete <?= e($brand['name']) ?> and all its posts? This cannot be undone.">
    <?= csrf_field() ?>
    <h2>Delete brand</h2>
    <p class="muted small">Removes the brand and all its posts permanently.</p>
    <button class="btn btn-danger btn-sm" type="submit">Delete brand</button>
  </form>
</div>
