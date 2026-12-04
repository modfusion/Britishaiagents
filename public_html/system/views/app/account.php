<header class="admin-head"><div><h1>Account</h1><p class="muted">Your details and password.</p></div></header>
<form class="glass admin-card" method="post" action="/app/account" novalidate style="max-width:40rem">
  <?= csrf_field() ?>
  <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Name</label><input id="name" name="name" type="text" value="<?= e($customer['name']) ?>"><?= error_for('name') ?></div>
  <div class="field mt-1"><label for="company">Company</label><input id="company" name="company" type="text" value="<?= e($customer['company']) ?>"></div>
  <div class="field mt-1"><label>Email</label><p class="mb-0"><?= e($customer['email']) ?></p></div>
  <h2 class="mt-2">Change password</h2>
  <div class="field<?= has_error('current_password') ? ' is-invalid' : '' ?>"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password"><?= error_for('current_password') ?></div>
  <div class="field mt-1<?= has_error('new_password') ? ' is-invalid' : '' ?>"><label for="new_password">New password <span class="hint">(leave empty to keep your current one)</span></label><input id="new_password" name="new_password" type="password" autocomplete="new-password"><?= error_for('new_password') ?></div>
  <button class="btn btn-primary mt-2" type="submit">Save changes</button>
  <p class="muted small mt-2 mb-0">To close your account and delete your data, email <a class="link" href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a>.</p>
</form>
