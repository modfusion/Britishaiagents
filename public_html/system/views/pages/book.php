<?php
use App\Controllers\LeadController;
use App\Core\Session;
$errors = Session::getFlash('errors', []);
$picked = old_array('agents') ?: ($preselect ? [$preselect] : []);
$industryOld = old('industry') ?: e($industries[$preIndustry]['short'] ?? '');
?>
<section class="page-head">
  <div class="wrap split">
    <div class="sticky">
      <h1>Book a free workflow review</h1>
      <p class="lede">A 20-minute video call with our team. No preparation needed and no obligation.</p>
      <h2 class="mt-2" style="font-size:var(--fs-lg)">On the call we will</h2>
      <ul class="ticks mt-1">
        <li>Find the tasks that take your team the most time</li>
        <li>Tell you honestly whether an agent can handle them</li>
        <li>Show you what the agent would do and what you would approve</li>
        <li>Give you a price range if it is a good fit</li>
      </ul>
      <p class="muted small mt-2">We will email you within one working day to confirm a time. Prefer email? Write to <a class="link" href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a>.</p>
    </div>

    <form class="glass form-panel" id="form" method="post" action="/book" novalidate>
      <?php if (isset($errors['form'])): ?><div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
      <?php elseif ($errors): ?><div class="alert alert-error" role="alert">Check the highlighted fields and try again.</div><?php endif; ?>
      <?= csrf_field() ?><?= form_timer() ?>
      <div class="form-grid">
        <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Your name</label><input id="name" name="name" type="text" autocomplete="name" required value="<?= old('name') ?>"><?= error_for('name') ?></div>
        <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="email">Work email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= old('email') ?>"><?= error_for('email') ?></div>
        <div class="field"><label for="phone">Phone <span class="hint">(optional)</span></label><input id="phone" name="phone" type="tel" autocomplete="tel" value="<?= old('phone') ?>"></div>
        <div class="field<?= has_error('company') ? ' is-invalid' : '' ?>"><label for="company">Company</label><input id="company" name="company" type="text" autocomplete="organization" required value="<?= old('company') ?>"><?= error_for('company') ?></div>
        <div class="field"><label for="website">Website <span class="hint">(optional)</span></label><input id="website" name="website" type="text" inputmode="url" placeholder="yourcompany.co.uk" value="<?= old('website') ?>"></div>
        <div class="field"><label for="industry">Industry</label>
          <input id="industry" name="industry" type="text" list="industry-list" placeholder="Accountancy" value="<?= $industryOld ?>">
          <datalist id="industry-list"><?php foreach ($industries as $i): ?><option value="<?= e($i['short']) ?>"><?php endforeach; ?></datalist>
        </div>
        <div class="field<?= has_error('team_size') ? ' is-invalid' : '' ?>"><label for="team_size">Team size</label>
          <select id="team_size" name="team_size">
            <option value="">Choose</option>
            <?php foreach (LeadController::TEAM_SIZES as $s): ?><option value="<?= e($s) ?>"<?= old('team_size') === $s ? ' selected' : '' ?>><?= e($s) ?> <?= $s === '1' ? 'person' : 'people' ?></option><?php endforeach; ?>
          </select><?= error_for('team_size') ?>
        </div>
        <div class="field full">
          <fieldset>
            <legend>Which agents are you interested in? <span class="hint">(optional)</span></legend>
            <div class="agent-picks">
              <?php foreach ($agents as $slug => $a): ?>
                <label><input type="checkbox" name="agents[]" value="<?= e($slug) ?>"<?= in_array($slug, $picked, true) ? ' checked' : '' ?>><span><?= e($a['name']) ?><small><?= e($a['role']) ?></small></span></label>
              <?php endforeach; ?>
            </div>
          </fieldset>
        </div>
        <div class="field full<?= has_error('message') ? ' is-invalid' : '' ?>"><label for="message">What would you like an agent to help with?</label><textarea id="message" name="message" required placeholder="For example: we miss calls during busy season and spend hours chasing clients for records."><?= old('message') ?></textarea><?= error_for('message') ?></div>
        <div class="field<?= has_error('preferred_date') ? ' is-invalid' : '' ?>"><label for="preferred_date">Preferred date <span class="hint">(weekdays)</span></label><input id="preferred_date" name="preferred_date" type="date" value="<?= old('preferred_date') ?>" data-min-tomorrow><?= error_for('preferred_date') ?></div>
        <div class="field<?= has_error('preferred_time') ? ' is-invalid' : '' ?>"><label for="preferred_time">Preferred time <span class="hint">(UK time)</span></label>
          <select id="preferred_time" name="preferred_time">
            <option value="">Any time</option>
            <?php foreach (LeadController::TIMES as $k => $label): ?><option value="<?= e($k) ?>"<?= old('preferred_time') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select><?= error_for('preferred_time') ?>
        </div>
        <div class="field full<?= has_error('privacy') ? ' is-invalid' : '' ?>">
          <label class="check"><input type="checkbox" name="privacy" value="1"<?= old('privacy') ? ' checked' : '' ?>> I have read the <a href="/privacy" target="_blank">privacy notice</a> and agree to be contacted about this request.</label><?= error_for('privacy') ?>
          <label class="check mt-1"><input type="checkbox" name="marketing" value="1"> Send me occasional practical tips on using AI agents. Unsubscribe at any time.</label>
        </div>
      </div>
      <div class="form-foot">
        <p>We use your details only to arrange and prepare for this call.</p>
        <button class="btn btn-primary btn-lg" type="submit">Request my free review</button>
      </div>
    </form>
  </div>
</section>
