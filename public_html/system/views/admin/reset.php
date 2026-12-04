<div class="glass auth-card">
  <?php if (!$valid): ?>
    <h1>This link has expired</h1>
    <p class="muted">Reset links work for one hour and only once. Request a new one.</p>
    <a class="btn btn-primary mt-1" href="/admin/forgot-password">Request a new link</a>
  <?php else: ?>
    <h1>Choose a new password</h1>
    <form method="post" action="/admin/reset-password/<?= e($token) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field<?= has_error('password') ? ' is-invalid' : '' ?>"><label for="password">New password <span class="hint">(10 characters or more)</span></label><input id="password" name="password" type="password" autocomplete="new-password"><?= error_for('password') ?></div>
      <button class="btn btn-primary mt-2" type="submit" style="width:100%">Save new password</button>
    </form>
  <?php endif; ?>
</div>
