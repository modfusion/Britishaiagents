<?php
use App\Controllers\InboxController;
$old = App\Core\Session::getFlash('old', []);
$val = fn(string $k, string $def = '') => e($old[$k] ?? ($mb[$k] ?? $def));
$flag = fn(string $k, int $def = 0) => isset($old['_posted']) ? !empty($old[$k]) : (bool) ($mb[$k] ?? $def);
$sel = fn(string $k, string $v, string $def) => (($old[$k] ?? ($mb[$k] ?? $def)) === $v) ? ' selected' : '';
?>
<?php if ($mb): ?>
  <?= partial('../inbox/_nav', ['mb' => $mb, 'boxes' => $boxes, 'base' => $base, 'section' => 'settings']) ?>
<?php else: ?>
  <header class="admin-head"><div>
    <?php if ($boxes): ?><p class="crumbs mb-0"><a href="<?= e($base) ?>?all=1">All mailboxes</a></p><?php endif; ?>
    <h1>Connect a mailbox</h1>
    <p class="muted"><?= e($agent['name']) ?> reads and sends your email the same way the mail app on your phone does. We check it works before saving.</p>
  </div></header>
<?php endif; ?>

<?php
$oauth = App\Services\MailOAuth::available();
$isOAuth = $mb && App\Services\InboxEngine::usesOAuth($mb);
$pname = ['google' => 'Google', 'microsoft' => 'Microsoft'];
$signinBtn = function (string $p, string $label) use ($base, $mb) {
    return '<form method="post" action="' . e($base) . '/mailboxes/signin/' . $p . '">' . csrf_field()
        . ($mb ? '<input type="hidden" name="mailbox" value="' . (int) $mb['id'] . '">' : '')
        . '<button class="btn btn-signin btn-' . $p . '" type="submit">' . partial('provider-logo', ['p' => $p]) . '<span>' . e($label) . '</span></button></form>';
};
?>
<?php if (!$mb && ($oauth['google'] || $oauth['microsoft'])): ?>
<section class="glass admin-card mt-1 signin-card">
  <h2>Sign in to your mailbox</h2>
  <p class="muted small">The quickest way: sign in on Google's or Microsoft's own page and approve access. No passwords or app passwords, and you can remove access at any time from your account.</p>
  <div class="signin-row">
    <?php if ($oauth['google']): ?><?= $signinBtn('google', 'Sign in with Google') ?><?php endif; ?>
    <?php if ($oauth['microsoft']): ?><?= $signinBtn('microsoft', 'Sign in with Microsoft') ?><?php endif; ?>
  </div>
  <p class="muted small mb-0">Google: Gmail and Google Workspace. Microsoft: Microsoft 365, Outlook.com and Hotmail. Any other email (20i, Zoho, iCloud, your own domain): use the form below.</p>
</section>
<?php endif; ?>
<form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/mailboxes<?= $mb ? '/' . (int) $mb['id'] . '/settings' : '' ?>" novalidate data-busy="Finding your settings and connecting. This takes a few seconds.">
  <?= csrf_field() ?>
<?php if ($isOAuth): ?>
  <h2>Your mailbox</h2>
  <p class="small"><span class="pill s-won">Signed in with <?= e($pname[$mb['auth_type']] ?? '') ?></span> <b><?= e($mb['email']) ?></b></p>
  <p class="muted small">No password is stored. If <?= e($agent['name']) ?> shows a sign-in error, or you changed your password, sign in again.</p>
  <div class="field full"><label for="m-label">Name for this mailbox <span class="hint">(optional)</span></label><input id="m-label" name="label" type="text" value="<?= $val('label') ?>" placeholder="For example, Enquiries"></div>
<?php else: ?>
  <h2><?= !$mb && ($oauth['google'] || $oauth['microsoft']) ? 'Or connect with a password' : 'Your mailbox' ?></h2>
  <p class="muted small">Enter the email address and its password. We find the rest of the settings for you.</p>
  <div class="form-grid">
    <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="m-email">Email address</label><input id="m-email" name="email" type="email" autocomplete="off" value="<?= $val('email') ?>" placeholder="hello@yourcompany.co.uk"><?= error_for('email') ?></div>
    <div class="field<?= has_error('password') ? ' is-invalid' : '' ?>"><label for="m-pass">Password</label><input id="m-pass" name="password" type="password" autocomplete="new-password" placeholder="<?= $mb ? 'Leave blank to keep the saved password' : 'The password you use for this email' ?>"><?= error_for('password') ?></div>
    <div class="field full"><label for="m-label">Name for this mailbox <span class="hint">(optional)</span></label><input id="m-label" name="label" type="text" value="<?= $val('label') ?>" placeholder="For example, Enquiries"></div>
  </div>
  <div class="help-box mt-1">
    <p class="small mb-0"><b>Using Gmail or Google Workspace?</b> <?= $oauth['google'] ? 'Use "Sign in with Google" above, or' : 'Google needs' ?> an app password instead of your normal one. <a class="link" href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">Create an app password</a> (2-Step Verification must be on), name it "British AI Agents" and paste the 16 letters above (spaces are fine).</p>
    <p class="small mb-0 mt-1"><b>Using iCloud?</b> <a class="link" href="https://account.apple.com" target="_blank" rel="noopener">Create an app-specific password</a> under Sign-In and Security.</p>
    <p class="small mb-0 mt-1"><b>Microsoft 365, Outlook or Hotmail</b> <?= $oauth['microsoft'] ? 'use "Sign in with Microsoft" above.' : 'cannot be connected with a password. Ask us to switch on "Sign in with Microsoft".' ?></p>
    <?php if ($ctx['layout'] !== 'admin'): ?><p class="small mb-0 mt-1"><b>Prefer we do it?</b> <a class="link" href="/app/help/connect">Book a 10-minute set-up call with our team</a>.</p><?php endif; ?>
  </div>
  <details class="advanced mt-1"<?= (has_error('imap_host') || has_error('smtp_host') || $mb) ? ' open' : '' ?>>
    <summary class="small">Advanced settings (only if your email provider gave you server details)</summary>
    <div class="form-grid mt-1">
      <div class="field full">
        <label for="m-preset">Email provider</label>
        <select id="m-preset" data-mail-preset>
          <option value="">Find automatically</option>
          <?php foreach (InboxController::PRESETS as $k => $p): ?>
            <option value="<?= e($k) ?>" data-imap="<?= e($p[1]) ?>" data-imap-port="<?= $p[2] ?>" data-imap-enc="<?= $p[3] ?>" data-smtp="<?= e($p[4]) ?>" data-smtp-port="<?= $p[5] ?>" data-smtp-enc="<?= $p[6] ?>"><?= e($p[0]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="m-user">Username <span class="hint">(usually the email address)</span></label><input id="m-user" name="username" type="text" autocomplete="off" value="<?= $val('username') ?>"></div>
      <div class="field"></div>
      <div class="field<?= has_error('imap_host') ? ' is-invalid' : '' ?>"><label for="m-imap">Incoming server (IMAP)</label><input id="m-imap" name="imap_host" type="text" value="<?= $val('imap_host') ?>" placeholder="Found automatically"><?= error_for('imap_host') ?></div>
      <div class="field port-pair">
        <div><label for="m-iport">Port</label><input id="m-iport" name="imap_port" type="number" value="<?= $val('imap_port', '993') ?>"></div>
        <div><label for="m-ienc">Security</label><select id="m-ienc" name="imap_enc"><option value="ssl"<?= $sel('imap_enc', 'ssl', 'ssl') ?>>SSL/TLS</option><option value="tls"<?= $sel('imap_enc', 'tls', 'ssl') ?>>STARTTLS</option></select></div>
      </div>
      <div class="field<?= has_error('smtp_host') ? ' is-invalid' : '' ?>"><label for="m-smtp">Outgoing server (SMTP)</label><input id="m-smtp" name="smtp_host" type="text" value="<?= $val('smtp_host') ?>" placeholder="Found automatically"><?= error_for('smtp_host') ?></div>
      <div class="field port-pair">
        <div><label for="m-sport">Port</label><input id="m-sport" name="smtp_port" type="number" value="<?= $val('smtp_port', '465') ?>"></div>
        <div><label for="m-senc">Security</label><select id="m-senc" name="smtp_enc"><option value="ssl"<?= $sel('smtp_enc', 'ssl', 'ssl') ?>>SSL/TLS</option><option value="tls"<?= $sel('smtp_enc', 'tls', 'ssl') ?>>STARTTLS</option></select></div>
      </div>
    </div>
  </details>
<?php endif; ?>

  <h2 class="mt-2">How <?= e($agent['name']) ?> writes</h2>
  <div class="form-grid">
    <div class="field"><label for="m-from">Name on sent email</label><input id="m-from" name="from_name" type="text" value="<?= $val('from_name') ?>" placeholder="For example, Sarah at Smith Accountants"></div>
    <div class="field full"><label for="m-about">About the business</label><textarea id="m-about" name="about" rows="3" placeholder="What you do, who for, opening hours, how to book a call, typical prices if you are happy to share them."><?= $val('about') ?></textarea></div>
    <div class="field full"><label for="m-tone">Tone</label><input id="m-tone" name="tone" type="text" value="<?= $val('tone') ?>" placeholder="For example: friendly and brief, first names, no exclamation marks"></div>
    <div class="field full"><label for="m-rules">Rules <span class="hint">(optional)</span></label><textarea id="m-rules" name="rules" rows="3" placeholder="For example: never quote a fee by email. Send new enquiries our booking link: https://..."><?= $val('rules') ?></textarea></div>
    <div class="field full"><label for="m-sig">Sign-off</label><textarea id="m-sig" name="signature" rows="3" placeholder="Kind regards,&#10;Sarah&#10;Smith Accountants | 020 0000 0000"><?= $val('signature') ?></textarea></div>
  </div>

  <?php
  use App\Services\InboxEngine as IE;
  $draftable = array_diff_key(IE::CATEGORIES, array_flip(IE::NEVER_DRAFT));
  $dcats = isset($old['_posted']) ? (array) ($old['draft_categories'] ?? []) : ($mb ? IE::draftCategories($mb) : IE::DEFAULT_DRAFT);
  $scats = isset($old['_posted']) ? (array) ($old['send_categories'] ?? []) : ($mb ? IE::sendCategories($mb) : ['enquiry']);
  ?>
  <input type="hidden" name="_draft_controls" value="1">
  <h2 class="mt-2" id="drafting">Which emails <?= e($agent['name']) ?> drafts replies for</h2>
  <p class="muted small"><?= e($agent['name']) ?> sorts every email, but only writes a draft for the kinds you tick. Newsletters, promotions, notifications and spam never get a draft. For anything else you can press "Write a reply" on the email.</p>
  <div class="check-grid">
    <?php foreach ($draftable as $k => $label): ?>
      <label class="check"><input type="checkbox" name="draft_categories[]" value="<?= e($k) ?>"<?= in_array($k, $dcats, true) ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
  </div>
  <div class="form-grid mt-1">
    <div class="field"><label for="m-dprio">Draft for</label>
      <select id="m-dprio" name="draft_priority"><?php foreach (IE::PRIORITIES as $k => $label): ?><option value="<?= e($k) ?>"<?= $sel('draft_priority', $k, 'low') ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="m-len">Reply length</label>
      <select id="m-len" name="reply_length"><?php foreach (IE::LENGTHS as $k => $label): ?><option value="<?= e($k) ?>"<?= $sel('reply_length', $k, 'medium') ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="field full"><label for="m-skip">Never draft for these senders <span class="hint">(one per line: an address, or a whole domain like @hmrc.gov.uk)</span></label>
      <textarea id="m-skip" name="skip_senders" rows="3" placeholder="@hmrc.gov.uk&#10;accounts@oursupplier.co.uk"><?= $val('skip_senders') ?></textarea></div>
  </div>

  <h2 class="mt-2" id="voice">Writing style</h2>
  <p class="muted small"><?= e($agent['name']) ?> reads your recent sent email to learn how you write: greetings, sign-off words, length and tone. It refreshes this every month. You can edit it.</p>
  <label class="check"><input type="checkbox" name="use_voice" value="1"<?= $flag('use_voice', 1) ? ' checked' : '' ?>> Write replies in my style</label>
  <div class="field mt-1"><label for="m-voice">How you write <?= $mb && !empty($mb['voice']) && $mb['voice_at'] ? '<span class="hint">(learned ' . e(uk_date($mb['voice_at'])) . ')</span>' : '' ?></label>
    <textarea id="m-voice" name="voice" rows="6" placeholder="<?= $mb ? 'Not learned yet. Press "Learn from my sent email", or it happens automatically within a day.' : 'Learned automatically from your sent email after you connect.' ?>"><?= $val('voice') ?></textarea></div>
  <?php if ($mb): ?><button class="btn btn-ghost btn-sm" type="submit" form="learn-voice">Learn from my sent email now</button><?php endif; ?>

  <h2 class="mt-2">Labels</h2>
  <p class="muted small">One label per line, with what it is for after a colon. <?= e($agent['name']) ?> puts the right labels on each new email.</p>
  <?php $labelText = isset($old['labels_text']) ? $old['labels_text'] : implode("\n", array_map(fn($l) => $l['name'] . ($l['rule'] !== '' ? ': ' . $l['rule'] : ''), App\Services\InboxEngine::labels($mb ?? []))); ?>
  <div class="form-grid">
    <div class="field full"><label for="m-labels" class="visually-hidden">Labels</label><textarea id="m-labels" name="labels_text" rows="4" placeholder="Government: emails from HMRC or Companies House&#10;Clients: anyone we already work for&#10;Invoices: bills and payment reminders from suppliers"><?= e($labelText) ?></textarea></div>
    <div class="field full"><label for="m-lmode">Show labels in my mail app too</label>
      <select id="m-lmode" name="label_mode">
        <option value="auto"<?= $sel('label_mode', 'auto', 'auto') ?>>Gmail: yes, as Gmail labels. Other mail: only here</option>
        <option value="folders"<?= $sel('label_mode', 'folders', 'auto') ?>>Yes: Gmail labels, or a copy in an "Ray" folder for other mail</option>
        <option value="off"<?= $sel('label_mode', 'off', 'auto') ?>>No, only show labels here</option>
      </select></div>
  </div>

  <div class="autopilot-box mt-2">
    <h3>Autopilot</h3>
    <label class="check"><input type="checkbox" name="digest" value="1"<?= $flag('digest', 1) ? ' checked' : '' ?>> Email me a morning summary of what needs a reply.</label>
    <label class="check mt-1"><input type="checkbox" name="save_drafts" value="1"<?= $flag('save_drafts') ? ' checked' : '' ?>> Also put reply drafts in my mail app's Drafts folder, so I can send them from my phone.</label>
    <label class="check mt-1"><input type="checkbox" name="auto_send" value="1"<?= $flag('auto_send') ? ' checked' : '' ?>> Let <?= e($agent['name']) ?> send some replies by itself, without waiting for me.</label>
    <div class="send-cats">
      <p class="muted small mb-0">Only for these kinds of email, and only when <?= e($agent['name']) ?> is sure (<?= IE::SEND_CONFIDENCE ?>% or more) and nothing needs checking. Everything else waits for you.</p>
      <div class="check-grid">
        <?php foreach ($draftable as $k => $label): ?>
          <label class="check"><input type="checkbox" name="send_categories[]" value="<?= e($k) ?>"<?= in_array($k, $scats, true) ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($mb): ?><label class="check mt-1"><input type="checkbox" name="active" value="1"<?= $flag('active', 1) ? ' checked' : '' ?>> Check this mailbox automatically every 10 minutes.</label><?php endif; ?>
  </div>
  <p class="muted small mt-1"><?= $isOAuth ? 'No password is stored: access can be removed at any time from your ' . e($pname[$mb['auth_type']] ?? '') . ' account.' : 'Your password is stored encrypted.' ?> <?= e($agent['name']) ?> never deletes, moves or marks your email as read; it only tidies away drafts it wrote itself. Email text is kept here for 60 days, then deleted.</p>
  <button class="btn btn-primary mt-1" type="submit"><?= $mb ? 'Save settings' : 'Connect mailbox' ?></button>
</form>
<?php if ($mb): ?><form id="learn-voice" method="post" action="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/voice" data-busy="<?= e($agent['name']) ?> is reading your sent email."><?= csrf_field() ?></form><?php endif; ?>

<?php if ($isOAuth): ?>
  <section class="glass admin-card mt-1"><h2>Sign-in</h2><p class="muted small">Signed in as <?= e($mb['email']) ?>. Sign in again if you changed your password or removed access.</p><?= $signinBtn($mb['auth_type'], 'Sign in again with ' . ($pname[$mb['auth_type']] ?? '')) ?></section>
<?php elseif ($mb && (($oauth['google'] && preg_match('/gmail|google/i', $mb['imap_host'])) || ($oauth['microsoft'] && preg_match('/office365|outlook/i', $mb['imap_host'])))): ?>
  <?php $pp = preg_match('/gmail|google/i', $mb['imap_host']) ? 'google' : 'microsoft'; ?>
  <section class="glass admin-card mt-1"><h2>Stop using an app password</h2><p class="muted small">Sign in with <?= e($pname[$pp]) ?> instead. It is more secure and keeps working when you change your password.</p><?= $signinBtn($pp, 'Sign in with ' . $pname[$pp]) ?></section>
<?php endif; ?>

<?php if ($mb): ?>
  <form class="mt-2" method="post" action="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/delete" data-confirm="Disconnect this mailbox and delete the emails stored here? Your mailbox itself is not changed.">
    <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Disconnect mailbox</button>
  </form>
<?php endif; ?>
