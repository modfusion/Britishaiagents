<div class="glass auth-card">
  <h1>Reset your password</h1>
  <p class="muted">Enter the email you signed up with and we will send you a link.</p>
  <form method="post" action="/forgot-password" novalidate>
    <?= csrf_field() ?>
    <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email"></div>
    <button class="btn btn-primary mt-2" type="submit" style="width:100%">Send reset link</button>
  </form>
</div>
<p class="muted small center mt-1"><a class="link" href="/login">Back to sign in</a></p>
