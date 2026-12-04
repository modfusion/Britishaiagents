<section class="page-head">
  <div class="wrap">
    <h1>What could an agent save you?</h1>
    <p class="lede">Pick a task, tell us how long your team spends on it and what that time costs. The estimate updates as you go.</p>
  </div>
</section>
<section class="section-tight">
  <div class="wrap roi" data-roi>
    <div class="glass form-panel">
      <div class="field range-field">
        <label for="roi-task">Which task?</label>
        <select id="roi-task" data-roi-task>
          <option value="calls" data-share="60" data-cost="299">Answering calls and booking appointments</option>
          <option value="chase" data-share="70" data-cost="249">Chasing clients for documents and replies</option>
          <option value="social" data-share="75" data-cost="249">Writing and posting social media content</option>
          <option value="leads" data-share="65" data-cost="299">Researching and contacting new leads</option>
          <option value="support" data-share="55" data-cost="299">Answering repetitive customer emails</option>
          <option value="books" data-share="50" data-cost="349">Categorising transactions and bookkeeping admin</option>
        </select>
      </div>
      <div class="field range-field">
        <div class="top"><label for="roi-hours">Hours your team spends on it each week</label><output for="roi-hours" data-out="hours">15</output></div>
        <input type="range" id="roi-hours" min="1" max="80" value="15" data-roi-hours>
      </div>
      <div class="field range-field">
        <div class="top"><label for="roi-rate">Cost of that time per hour, including employer costs</label><output for="roi-rate" data-out="rate">£22</output></div>
        <input type="range" id="roi-rate" min="12" max="120" value="22" data-roi-rate>
      </div>
      <div class="field range-field">
        <div class="top"><label for="roi-share">Share of the task an agent could take on</label><output for="roi-share" data-out="share">60%</output></div>
        <input type="range" id="roi-share" min="10" max="90" step="5" value="60" data-roi-share>
        <p class="muted small mt-1">We pre-fill a cautious figure for each task. You can change it.</p>
      </div>
    </div>

    <div>
      <div class="glass roi-result" aria-live="polite">
        <span class="muted">Estimated value of time saved each month</span>
        <p class="roi-big" data-out="value">£0</p>
        <dl class="roi-rows">
          <div><dt>Hours handed to the agent each month</dt><dd data-out="hoursSaved">0</dd></div>
          <div><dt>Typical agent cost for this task</dt><dd data-out="cost">£0</dd></div>
          <div><dt>Estimated net benefit each month</dt><dd data-out="net">£0</dd></div>
        </dl>
        <p class="muted small">This is an estimate based on your inputs and our starting prices, excluding setup fees and VAT. It is not a quote.</p>
        <a class="btn btn-primary" href="/book">Book a free review to check it</a>
      </div>

      <form class="glass form-panel mt-2" id="send" method="post" action="/roi-calculator" novalidate data-roi-form>
        <h2 style="font-size:var(--fs-lg)">Email me this estimate</h2>
        <?php if ($e = App\Core\Session::getFlash('errors')['form'] ?? null): ?><div class="alert alert-error"><?= e($e) ?></div><?php endif; ?>
        <?= csrf_field() ?><?= form_timer() ?>
        <input type="hidden" name="task"><input type="hidden" name="hours"><input type="hidden" name="rate"><input type="hidden" name="share">
        <input type="hidden" name="monthly_value"><input type="hidden" name="agent_cost"><input type="hidden" name="net">
        <div class="form-grid">
          <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="r-name">Name</label><input id="r-name" name="name" type="text" autocomplete="name" value="<?= old('name') ?>"><?= error_for('name') ?></div>
          <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="r-email">Work email</label><input id="r-email" name="email" type="email" autocomplete="email" value="<?= old('email') ?>"><?= error_for('email') ?></div>
          <div class="field full"><label for="r-company">Company <span class="hint">(optional)</span></label><input id="r-company" name="company" type="text" autocomplete="organization" value="<?= old('company') ?>"></div>
          <div class="field full<?= has_error('privacy') ? ' is-invalid' : '' ?>">
            <label class="check"><input type="checkbox" name="privacy" value="1"> I have read the <a href="/privacy" target="_blank">privacy notice</a>.</label><?= error_for('privacy') ?>
            <label class="check mt-1"><input type="checkbox" name="marketing" value="1"> Send me occasional practical tips on using AI agents. Unsubscribe at any time.</label>
          </div>
        </div>
        <div class="form-foot"><button class="btn btn-ghost" type="submit">Email my estimate</button></div>
      </form>
    </div>
  </div>
</section>
