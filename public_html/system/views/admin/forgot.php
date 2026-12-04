<div class="glass auth-card">
  <h1>Reset your password</h1>
  <p class="muted">Enter the email you sign in with. We will email you a link to choose a new password.</p>
  <form method="post" action="/admin/forgot-password" novalidate>
    <?= csrf_field() ?>
    <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" autofocus required></div>
    <button class="btn btn-primary mt-2" type="submit" style="width:100%">Email me a reset link</button>
  </form>
</div>
<p class="muted small center mt-1"><a href="/admin/login">Back to sign in</a></p>
