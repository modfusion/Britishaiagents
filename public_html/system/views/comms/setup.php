<?php
use App\Services\Twilio;
$old = App\Core\Session::getFlash('old', []);
$v = fn(string $k) => e($old[$k] ?? ($line[$k] ?? ''));
$isChat = $line['channel'] === 'whatsapp';
$name = $agent['name'];
?>
<?= partial('../comms/_nav', compact('ctx', 'base', 'agent', 'line', 'allowance') + ['section' => 'setup']) ?>

<form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/setup" novalidate>
  <?= csrf_field() ?>
  <h2>Your business</h2>
  <p class="muted small"><?= e($name) ?> only uses what you write here. Plain sentences are best. Never include passwords or bank details.</p>
  <div class="form-grid">
    <div class="field"><label for="s-biz">Business name</label><input id="s-biz" name="business_name" type="text" value="<?= $v('business_name') ?>" placeholder="Smith Accountants"></div>
    <div class="field"><label for="s-hours">Opening hours</label><input id="s-hours" name="hours" type="text" value="<?= $v('hours') ?>" placeholder="Monday to Friday, 9am to 5:30pm"></div>
    <div class="field full"><label for="s-about">What you do</label><textarea id="s-about" name="about" rows="4" placeholder="We are a firm of accountants in Leeds. We do bookkeeping, VAT returns, payroll and self assessment for small businesses and sole traders. Fixed monthly fees from £95 + VAT."><?= $v('about') ?></textarea></div>
    <div class="field full"><label for="s-faqs">Common questions and your answers</label><textarea id="s-faqs" name="faqs" rows="6" placeholder="Where are you? 12 Park Row, Leeds LS1 5HD. Parking on Park Square.&#10;Do you do tax returns? Yes, from £180 + VAT for a straightforward return.&#10;How quickly do you reply? Within one working day."><?= $v('faqs') ?></textarea></div>
    <div class="field full"><label for="s-rules">Always hand these to a person</label><textarea id="s-rules" name="rules" rows="3" placeholder="Complaints. Anything about an HMRC investigation. Requests to cancel. Anyone upset."><?= $v('rules') ?></textarea></div>
  </div>

  <h2 class="mt-2"><?= $isChat ? 'Replies' : 'Calls' ?></h2>
  <div class="form-grid">
    <?php if (!$isChat): ?>
      <div class="field full<?= has_error('greeting') ? ' is-invalid' : '' ?>"><label for="s-greet">How <?= e($name) ?> answers the phone</label><input id="s-greet" name="greeting" type="text" maxlength="400" value="<?= $v('greeting') ?>" placeholder="Hello, you've reached Smith Accountants. I'm <?= e($name) ?>, the virtual assistant. How can I help?"><p class="muted small mb-0">Keep "virtual assistant" in it: callers should know they are talking to AI.</p></div>
      <div class="field"><label for="s-voice">Voice</label><select id="s-voice" name="voice"><?php foreach (Twilio::VOICES as $k => $l): ?><option value="<?= e($k) ?>"<?= ($old['voice'] ?? $line['voice']) === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field<?= has_error('transfer_number') ? ' is-invalid' : '' ?>"><label for="s-transfer">Put urgent calls through to <span class="hint">(optional)</span></label><input id="s-transfer" name="transfer_number" type="tel" value="<?= $v('transfer_number') ?>" placeholder="07700 900123"><?= error_for('transfer_number') ?><p class="muted small mb-0">Leave empty and <?= e($name) ?> takes a message instead.</p></div>
    <?php endif; ?>
    <div class="field<?= has_error('booking_link') ? ' is-invalid' : '' ?>"><label for="s-book">Booking link <span class="hint">(optional)</span></label><input id="s-book" name="booking_link" type="url" value="<?= $v('booking_link') ?>" placeholder="https://calendly.com/smith-accountants"><?= error_for('booking_link') ?><p class="muted small mb-0"><?= $isChat ? 'Shared when someone wants an appointment.' : 'Sent by text when a caller wants to book.' ?></p></div>
    <div class="field<?= has_error('notify_email') ? ' is-invalid' : '' ?>"><label for="s-notify">Email alerts to <span class="hint">(optional)</span></label><input id="s-notify" name="notify_email" type="text" value="<?= $v('notify_email') ?>" placeholder="<?= e($ctx['customer']['email'] ?? 'you@company.co.uk') ?>"><?= error_for('notify_email') ?><p class="muted small mb-0">Separate several addresses with commas. Empty means your account email.</p></div>
    <?php if ($ctx['layout'] === 'admin'): ?>
      <div class="field<?= has_error('number') ? ' is-invalid' : '' ?>"><label for="s-number">Our <?= $isChat ? 'WhatsApp' : 'phone' ?> number</label><input id="s-number" name="number" type="tel" value="<?= $v('number') ?>" placeholder="+44 20 7946 0000"><?= error_for('number') ?></div>
    <?php endif; ?>
  </div>
  <?php if (!$isChat): ?><label class="check mt-1"><input type="checkbox" name="record_calls" value="1"<?= (int) $line['record_calls'] ? ' checked' : '' ?>> Record calls (callers hear "This call may be recorded"). Recordings are kept in Twilio.</label><?php endif; ?>
  <label class="check mt-1"><input type="checkbox" name="active" value="1"<?= (int) $line['active'] ? ' checked' : '' ?>> <?= e($name) ?> is on<?= $isChat ? ' and replies to new messages' : ' and answers calls' ?></label>
  <button class="btn btn-primary mt-2" type="submit">Save settings</button>
</form>

<section class="glass admin-card mt-1" id="try">
  <div class="card-head"><h2>Test <?= e($name) ?> by typing</h2>
    <?php if ($testMsgs): ?><form method="post" action="<?= e($base) ?>/try"><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button class="btn btn-ghost btn-sm" type="submit">Start again</button></form><?php endif; ?></div>
  <p class="muted small">Type what a <?= $isChat ? 'customer might send' : ($ctx['calls'] ? 'caller might say when they ring your line' : 'caller might say') ?>. <?= $isChat ? '' : 'On a real call ' . e($name) . ' speaks these replies out loud. ' ?>Save your settings first so the test uses them. Tests do not count towards your monthly allowance.</p>
  <?php if (!$aiReady): ?><p class="field-error">The AI is not switched on yet.</p><?php endif; ?>
  <?php if ($testMsgs): ?>
    <ol class="chat-log">
      <?php foreach ($testMsgs as $m): ?>
        <?php if ($m['role'] === 'note'): ?><li class="chat-note"><?= e($m['body']) ?></li>
        <?php else: ?><li class="chat-msg <?= $m['role'] === 'in' ? 'them' : 'us' ?>"><span class="who"><?= $m['role'] === 'in' ? 'You' : e($name) ?></span><p><?= nl2br(e($m['body'])) ?></p></li><?php endif; ?>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <form method="post" action="<?= e($base) ?>/try" class="try-form" data-busy="<?= e($name) ?> is thinking…">
    <?= csrf_field() ?>
    <input name="message" type="text" maxlength="600" aria-label="Your test message" placeholder="<?= $isChat ? 'Hi, how much is a tax return?' : 'Hi, I\'d like to book a meeting about my VAT' ?>" required>
    <button class="btn btn-primary" type="submit">Send</button>
  </form>
</section>
