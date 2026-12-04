<div class="glass auth-card">
  <h1>Sign in</h1>
  <p class="muted">Manage leads and settings for your website.</p>
  <form method="post" action="/admin/login" novalidate>
    <?= csrf_field() ?>
    <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" value="<?= old('email') ?>" autofocus><?= error_for('email') ?></div>
    <div class="field mt-1"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password"></div>
    <button class="btn btn-primary mt-2" type="submit" style="width:100%">Sign in</button>
  </form>
  <p class="small center mt-1 mb-0"><a class="link" href="/admin/forgot-password">Forgotten your password?</a></p>
</div>
<p class="muted small center mt-1"><a href="/">Back to the website</a></p>
