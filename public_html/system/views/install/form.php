<?php
$errors = App\Core\Session::getFlash('errors', []);
$allOk = !in_array(false, array_column($checks, 1), true);
$sqlite = ($db['driver'] ?? '') === 'sqlite';
?>
<div class="glass auth-card auth-wide">
  <h1>Set up your site</h1>
  <p class="muted">This runs once. It saves your database details, creates the tables and your admin account, then locks itself.</p>

  <h2 class="mt-2">Server check</h2>
  <ul class="checklist">
    <?php foreach ($checks as [$label, $ok, $fix]): ?>
      <li class="<?= $ok ? 'ok' : 'bad' ?>"><strong><?= e($label) ?></strong><?php if (!$ok): ?><span><?= e($fix) ?></span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>

  <?php if ($errors): ?><div class="alert alert-error" role="alert">Check the highlighted fields and try again.</div><?php endif; ?>

  <form method="post" action="/install" novalidate>
    <?= csrf_field() ?>
    <?php if (!$sqlite): ?>
    <h2 class="mt-2">Database</h2>
    <p class="muted small">Find these in My20i, under MySQL Databases. The database name and username are usually the same.</p>
    <div class="form-grid">
      <div class="field"><label for="db_host">Server</label><input id="db_host" name="db_host" type="text" value="<?= old('db_host', $db['host'] ?? '127.0.0.1') ?>"></div>
      <div class="field"><label for="db_port">Port</label><input id="db_port" name="db_port" type="text" value="<?= old('db_port', $db['port'] ?? '3306') ?>"></div>
      <div class="field"><label for="db_database">Database name</label><input id="db_database" name="db_database" type="text" value="<?= old('db_database', $db['database'] ?? '') ?>"></div>
      <div class="field"><label for="db_username">Username</label><input id="db_username" name="db_username" type="text" value="<?= old('db_username', $db['username'] ?? '') ?>"></div>
      <div class="field full<?= has_error('db_password') ? ' is-invalid' : '' ?>"><label for="db_password">Password</label><input id="db_password" name="db_password" type="password" value="<?= e($db['password'] ?? '') ?>" autocomplete="off"><?= error_for('db_password') ?></div>
    </div>
    <?php else: ?>
      <p class="muted small mt-2">Local development mode: using the SQLite database set in .env.</p>
    <?php endif; ?>

    <h2 class="mt-2">Website</h2>
    <div class="form-grid">
      <div class="field full<?= has_error('app_url') ? ' is-invalid' : '' ?>"><label for="app_url">Main address</label><input id="app_url" name="app_url" type="text" value="<?= old('app_url', $appUrl) ?>"><?= error_for('app_url') ?><p class="muted small mt-0" style="margin-top:.35rem">Visitors on any other address, such as britishaiagents.com, will be sent here.</p></div>
    </div>

    <h2 class="mt-2">Your admin account</h2>
    <div class="form-grid">
      <div class="field<?= has_error('admin_name') ? ' is-invalid' : '' ?>"><label for="admin_name">Your name</label><input id="admin_name" name="admin_name" type="text" autocomplete="name" value="<?= old('admin_name') ?>"><?= error_for('admin_name') ?></div>
      <div class="field<?= has_error('admin_email') ? ' is-invalid' : '' ?>"><label for="admin_email">Email</label><input id="admin_email" name="admin_email" type="email" autocomplete="username" value="<?= old('admin_email') ?>"><?= error_for('admin_email') ?></div>
      <div class="field<?= has_error('admin_password') ? ' is-invalid' : '' ?>"><label for="admin_password">Password <span class="hint">(12 characters or more)</span></label><input id="admin_password" name="admin_password" type="password" autocomplete="new-password"><?= error_for('admin_password') ?></div>
      <div class="field"><label for="notify_email">Send new leads to <span class="hint">(optional)</span></label><input id="notify_email" name="notify_email" type="email" placeholder="Defaults to your email" value="<?= old('notify_email') ?>"></div>
    </div>
    <button class="btn btn-primary btn-lg mt-2" type="submit"<?= $allOk ? '' : ' disabled' ?>>Set up my site</button>
    <?php if (!$allOk): ?><p class="field-error">Fix the server check items above, then refresh this page.</p><?php endif; ?>
  </form>
</div>
