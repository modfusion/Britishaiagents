<?php
$picked = array_filter(explode(',', (string) $f['industries']));
$ready = App\Services\LeadFinder::ready($f);
$crmOn = App\Services\LeadFinder::crmConnected($f);
$crmBroken = ($f['crm_status'] ?? '') === 'error';
$internal = $ctx['ownerType'] === 'internal';
$srcOn = App\Services\LeadFinder::sources($f);
$srcShort = ['local' => 'Local business', 'overdue' => 'Overdue filings', 'new' => 'New company'];
?>
<header class="admin-head">
  <div><h1><?= e(agent_title($agent['name'], $agent['role'])) ?></h1>
  <p class="muted"><?= $internal ? 'Our own leads.' : e($ctx['limits']['plan']) . ' plan:' ?> <?= (int) $used ?> of <?= number_format((int) $ctx['limits']['leads_per_month']) ?> leads researched this month.
  <?= (int) $f['active'] ? 'Scout is <b>on</b> and looks every weekday morning.' : 'Scout is <b>paused</b>.' ?></p></div>
  <?php if ($ready): ?>
    <form method="post" action="<?= e($base) ?>/finder/run" data-busy="Scout is checking Companies House and researching the first companies. This takes about a minute."><?= csrf_field() ?><button class="btn btn-primary" type="submit">Find leads now</button></form>
  <?php endif; ?>
</header>

<?php if (!$chOk || !$aiOk): ?>
  <p class="alert alert-error"><?= $internal ? 'Add ' . (!$chOk ? 'a Companies House key' : '') . (!$chOk && !$aiOk ? ' and ' : '') . (!$aiOk ? 'an AI key' : '') . ' in <a class="link" href="/admin/integrations">Integrations</a>.' : 'Lead finding is being switched on by our team. Your settings are saved and Scout starts as soon as it is ready.' ?></p>
<?php endif; ?>
<?php if ($f['last_error']): ?><p class="alert alert-error">Last run: <?= e($f['last_error']) ?></p><?php endif; ?>

<div class="admin-grid">
  <section>
    <?php if ($ready): ?>
    <nav class="tabs crm-tabs mb-2" aria-label="Leads">
      <?php foreach (['good' => 'Best leads', 'all' => 'All with contacts', 'waiting' => 'Waiting for research', 'nocontact' => 'No contacts yet'] as $k => $label): ?>
        <a href="<?= e($base) ?>?show=<?= $k ?>"<?= $filter === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?><span><?= (int) $counts[$k] ?></span></a>
      <?php endforeach; ?>
      <a href="<?= e($base) ?>/finder/export">Download CSV</a>
    </nav>
    <?php if (!$rows): ?>
      <div class="glass admin-card empty">
        <h2><?= $filter === 'waiting' ? 'Nothing waiting' : ($filter === 'nocontact' ? 'Nothing here' : 'No leads yet') ?></h2>
        <p class="muted small"><?= $filter === 'nocontact' ? 'Companies Scout could not find an email or phone number for appear here. He checks each one again after 3 weeks, and moves it to your leads once he finds a way to reach them.' : 'Scout looks for businesses in your areas every weekday morning, researches each one and emails you the ones you can contact. Click <b>Find leads now</b> to start straight away.' ?></p>
      </div>
    <?php else: ?>
      <ul class="lead-cards">
        <?php foreach ($rows as $r): ?>
          <li class="glass admin-card lead-card">
            <div class="row-between">
              <h2 class="lead-name"><?= e($r['company_name']) ?></h2>
              <?php if ($r['score'] !== null): ?><span class="score-chip s<?= (int) $r['score'] ?>" title="How likely they are to buy from you"><?= (int) $r['score'] ?>/10</span><?php endif; ?>
            </div>
            <p class="muted small mb-0"><span class="pill src-<?= e($r['source']) ?>"><?= e($srcShort[$r['source']] ?? 'Lead') ?></span> <?= e(trim($r['address'] . ' ' . $r['postcode'])) ?> · Registered <?= e(uk_date((string) $r['incorporated_on'])) ?><?= $r['industry'] ? ' · ' . e($r['industry']) : '' ?></p>
            <?php if ($r['trigger_note'] && $r['source'] === 'overdue'): ?><p class="small trigger mb-0"><?= e($r['trigger_note']) ?></p><?php endif; ?>
            <?php if ((int) $r['agent_address']): ?><p class="small muted mb-0">The registered office is a formation agent or virtual office, so post may not reach them.</p><?php endif; ?>
            <?php if (in_array($r['status'], ['unreachable', 'dropped'], true)): ?>
              <p class="small mb-0"><?= $r['status'] === 'dropped' ? 'No email or phone found after three checks.' : 'No email or phone found yet. Scout checks again on ' . e(uk_date((string) $r['recheck_at'])) . '.' ?><?= $r['website'] ? ' <a class="link" href="' . e($r['website']) . '" target="_blank" rel="noopener">Website</a>' : '' ?></p>
            <?php elseif ($r['status'] === 'new'): ?>
              <p class="small mb-0">Waiting for research.</p>
            <?php elseif ($r['status'] === 'failed'): ?>
              <p class="small field-error mb-0">Research did not finish: <?= e((string) $r['error']) ?></p>
            <?php else: ?>
              <?php if ($r['summary']): ?><p class="small"><?= e($r['summary']) ?></p><?php endif; ?>
              <?php if ($r['need']): ?><p class="small"><b>Likely need:</b> <?= e($r['need']) ?></p><?php endif; ?>
              <p class="small lead-contact mb-0">
                <?= $r['contact_name'] ? '<span>' . e($r['contact_name']) . ', ' . e($r['contact_role'] ?: 'Director') . '</span>' : '' ?>
                <?= $r['email'] ? '<a class="link" href="mailto:' . e($r['email']) . '">' . e($r['email']) . '</a>' : '' ?>
                <?= $r['phone'] ? '<span>' . e($r['phone']) . '</span>' : '' ?>
                <?= $r['website'] ? '<a class="link" href="' . e($r['website']) . '" target="_blank" rel="noopener">Website</a>' : '' ?>
                <?= $r['linkedin'] ? '<a class="link" href="' . e($r['linkedin']) . '" target="_blank" rel="noopener">LinkedIn</a>' : '' ?>
                <?= $r['facebook'] ? '<a class="link" href="' . e($r['facebook']) . '" target="_blank" rel="noopener">Facebook</a>' : '' ?>
                <?= $r['instagram'] ? '<a class="link" href="' . e($r['instagram']) . '" target="_blank" rel="noopener">Instagram</a>' : '' ?>
                <?= $r['x_url'] ? '<a class="link" href="' . e($r['x_url']) . '" target="_blank" rel="noopener">X</a>' : '' ?>
                <?php if ($r['contact_name'] && !$r['linkedin']): ?><a class="link muted-link" href="https://www.google.com/search?q=<?= e(rawurlencode('"' . $r['contact_name'] . '" ' . trim((string) preg_replace('/\b(ltd|limited|llp)\b\.?/i', '', $r['company_name'])) . ' site:linkedin.com')) ?>" target="_blank" rel="noopener" title="No LinkedIn page was found on their website. This searches for one.">Search LinkedIn for <?= e(explode(' ', $r['contact_name'])[0]) ?></a><?php endif; ?>
                <a class="link" href="https://find-and-update.company-information.service.gov.uk/company/<?= e($r['company_number']) ?>" target="_blank" rel="noopener">Companies House</a>
              </p>
              <div class="row-between mt-1">
                <span class="small muted">
                  <?php if ($r['pushed_at']): ?>In BritishCRM<?= $r['crm_link'] ? ': <a class="link" href="' . e($r['crm_link']) . '" target="_blank" rel="noopener">open</a>' : '' ?>
                  <?php elseif ($r['push_error']): ?><span class="field-error">Not sent to BritishCRM: <?= e($r['push_error']) ?></span>
                  <?php elseif ($crmOn && (int) $r['score'] < (int) $f['min_score']): ?>Below your score for BritishCRM
                  <?php endif; ?>
                </span>
                <span class="btn-row">
                  <?php if ($crmOn && !$r['pushed_at']): ?><form method="post" action="<?= e($base) ?>/finder/leads/<?= (int) $r['id'] ?>/push"><?= csrf_field() ?><input type="hidden" name="show" value="<?= e($filter) ?>"><button class="btn btn-sm" type="submit">Send to BritishCRM</button></form><?php endif; ?>
                  <form method="post" action="<?= e($base) ?>/finder/leads/<?= (int) $r['id'] ?>/delete"><?= csrf_field() ?><input type="hidden" name="show" value="<?= e($filter) ?>"><button class="btn btn-sm btn-ghost" type="submit">Remove</button></form>
                </span>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php else: ?>
      <div class="glass admin-card">
        <h2>Tell Scout who you are looking for</h2>
        <p class="muted small">Scout finds limited companies and LLPs in your areas (established local businesses, companies with overdue filings, and new companies), researches each one on the web (website, business email, phone, LinkedIn, what they need) and scores how likely they are to buy from you. You get the ones you can contact by email every weekday.</p>
        <ol class="small finder-steps">
          <li>Add the towns or postcodes you cover and what you sell (on the right).</li>
          <li>Click <b>Find leads now</b> to see the first results.</li>
          <li>Connect BritishCRM to keep every lead organised and send first emails.</li>
        </ol>
      </div>
    <?php endif; ?>
  </section>

  <aside class="stack">
    <?= partial('agent-chat', ['notes' => $notes, 'action' => $base . '/finder/chat', 'type' => 'finder', 'agentName' => $agent['name'], 'aiReady' => $aiOk]) ?>
    <form class="glass admin-card" method="post" action="<?= e($base) ?>/finder" novalidate>
      <?= csrf_field() ?>
      <h2>Who to look for</h2>
      <fieldset class="check-row source-list">
        <legend>Where Scout looks</legend>
        <?php foreach ($sourceList as $k => [$label, $hint]): ?>
          <label class="check"><input type="checkbox" name="sources[]" value="<?= e($k) ?>"<?= in_array($k, $srcOn, true) ? ' checked' : '' ?>> <span><b><?= e($label) ?></b><br><span class="muted small"><?= e($hint) ?></span></span></label>
        <?php endforeach; ?>
      </fieldset>
      <div class="field"><label for="areas">Towns, cities or postcode areas</label><input id="areas" name="areas" type="text" value="<?= e((string) $f['areas']) ?>" placeholder="Leeds, Bradford, LS1"><p class="muted small mb-0">Up to 6, separated by commas.</p></div>
      <fieldset class="check-row">
        <legend>Industries <span class="muted small">(leave empty for any)</span></legend>
        <?php foreach ($industries as $k => [$label]): ?>
          <label class="check"><input type="checkbox" name="industries[]" value="<?= e($k) ?>"<?= in_array($k, $picked, true) ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <details class="advanced mt-1"><summary>Exact industry codes (SIC)</summary>
        <div class="field mt-1"><label for="sic_codes">SIC codes</label><input id="sic_codes" name="sic_codes" type="text" value="<?= e((string) $f['sic_codes']) ?>" placeholder="69201, 62020"></div>
      </details>
      <div class="field mt-1"><label for="keywords">Types of business to search for <span class="muted small">(for local businesses)</span></label><input id="keywords" name="keywords" type="text" value="<?= e((string) $f['keywords']) ?>" placeholder="cafés, restaurants, builders, hair salons"><p class="muted small mb-0">Plain words, separated by commas. Empty means the industries ticked above.</p></div>
      <div class="field"><label for="offer">What you sell</label><textarea id="offer" name="offer" rows="3" placeholder="Fixed-fee bookkeeping, VAT and payroll for new small businesses in Leeds."><?= e((string) $f['offer']) ?></textarea><p class="muted small mb-0">Scout scores each company against this.</p></div>
      <div class="field"><label for="ideal">Your ideal customer <span class="muted small">(optional)</span></label><textarea id="ideal" name="ideal" rows="2" placeholder="Hospitality and trades businesses about to hire their first staff."><?= e((string) $f['ideal']) ?></textarea></div>
      <div class="form-grid">
        <div class="field"><label for="daily">Leads a day</label><input id="daily" name="daily" type="number" min="1" max="50" value="<?= (int) $f['daily'] ?>"></div>
        <div class="field"><label for="min_score">Best leads score</label><select id="min_score" name="min_score"><?php for ($i = 1; $i <= 10; $i++): ?><option value="<?= $i ?>"<?= (int) $f['min_score'] === $i ? ' selected' : '' ?>><?= $i ?>/10 or more</option><?php endfor; ?></select></div>
      </div>
      <div class="field"><label for="email_to">Send the daily email to</label><input id="email_to" name="email_to" type="email" value="<?= e((string) ($f['email_to'] ?: $defaultEmail)) ?>"></div>
      <label class="check"><input type="checkbox" name="reachable_only" value="1"<?= (int) ($f['reachable_only'] ?? 1) ? ' checked' : '' ?>> Only send me leads I can contact (an email or phone number)</label>
      <label class="check"><input type="checkbox" name="active" value="1"<?= (int) $f['active'] || !$ready ? ' checked' : '' ?>> Scout is on: look every weekday morning</label>
      <button class="btn btn-primary mt-1" type="submit">Save</button>
    </form>

    <section class="glass admin-card" id="crm">
      <h2>BritishCRM</h2>
      <?php if ($crmOn): ?>
        <p class="small">Connected to <b><?= e((string) $f['crm_company']) ?></b>. Leads scored <?= (int) $f['min_score'] ?>/10 or more go there automatically, with the research attached. <?= (int) $counts['crm'] ?> sent so far.</p>
        <p class="small muted">In BritishCRM, switch on <b>Outreach</b> and AI writes a personal first email with your prices for each lead, for you to approve.</p>
        <p class="btn-row"><a class="btn btn-sm" href="<?= e(rtrim((string) $f['crm_url'], '/')) ?>/leads?source=British+AI+Agents" target="_blank" rel="noopener">Open BritishCRM</a></p>
        <form method="post" action="<?= e($base) ?>/finder/crm/delete" data-confirm="Disconnect BritishCRM? Leads will still arrive here and by email."><?= csrf_field() ?><button class="btn btn-sm btn-ghost" type="submit">Disconnect</button></form>
        <?php if ($internal && $oldCrm > 0): ?>
          <form class="mt-1" method="post" action="<?= e($base) ?>/finder/crm/import" data-confirm="Send <?= (int) $oldCrm ?> contacts from the old built-in CRM to BritishCRM?"><?= csrf_field() ?><button class="btn btn-sm" type="submit">Move <?= (int) $oldCrm ?> contacts from the old CRM</button></form>
        <?php endif; ?>
      <?php else: ?>
        <?php if ($crmBroken): ?><p class="alert alert-error small">The connection stopped working: <?= e((string) $f['crm_error']) ?> Paste a new key below.</p><?php endif; ?>
        <p class="small">Keep every lead organised. Connected, Scout's leads go straight into your BritishCRM pipeline. There, AI writes a personal first email with your prices for each one, ready for you to approve and send from your own mailbox, and replies are tracked for you.</p>
        <p class="small"><a class="link" href="<?= e($crmSignup) ?>" target="_blank" rel="noopener">Try BritishCRM free</a>, or connect the one you have:</p>
        <form method="post" action="<?= e($base) ?>/finder/crm" autocomplete="off" novalidate>
          <?= csrf_field() ?>
          <div class="field"><label for="crm_url">BritishCRM address</label><input id="crm_url" name="crm_url" type="url" value="<?= e((string) ($f['crm_url'] ?: '')) ?>" placeholder="https://britishcrm.com"></div>
          <div class="field"><label for="crm_key">Connection key</label><input id="crm_key" name="crm_key" type="text" placeholder="bcrm_…" spellcheck="false"><p class="muted small mb-0">In BritishCRM: Integrations, then Create connection key.</p></div>
          <button class="btn btn-primary" type="submit">Connect BritishCRM</button>
        </form>
      <?php endif; ?>
    </section>

    <p class="muted small">Scout only looks at limited companies and LLPs, which UK rules (PECR) allow you to email at their business address, as long as you say how to opt out.</p>
  </aside>
</div>
