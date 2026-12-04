<?php
$v = function (string $k) use ($settings) {
    $old = App\Core\Session::getFlash('old', []);
    return e($old[$k] ?? ($settings[$k] ?? ''));
};
$mail = App\Core\Config::get('mail');
?>
<header class="admin-head"><div><h1>Settings</h1><p class="muted">Company details shown on the website and in emails.</p></div></header>

<form class="glass admin-card" method="post" action="/admin/settings" novalidate>
  <?= csrf_field() ?>
  <h2>Company</h2>
  <div class="form-grid">
    <div class="field<?= has_error('company_name') ? ' is-invalid' : '' ?>"><label for="company_name">Trading name</label><input id="company_name" name="company_name" type="text" value="<?= $v('company_name') ?>"><?= error_for('company_name') ?></div>
    <div class="field"><label for="legal_name">Registered company name <span class="hint">(for example, British AI Agents Ltd)</span></label><input id="legal_name" name="legal_name" type="text" value="<?= $v('legal_name') ?>"></div>
    <div class="field"><label for="company_number">Company number</label><input id="company_number" name="company_number" type="text" value="<?= $v('company_number') ?>"></div>
    <div class="field"><label for="vat_number">VAT number <span class="hint">(if registered)</span></label><input id="vat_number" name="vat_number" type="text" value="<?= $v('vat_number') ?>"></div>
    <div class="field full"><label for="registered_address">Registered office address</label><input id="registered_address" name="registered_address" type="text" value="<?= $v('registered_address') ?>"></div>
  </div>
  <p class="muted small">UK companies must show their registered name, number and office address on their website. These appear in the footer once filled in.</p>

  <h2 class="mt-2">Contact</h2>
  <div class="form-grid">
    <div class="field<?= has_error('contact_email') ? ' is-invalid' : '' ?>"><label for="contact_email">Public email</label><input id="contact_email" name="contact_email" type="email" value="<?= $v('contact_email') ?>"><?= error_for('contact_email') ?></div>
    <div class="field"><label for="contact_phone">Public phone <span class="hint">(optional)</span></label><input id="contact_phone" name="contact_phone" type="tel" value="<?= $v('contact_phone') ?>"></div>
    <div class="field<?= has_error('notify_email') ? ' is-invalid' : '' ?>"><label for="notify_email">Send new leads to</label><input id="notify_email" name="notify_email" type="email" value="<?= $v('notify_email') ?>"><?= error_for('notify_email') ?></div>
    <div class="field"><label for="linkedin_url">LinkedIn page <span class="hint">(optional)</span></label><input id="linkedin_url" name="linkedin_url" type="url" value="<?= $v('linkedin_url') ?>"></div>
  </div>

  <h2 class="mt-2">Website</h2>
  <label class="check"><input type="checkbox" name="show_pricing" value="1"<?= ($settings['show_pricing'] ?? '1') === '1' ? ' checked' : '' ?>> Show prices on the website</label>
  <p class="muted small mt-1">Agents and their plans are managed in Agents and plans. Industry pages and done-for-you packages are edited in the files in src/Content.</p>
  <button class="btn btn-primary mt-2" type="submit">Save settings</button>
</form>

<div class="admin-grid mt-1">
  <form class="glass admin-card" id="password" method="post" action="/admin/settings/password" novalidate>
    <?= csrf_field() ?>
    <h2>Change your password</h2>
    <div class="field<?= has_error('current_password') ? ' is-invalid' : '' ?>"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password"><?= error_for('current_password') ?></div>
    <div class="field mt-1<?= has_error('new_password') ? ' is-invalid' : '' ?>"><label for="new_password">New password <span class="hint">(12 characters or more)</span></label><input id="new_password" name="new_password" type="password" autocomplete="new-password"><?= error_for('new_password') ?></div>
    <button class="btn btn-ghost mt-2" type="submit">Change password</button>
  </form>
  <form class="glass admin-card" id="email" method="post" action="/admin/settings/test-email">
    <?= csrf_field() ?>
    <h2>Email delivery</h2>
    <dl class="details">
      <div><dt>Sending method</dt><dd><?= e(strtoupper($mail['driver'] ?? 'mail')) ?></dd></div>
      <div><dt>From address</dt><dd><?= e($mail['from'] ?? '') ?></dd></div>
      <?php if (($mail['driver'] ?? '') === 'smtp'): ?><div><dt>Server</dt><dd><?= e($mail['host'] . ':' . $mail['port']) ?></dd></div><?php endif; ?>
    </dl>
    <p class="muted small">Mail settings live in the .env file. See the setup guide for 20i SMTP details.</p>
    <button class="btn btn-ghost mt-1" type="submit">Send a test email</button>
  </form>
</div>
