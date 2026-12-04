<?php $intended = (string) App\Core\Session::get('customer_intended', ''); ?>
<div class="glass auth-card">
  <h1>Create your account</h1>
  <p class="muted"><?= str_starts_with($intended, '/checkout') ? 'One step before checkout. You will pay securely with Stripe next.' : 'Subscribe to agents and manage everything in one place.' ?></p>
  <form method="post" action="/signup" novalidate>
    <?= csrf_field() ?><?= form_timer() ?>
    <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Your name</label><input id="name" name="name" type="text" autocomplete="name" value="<?= old('name') ?>"><?= error_for('name') ?></div>
    <div class="field mt-1<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="email">Work email</label><input id="email" name="email" type="email" autocomplete="email" value="<?= old('email') ?>"><?= error_for('email') ?></div>
    <div class="field mt-1"><label for="company">Company <span class="hint">(optional)</span></label><input id="company" name="company" type="text" autocomplete="organization" value="<?= old('company') ?>"></div>
    <div class="field mt-1<?= has_error('password') ? ' is-invalid' : '' ?>"><label for="password">Password <span class="hint">(10 characters or more)</span></label><input id="password" name="password" type="password" autocomplete="new-password"><?= error_for('password') ?></div>
    <div class="field mt-1<?= has_error('terms') ? ' is-invalid' : '' ?>"><label class="check"><input type="checkbox" name="terms" value="1"> I agree to the <a href="/terms" target="_blank">terms</a> and have read the <a href="/privacy" target="_blank">privacy notice</a>.</label><?= error_for('terms') ?></div>
    <button class="btn btn-primary mt-2" type="submit" style="width:100%"><?= str_starts_with($intended, '/checkout') ? 'Create account and continue to payment' : 'Create account' ?></button>
  </form>
</div>
<p class="muted small center mt-1">Already have an account? <a class="link" href="/login">Sign in</a></p>
