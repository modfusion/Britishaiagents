<?php
/** Mailbox switcher and section tabs. Needs $mb, $boxes, $base, $section. */
?>
<header class="admin-head">
  <div>
    <?php if (count($boxes) > 1): ?>
      <p class="crumbs mb-0"><a href="<?= e($base) ?>?all=1">All mailboxes</a></p>
    <?php endif; ?>
    <h1><?= e($mb['label']) ?></h1>
    <p class="muted small mb-0"><?= e($mb['email']) ?><?= $mb['last_sync_at'] ? ', last checked ' . e(uk_date($mb['last_sync_at'], true)) : ', not checked yet' ?><?= (int) $mb['active'] ? '' : '. Paused' ?>.</p>
    <?php if (!empty($mb['sync_error'])): ?><p class="field-error small mb-0">Last check failed: <?= e($mb['sync_error']) ?> <a class="link" href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/settings">Check the settings</a></p><?php endif; ?>
  </div>
  <div class="btn-row">
    <form method="post" action="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/sync" data-busy="Checking for new email. This can take a minute.">
      <?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit">Check now</button>
    </form>
    <a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/settings">Settings</a>
  </div>
</header>
<nav class="tabs" aria-label="Mailbox sections">
  <a href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>"<?= $section === 'inbox' ? ' aria-current="page"' : '' ?>>Inbox</a>
  <a href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/chasers"<?= $section === 'chasers' ? ' aria-current="page"' : '' ?>>Chasers</a>
  <a href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/settings"<?= $section === 'settings' ? ' aria-current="page"' : '' ?>>Settings</a>
</nav>
