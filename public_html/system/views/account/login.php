<div class="glass auth-card">
  <h1>Sign in</h1>
  <p class="muted">Manage your agents, content and billing.</p>
  <form method="post" action="/login" novalidate>
    <?= csrf_field() ?>
    <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" value="<?= old('email') ?>"><?= error_for('email') ?></div>
    <div class="field mt-1"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password"></div>
    <p class="small mt-1 mb-0"><a class="link" href="/forgot-password">Forgotten your password?</a></p>
    <button class="btn btn-primary mt-2" type="submit" style="width:100%">Sign in</button>
  </form>
</div>
<p class="muted small center mt-1">New here? <a class="link" href="/signup">Create an account</a> or <a class="link" href="/pricing">see plans</a></p>
