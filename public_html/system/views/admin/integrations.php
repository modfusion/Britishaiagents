<?php
/** What was typed before a failed test (secrets are never kept), or the saved value. */
$o = function (string $k, string $saved = ''): string {
    $old = App\Core\Session::getFlash('old', []);
    return (string) ($old[$k] ?? $saved);
};
$pill = function (string $section, bool $configured) use ($tests): string {
    $t = $tests[$section] ?? null;
    if (!$configured) {
        return '<span class="pill s-lost">Not set</span>';
    }
    if ($t === null) {
        return '<span class="pill s-proposal">Saved, not tested</span>';
    }
    return $t['ok'] ? '<span class="pill s-won">Working</span>' : '<span class="pill s-new">Test failed</span>';
};
$last = function (string $section) use ($tests): string {
    $t = $tests[$section] ?? null;
    if ($t === null) {
        return '';
    }
    return '<p class="muted small mt-1 mb-0">Last test ' . e(uk_date($t['at'], true)) . ': ' . ($t['ok'] ? 'passed. ' : '<span class="field-error">failed.</span> ') . e($t['msg']) . '</p>';
};
$buttons = function (string $section, bool $testable = true): string {
    return '<div class="btn-row mt-1"><button class="btn btn-primary btn-sm" type="submit">Save</button>'
        . ($testable ? '<button class="btn btn-ghost btn-sm" type="submit" formaction="/admin/integrations/' . e($section) . '/test">Test</button>' : '')
        . '</div>';
};
$secret = function (string $name, string $label, string $mask, string $noun = 'key'): string {
    return '<div class="field"><label for="' . e($name) . '">' . e($label) . ($mask !== '' ? ' <span class="hint">(saved: ' . e($mask) . ')</span>' : '') . '</label>'
        . '<input id="' . e($name) . '" name="' . e($name) . '" type="password" autocomplete="off" placeholder="' . ($mask !== '' ? 'Leave empty to keep the saved ' . e($noun) : 'Paste the ' . e($noun)) . '"></div>';
};
$open = fn(string $section) => '<form class="glass admin-card mb-2" id="' . e($section) . '" method="post" action="/admin/integrations/' . e($section) . '" novalidate data-busy="One moment…">' . csrf_field();
$curProvider = $o('ai_provider', $ai['provider']);
?>
<header class="admin-head"><div><h1>Integrations</h1><p class="muted">Keys for the services your agents use. Keys are stored encrypted. Each section saves on its own.</p></div></header>
<p class="muted small"><strong>Save</strong> stores that section only. <strong>Test</strong> checks the details in the form (an empty secret means the saved one). If the test passes they are saved; if it fails nothing changes, so a mistyped key never replaces a working one.</p>
<nav class="tabs mb-2" aria-label="Sections">
  <a href="#ai">AI model</a><a href="#usage">AI usage and credits</a><a href="#companies-house">Companies House</a><a href="#britishcrm">BritishCRM</a><a href="#mail-signin">Email sign-in</a><a href="#twilio">Twilio</a><a href="#meta">Facebook and Instagram</a><a href="#linkedin">LinkedIn</a><a href="#x">X</a><a href="#tiktok">TikTok</a><a href="#cron">Scheduled task</a>
</nav>

<?= $open('ai') ?>
  <div class="card-head"><h2>AI model</h2><?= $pill('ai', $ai['ok']) ?></div>
  <p class="muted small">Powers content writing and lead research. Use a paid API account: paid tiers do not use your prompts to train models, which matters for customer data.</p>
  <div class="form-grid">
    <div class="field"><label for="ai_provider">Provider</label>
      <select id="ai_provider" name="ai_provider" data-ai-provider><?php foreach (App\Services\AI::PROVIDERS as $k => $p): ?><option value="<?= e($k) ?>"<?= $curProvider === $k ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Quick choice</label>
      <button class="btn btn-ghost" type="button" data-ai-free>Use free Gemini models (for testing)</button>
      <p class="muted small mb-0">Picks Gemini 3.8 Flash for writing and Gemini 3.5 Flash-Lite for research. Free within Google's limits; Google may use free-tier prompts to improve its products, so switch to a paid model before real customer data.</p></div>
    <?php foreach (['ai_model' => ['Main model', 'writing posts, replies, chat, calls', $ai['model']], 'ai_model_fast' => ['Fast model', 'research, calls and WhatsApp: cheaper', $ai['fast']]] as $f => [$label, $hint, $cur]):
      $cur = $o($f) === '__other' ? $o($f . '_other') : $o($f, $cur); ?>
      <div class="field"><label for="<?= $f ?>"><?= $label ?> <span class="hint">(<?= $hint ?>)</span></label>
        <select id="<?= $f ?>" name="<?= $f ?>" data-ai-model="<?= $f ?>">
          <?php $known = false; foreach (App\Services\AI::PROVIDERS as $pk => $p): foreach ($p['models'] as $mk => $ml): $sel = $cur === $mk && $curProvider === $pk; $known = $known || $sel; ?>
            <option value="<?= e($mk) ?>" data-provider="<?= e($pk) ?>"<?= $sel ? ' selected' : '' ?><?= $curProvider !== $pk ? ' hidden' : '' ?>><?= e($ml) ?></option>
          <?php endforeach; endforeach; ?>
          <option value="__other"<?= !$known ? ' selected' : '' ?>>Other (type the model name)</option>
        </select>
        <input class="mt-1" name="<?= $f ?>_other" type="text" value="<?= !$known ? e($cur) : '' ?>" placeholder="Model name, for example gemini-3.8-flash" data-ai-other="<?= $f ?>"<?= $known ? ' hidden' : '' ?>>
      </div>
    <?php endforeach; ?>
    <div class="field"><label for="ai_daily_budget">Daily limit for Scout's research, in US dollars <span class="hint">(0 = no limit)</span></label><input id="ai_daily_budget" name="ai_daily_budget" type="number" min="0" step="0.5" value="<?= e($o('ai_daily_budget', $ai['budget'])) ?>"><p class="muted small mb-0">A safety net across all customers: when the day's estimated AI spend reaches this, Scout stops researching until tomorrow. Each customer's own allowance is set in AI credits below.</p></div>
    <?php $keyHelp = ['anthropic' => 'console.anthropic.com > API keys', 'gemini' => 'aistudio.google.com/app/apikey (free, no card needed)', 'openai' => 'platform.openai.com > API keys']; ?>
    <?php foreach (App\Services\AI::PROVIDERS as $pk => $p): ?>
      <div class="field" data-ai-key="<?= e($pk) ?>"<?= $curProvider !== $pk ? ' hidden' : '' ?>><label for="ai_key_<?= e($pk) ?>"><?= e($p['name']) ?> API key <?= $ai['masks'][$pk] ? '<span class="hint">(saved: ' . e($ai['masks'][$pk]) . ')</span>' : '' ?></label>
        <input id="ai_key_<?= e($pk) ?>" name="ai_key_<?= e($pk) ?>" type="password" autocomplete="off" placeholder="<?= $ai['masks'][$pk] ? 'Leave empty to keep the saved key' : 'Paste your key' ?>">
        <p class="muted small mb-0">Get it from <?= e($keyHelp[$pk]) ?>.</p></div>
    <?php endforeach; ?>
    <div class="field" data-ai-key="openai"<?= $curProvider !== 'openai' ? ' hidden' : '' ?>><label for="ai_base_url">API address <span class="hint">(OpenAI-compatible only)</span></label><input id="ai_base_url" name="ai_base_url" type="url" value="<?= e($o('ai_base_url', $ai['base'])) ?>"></div>
  </div>
  <p class="muted small mt-1 mb-0">Test sends a one-line request to the main and the fast model.</p>
  <?= $last('ai') ?>
  <?= $buttons('ai') ?>
</form>

<?= $open('usage') ?>
  <div class="card-head"><h2>AI usage and credits</h2><span class="pill s-new">Today about $<?= number_format($usage['today'], 2) ?></span></div>
  <p class="muted small">Estimated from the tokens and web searches each agent used, at the prices below. Your provider's console shows the exact bill. Spend per customer and agent is on <a class="link" href="/admin/credits">AI credits</a>.</p>
  <?php if ($usage['rows']): ?>
  <div class="table-wrap"><table class="lead-table">
    <thead><tr><th>Last 30 days</th><th>Requests</th><th>Web searches</th><th>Tokens read</th><th>Tokens written</th><th>Estimated cost</th></tr></thead>
    <tbody>
      <?php foreach ($usage['rows'] as $r): ?>
        <tr><td><?= e($usage['names'][$r['feature']] ?? ucfirst($r['feature'])) ?></td><td><?= number_format((int) $r['calls']) ?></td><td><?= number_format((int) $r['searches']) ?></td><td><?= number_format((int) $r['input_tokens']) ?></td><td><?= number_format((int) $r['output_tokens']) ?></td><td>$<?= number_format($r['cost'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?><p class="small">No AI usage recorded yet.</p><?php endif; ?>

  <h3 class="mt-2">AI credits for customers</h3>
  <p class="muted small">Every customer's agent has a monthly allowance of AI credits. When it is used up the agent pauses until the 1st of next month (or until you add credits). Customers see their credits on their dashboard and get an email at 80% and 100%.</p>
  <div class="form-grid">
    <div class="field"><label for="ai_credits_per_usd">Credits per US dollar of AI cost</label><input id="ai_credits_per_usd" name="ai_credits_per_usd" type="number" min="1" step="1" value="<?= e($o('ai_credits_per_usd', $credits['per_usd'])) ?>"><p class="muted small mb-0">100 means 1 credit is about 1 cent of AI cost.</p></div>
    <div class="field"><label for="usd_gbp">US dollar to pound rate <span class="hint">(for showing AI costs in pounds)</span></label><input id="usd_gbp" name="usd_gbp" type="text" inputmode="decimal" value="<?= e($o('usd_gbp', App\Core\Settings::get('usd_gbp', '0.76'))) ?>"><p class="muted small mb-0">How many pounds one US dollar buys. Used on the Customers pages.</p></div>
    <div class="field"><label for="ai_credits_default">Default monthly credits per agent <span class="hint">(0 = no limit)</span></label><input id="ai_credits_default" name="ai_credits_default" type="number" min="0" step="1" value="<?= e($o('ai_credits_default', $credits['default'])) ?>"><p class="muted small mb-0">Used when neither the plan nor the customer has its own amount. Set a plan's amount with <code>ai_credits = 2000</code> in its limits.</p></div>
  </div>

  <details class="advanced mt-1"><summary>Prices used for the estimate</summary>
    <div class="form-grid mt-1">
      <div class="field"><label for="ai_rate_haiku">Haiku, $ per million tokens (in, out)</label><input id="ai_rate_haiku" name="ai_rate_haiku" type="text" value="<?= e($o('ai_rate_haiku', $usage['rates']['haiku'])) ?>"></div>
      <div class="field"><label for="ai_rate_sonnet">Sonnet, $ per million tokens (in, out)</label><input id="ai_rate_sonnet" name="ai_rate_sonnet" type="text" value="<?= e($o('ai_rate_sonnet', $usage['rates']['sonnet'])) ?>"></div>
      <div class="field"><label for="ai_rate_opus">Opus, $ per million tokens (in, out)</label><input id="ai_rate_opus" name="ai_rate_opus" type="text" value="<?= e($o('ai_rate_opus', $usage['rates']['opus'])) ?>"></div>
      <div class="field"><label for="ai_rate_search">Each web search, $</label><input id="ai_rate_search" name="ai_rate_search" type="text" value="<?= e($o('ai_rate_search', $usage['rates']['search'])) ?>"></div>
    </div>
    <p class="muted small mb-0">Check current prices on your provider's pricing page and update these if they change.</p>
  </details>
  <?= $buttons('usage', false) ?>
</form>

<?= $open('companies-house') ?>
  <div class="card-head"><h2>Companies House</h2><?= $pill('companies-house', $ch['ok']) ?></div>
  <p class="muted small">Free key for Scout, used for every customer. Register at developer.company-information.service.gov.uk, create an application and a REST API key.</p>
  <?= $secret('ch_api_key', 'API key', $ch['mask']) ?>
  <?= $last('companies-house') ?>
  <?= $buttons('companies-house') ?>
</form>

<?= $open('britishcrm') ?>
  <?php $crm = App\Core\Settings::get('britishcrm_url', 'https://britishcrm.com'); ?>
  <div class="card-head"><h2>BritishCRM</h2><?= $pill('britishcrm', $crm !== '') ?></div>
  <p class="muted small">Scout's daily emails and workspace suggest BritishCRM to customers who have not connected one. Our own Scout connects to our BritishCRM in <a class="link" href="/admin/growth">Our marketing</a>.</p>
  <div class="field"><label for="britishcrm_url">BritishCRM website <span class="hint">(where customers start a free trial)</span></label><input id="britishcrm_url" name="britishcrm_url" type="url" value="<?= e($o('britishcrm_url', $crm)) ?>"></div>
  <p class="muted small mb-0">Test checks the website answers.</p>
  <?= $last('britishcrm') ?>
  <?= $buttons('britishcrm') ?>
</form>

<?= $open('mail-signin') ?>
  <div class="card-head"><h2>Email sign-in (Google and Microsoft)</h2><?= $pill('mail-signin', $mailOAuth['google'] || $mailOAuth['microsoft']) ?></div>
  <p class="muted small">Adds "Sign in with Google" and "Sign in with Microsoft" buttons for Ray, so customers connect Gmail, Google Workspace, Microsoft 365, Outlook and Hotmail without app passwords. Steps are in DEPLOY.md, section 19. Now: <?= $mailOAuth['google'] && $mailOAuth['microsoft'] ? 'both ready' : ($mailOAuth['google'] ? 'Google ready' : ($mailOAuth['microsoft'] ? 'Microsoft ready' : 'neither set')) ?>.</p>
  <div class="form-grid">
    <div class="field"><label for="google_client_id">Google client ID</label><input id="google_client_id" name="google_client_id" type="text" value="<?= e($o('google_client_id', $keys['google_client_id'])) ?>" placeholder="123-abc.apps.googleusercontent.com"></div>
    <?= $secret('google_client_secret', 'Google client secret', $keys['google_mask'], 'client secret') ?>
    <div class="field"><label for="ms_client_id">Microsoft application (client) ID</label><input id="ms_client_id" name="ms_client_id" type="text" value="<?= e($o('ms_client_id', $keys['ms_client_id'])) ?>"></div>
    <?= $secret('ms_client_secret', 'Microsoft client secret', $keys['ms_mask'], 'secret value') ?>
  </div>
  <p class="muted small">Redirect URIs: Google <code><?= e(url('/oauth/mail/google/callback')) ?></code>, Microsoft <code><?= e(url('/oauth/mail/microsoft/callback')) ?></code></p>
  <p class="muted small mb-0">Test checks each client ID and secret you have filled in with Google and Microsoft, without signing anyone in.</p>
  <?= $last('mail-signin') ?>
  <?= $buttons('mail-signin') ?>
</form>

<?= $open('twilio') ?>
  <div class="card-head"><h2>Twilio (phone calls and WhatsApp)</h2><?= $pill('twilio', $keys['twilio_ok']) ?></div>
  <p class="muted small">Powers Grace (answers calls), Max (makes calls) and Brian (WhatsApp). One Twilio account for every customer: you buy numbers there and give them to customers in <a class="link" href="/admin/numbers">Phone numbers</a>. Find these on the Twilio Console home page.</p>
  <div class="form-grid">
    <div class="field"><label for="twilio_sid">Account SID</label><input id="twilio_sid" name="twilio_sid" type="text" value="<?= e($o('twilio_sid', $keys['twilio_sid'])) ?>" placeholder="AC..."></div>
    <?= $secret('twilio_token', 'Auth Token', $keys['twilio_mask'], 'token') ?>
  </div>
  <?= $last('twilio') ?>
  <?= $buttons('twilio') ?>
</form>

<?= $open('setup-contact') ?>
  <div class="card-head"><h2>Done-for-you set-up</h2></div>
  <p class="muted small">Shown to customers who want us to connect their social media pages for them.</p>
  <div class="field"><label for="setup_contact">Team member customers add to their pages</label><input id="setup_contact" name="setup_contact" type="text" maxlength="190" value="<?= e($o('setup_contact', $setupContact)) ?>" placeholder="For example: Nurujjaman Ahmed (search this name on Facebook and LinkedIn)"></div>
  <?= $buttons('setup-contact', false) ?>
</form>

<p class="muted small">Social media sign-in lets you and your customers press "Connect Facebook", "Connect LinkedIn" and so on. Create one app on each platform (steps in DEPLOY.md), paste its keys here, and give the platform the matching return address.</p>

<?= $open('meta') ?>
  <div class="card-head"><h2>Facebook and Instagram (Meta)</h2><?= $pill('meta', $social['facebook']) ?></div>
  <div class="form-grid">
    <div class="field"><label for="meta_app_id">App ID</label><input id="meta_app_id" name="meta_app_id" type="text" value="<?= e($o('meta_app_id', $socialKeys['meta_app_id'])) ?>"></div>
    <div class="field"><label for="meta_config_id">Configuration ID <span class="hint">(Facebook Login for Business)</span></label><input id="meta_config_id" name="meta_config_id" type="text" value="<?= e($o('meta_config_id', $socialKeys['meta_config_id'])) ?>"></div>
    <?= $secret('meta_app_secret', 'App secret', $socialKeys['meta_mask'], 'app secret') ?>
  </div>
  <p class="muted small">Valid OAuth redirect URI: <code><?= e(url('/oauth/meta/callback')) ?></code></p>
  <?= $last('meta') ?>
  <?= $buttons('meta') ?>
</form>

<?= $open('linkedin') ?>
  <div class="card-head"><h2>LinkedIn</h2><?= $pill('linkedin', $social['linkedin']) ?></div>
  <div class="form-grid">
    <div class="field"><label for="linkedin_client_id">Client ID</label><input id="linkedin_client_id" name="linkedin_client_id" type="text" value="<?= e($o('linkedin_client_id', $socialKeys['linkedin_client_id'])) ?>"></div>
    <?= $secret('linkedin_client_secret', 'Client secret', $socialKeys['linkedin_mask'], 'client secret') ?>
    <label class="check full"><input type="checkbox" name="linkedin_org" value="1"<?= $socialKeys['linkedin_org'] ? ' checked' : '' ?>> LinkedIn has approved our app for company pages (Community Management API). Leave off until they do: personal profiles work without it.</label>
  </div>
  <p class="muted small">Authorized redirect URL: <code><?= e(url('/oauth/linkedin/callback')) ?></code></p>
  <?= $last('linkedin') ?>
  <?= $buttons('linkedin') ?>
</form>

<?= $open('x') ?>
  <div class="card-head"><h2>X (Twitter)</h2><?= $pill('x', $social['x']) ?></div>
  <div class="form-grid">
    <div class="field"><label for="x_client_id">OAuth 2.0 Client ID</label><input id="x_client_id" name="x_client_id" type="text" value="<?= e($o('x_client_id', $socialKeys['x_client_id'])) ?>"></div>
    <?= $secret('x_client_secret', 'Client secret', $socialKeys['x_mask'], 'client secret') ?>
  </div>
  <p class="muted small">Callback URI: <code><?= e(url('/oauth/x/callback')) ?></code>. X charges per post on its pay-per-use plan.</p>
  <?= $last('x') ?>
  <?= $buttons('x') ?>
</form>

<?= $open('tiktok') ?>
  <div class="card-head"><h2>TikTok</h2><?= $pill('tiktok', $social['tiktok']) ?></div>
  <p class="muted small">Mark posts each branded picture with its caption as a TikTok photo post. Create the app at developers.tiktok.com with Login Kit and Content Posting API (steps in DEPLOY.md, section 14).</p>
  <div class="form-grid">
    <div class="field"><label for="tiktok_client_key">Client key</label><input id="tiktok_client_key" name="tiktok_client_key" type="text" value="<?= e($o('tiktok_client_key', $socialKeys['tiktok_client_key'])) ?>"></div>
    <?= $secret('tiktok_client_secret', 'Client secret', $socialKeys['tiktok_mask'], 'client secret') ?>
    <div class="field full"><label for="tiktok_mode">How posts reach TikTok</label>
      <?php $tmode = $o('tiktok_mode', $socialKeys['tiktok_mode']); ?>
      <select id="tiktok_mode" name="tiktok_mode">
        <option value="inbox"<?= $tmode !== 'direct' ? ' selected' : '' ?>>Send to TikTok drafts: the customer taps Post in the TikTok app (needs the video.upload scope)</option>
        <option value="direct"<?= $tmode === 'direct' ? ' selected' : '' ?>>Post directly (needs the video.publish scope; until TikTok audits our app, only private accounts can receive posts)</option>
      </select>
      <p class="muted small mb-0">After changing this, customers press Reconnect on TikTok so TikTok grants the matching permission.</p></div>
  </div>
  <p class="muted small">Redirect URI (Login Kit): <code><?= e(url('/oauth/tiktok/callback')) ?></code>. URL prefix to verify for pictures: <code><?= e(url('/media/')) ?></code></p>
  <?= $last('tiktok') ?>
  <?= $buttons('tiktok') ?>
</form>

<section class="glass admin-card" id="cron">
  <h2>Scheduled task (runs the agents)</h2>
  <p class="muted small">This keeps the agents working on their own: it publishes scheduled posts, runs Mark's weekly autopilot, Scout's morning search, Max's call lists and Ray's inbox checks, chasers and morning summaries. In My20i, open Scheduled Tasks (cron jobs) and add one that runs every 10 minutes:</p>
  <pre class="code">curl -fsS <?= e($cronUrl) ?></pre>
  <p class="muted small">Last run: <?= e($cronLast ?: 'never') ?><?= $cronLast && strtotime($cronLast) < time() - 1800 ? ' <span class="field-error">(more than 30 minutes ago: check the scheduled task)</span>' : '' ?></p>
  <div class="btn-row">
    <form method="post" action="/admin/integrations/run-autopilot" data-busy="Running the agents now…"><?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit">Run autopilot now</button></form>
    <form method="post" action="/admin/integrations/cron-key" data-confirm="Create a new address? The old one stops working."><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Create a new address</button></form>
  </div>
</section>
