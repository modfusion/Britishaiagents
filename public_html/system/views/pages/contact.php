<?php $errors = App\Core\Session::getFlash('errors', []); ?>
<section class="page-head">
  <div class="wrap split">
    <div>
      <h1>Contact us</h1>
      <p class="lede">Questions about an agent, a partnership or a custom build? Send us a message and we will reply within one working day.</p>
      <div class="glass panel mt-2">
        <h2>Email</h2>
        <p><a class="link" href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></p>
        <?php if (setting('contact_phone')): ?><h2 class="mt-1">Phone</h2><p class="mb-0"><a class="link" href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a></p><?php endif; ?>
        <p class="muted small mt-1 mb-0">Monday to Friday, 9am to 6pm UK time.</p>
      </div>
    </div>
    <form class="glass form-panel" id="form" method="post" action="/contact" novalidate>
      <?php if (isset($errors['form'])): ?><div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
      <?php elseif ($errors): ?><div class="alert alert-error" role="alert">Check the highlighted fields and try again.</div><?php endif; ?>
      <?= csrf_field() ?><?= form_timer() ?>
      <div class="form-grid">
        <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Your name</label><input id="name" name="name" type="text" autocomplete="name" value="<?= old('name') ?>"><?= error_for('name') ?></div>
        <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" value="<?= old('email') ?>"><?= error_for('email') ?></div>
        <div class="field"><label for="phone">Phone <span class="hint">(optional)</span></label><input id="phone" name="phone" type="tel" autocomplete="tel" value="<?= old('phone') ?>"></div>
        <div class="field"><label for="company">Company <span class="hint">(optional)</span></label><input id="company" name="company" type="text" autocomplete="organization" value="<?= old('company') ?>"></div>
        <div class="field full<?= has_error('message') ? ' is-invalid' : '' ?>"><label for="message">Message</label><textarea id="message" name="message"><?= old('message') ?></textarea><?= error_for('message') ?></div>
        <div class="field full<?= has_error('privacy') ? ' is-invalid' : '' ?>">
          <label class="check"><input type="checkbox" name="privacy" value="1"> I have read the <a href="/privacy" target="_blank">privacy notice</a>.</label><?= error_for('privacy') ?>
        </div>
      </div>
      <div class="form-foot"><p>We reply within one working day.</p><button class="btn btn-primary" type="submit">Send message</button></div>
    </form>
  </div>
</section>
