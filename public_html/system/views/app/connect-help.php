<?php $who = $contact ?: 'the British AI Agents team (we will send you the name)'; ?>
<header class="admin-head"><div>
  <h1>Let us set it up for you</h1>
  <p class="muted">Prefer not to deal with the technical part? Give our team access once and we connect everything for you. You stay the owner and can remove us at any time.</p>
</div></header>

<div class="help-steps">
  <section class="glass admin-card">
    <h2>Facebook and Instagram</h2>
    <ol class="steps-list">
      <li>Open your Facebook Page and switch to it (profile picture, then the Page name).</li>
      <li>Go to <b>Settings</b>, then <b>Page setup</b>, then <b>Page access</b>.</li>
      <li>Next to <b>People with Facebook access</b>, press <b>Add New</b>.</li>
      <li>Search for <b><?= e($who) ?></b>, switch on <b>Allow this person to have full control</b> or at least <b>Content</b>, and press <b>Give access</b>.</li>
    </ol>
    <p class="muted small mb-0">Instagram is included if it is linked to the Page. If not, open Instagram, go to Settings, Account type and tools, and link it to your Facebook Page.</p>
  </section>
  <section class="glass admin-card">
    <h2>LinkedIn company page</h2>
    <ol class="steps-list">
      <li>Open your company page on LinkedIn while signed in as an admin.</li>
      <li>Press <b>Admin tools</b> (or <b>Settings</b>), then <b>Manage admins</b>.</li>
      <li>Press <b>Add admin</b>, search for <b><?= e($who) ?></b> and choose the role <b>Content admin</b>.</li>
    </ol>
  </section>
  <section class="glass admin-card">
    <h2>Email (for Ray)</h2>
    <p class="mb-0">We can connect your mailbox on a short call, so your password is typed by you and never sent by email. Tick Email below and we will book a 10-minute call.</p>
  </section>
</div>

<form class="glass admin-card mt-1" method="post" action="/app/help/connect">
  <?= csrf_field() ?>
  <h2>Tell us when you are ready</h2>
  <fieldset class="check-row"><legend class="small">What should we connect?</legend>
    <?php foreach (['Facebook', 'Instagram', 'LinkedIn', 'X', 'Email'] as $p): ?><label class="check"><input type="checkbox" name="platforms[]" value="<?= $p ?>"> <?= $p ?></label><?php endforeach; ?>
  </fieldset>
  <div class="field mt-1"><label for="note">Anything we should know? <span class="hint">(optional)</span></label><textarea id="note" name="note" rows="3" placeholder="For example: post only to the Leeds office page."></textarea></div>
  <button class="btn btn-primary mt-1" type="submit">Ask our team to set it up</button>
</form>
