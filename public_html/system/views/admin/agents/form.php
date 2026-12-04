<?php
use App\Services\Catalog;
$old = App\Core\Session::getFlash('old', []);
$v = function (string $k, string $def = '') use ($old, $agent) {
    if (isset($old[$k])) return e($old[$k]);
    if (!$agent) return e($def);
    $val = $agent[$k] ?? '';
    if ($k === 'day') return e(implode("\n", array_map(fn($d) => $d[0] . ' | ' . $d[1], $val)));
    if (is_array($val)) return e(implode("\n", $val));
    return e($val);
};
$kind = $old['kind'] ?? ($agent['kind'] ?? 'social_media');
?>
<header class="admin-head">
  <div><p class="crumbs mb-0"><a href="/admin/agents">Agents</a></p><h1><?= $agent ? e($agent['name']) : 'New agent' ?></h1>
  <?php if ($agent): ?><p class="muted"><a class="link" href="/agents/<?= e($agent['slug']) ?>" target="_blank">View on website</a><?= in_array($agent['kind'], App\Services\Catalog::SELF_SERVE, true) ? ' &nbsp; <a class="link" href="/admin/marketing/' . e($agent['slug']) . '">Use it ourselves</a>' : '' ?></p><?php endif; ?></div>
</header>

<?php if ($agent): ?>
<section class="glass admin-card mb-2">
  <div class="card-head"><h2>Plans</h2><a class="btn btn-primary btn-sm" href="/admin/agents/<?= (int) $agent['id'] ?>/plans/new">Add a plan</a></div>
  <?php if (!$plans): ?><p class="muted small mb-0">No plans yet. Add one to sell <?= e($agent['name']) ?> online with a subscription.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="lead-table">
      <thead><tr><th>Plan</th><th>Monthly</th><th>Yearly</th><th>Setup</th><th>Stripe</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($plans as $p): ?>
        <tr>
          <td><a class="lead-link" href="/admin/agents/<?= (int) $agent['id'] ?>/plans/<?= (int) $p['id'] ?>"><strong><?= e($p['name']) ?></strong><span><?= $p['status'] === 'archived' ? 'Archived' : e($p['description']) ?></span></a></td>
          <td class="small"><?= $p['price_monthly'] ? pounds((int) $p['price_monthly']) : '<span class="muted">None</span>' ?></td>
          <td class="small"><?= $p['price_yearly'] ? pounds((int) $p['price_yearly']) : '<span class="muted">None</span>' ?></td>
          <td class="small"><?= $p['setup_fee'] ? pounds((int) $p['setup_fee']) : '<span class="muted">None</span>' ?></td>
          <td class="small"><?php if ($p['sync_error']): ?><span class="field-error"><?= e($p['sync_error']) ?></span>
            <?php elseif ($p['synced_at']): ?><span class="pill s-won">Synced <?= e($p['stripe_mode']) ?></span>
            <?php else: ?><span class="pill s-lost">Not synced</span><?php endif; ?></td>
          <td class="right"><form method="post" action="/admin/agents/<?= (int) $agent['id'] ?>/plans/<?= (int) $p['id'] ?>/sync"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Sync now</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<form class="glass admin-card" method="post" action="/admin/agents/<?= $agent ? (int) $agent['id'] : 'new' ?>" novalidate>
  <?= csrf_field() ?>
  <h2>Profile</h2>
  <div class="form-grid">
    <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Name</label><input id="name" name="name" type="text" placeholder="For example, Mark" value="<?= $v('name') ?>"><?= error_for('name') ?></div>
    <div class="field<?= has_error('role') ? ' is-invalid' : '' ?>"><label for="role">Job title</label><input id="role" name="role" type="text" placeholder="For example, Social Media Manager" value="<?= $v('role') ?>"><?= error_for('role') ?></div>
    <div class="field<?= has_error('slug') ? ' is-invalid' : '' ?>"><label for="slug">Web address</label><input id="slug" name="slug" type="text" placeholder="mark" value="<?= $v('slug') ?>"><?= error_for('slug') ?><p class="muted small" style="margin:.35rem 0 0">britishaiagents.com/agents/<b>this-part</b></p></div>
    <div class="field<?= has_error('kind') ? ' is-invalid' : '' ?>"><label for="kind">Powered by</label>
      <select id="kind" name="kind"><?php foreach (Catalog::KINDS as $k => $l): ?><option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= error_for('kind') ?>
    </div>
    <div class="field"><label for="hue">Badge colour</label><select id="hue" name="hue"><option value="violet"<?= ($old['hue'] ?? $agent['hue'] ?? '') !== 'red' ? ' selected' : '' ?>>Violet</option><option value="red"<?= ($old['hue'] ?? $agent['hue'] ?? '') === 'red' ? ' selected' : '' ?>>Red</option></select></div>
    <div class="field"><label for="sort">Order on the website</label><input id="sort" name="sort" type="number" value="<?= $v('sort', '100') ?>"></div>
    <div class="field full<?= has_error('line') ? ' is-invalid' : '' ?>"><label for="line">One-line description</label><input id="line" name="line" type="text" value="<?= $v('line') ?>"><?= error_for('line') ?></div>
    <div class="field full"><label for="summary">Summary paragraph</label><textarea id="summary" name="summary" rows="3"><?= $v('summary') ?></textarea></div>
    <div class="field"><label for="handles">What it handles <span class="hint">(one per line)</span></label><textarea id="handles" name="handles" rows="6"><?= $v('handles') ?></textarea></div>
    <div class="field"><label for="connects">Connects to <span class="hint">(one per line)</span></label><textarea id="connects" name="connects" rows="6"><?= $v('connects') ?></textarea></div>
    <div class="field full"><label for="approval">Where the customer stays in charge</label><textarea id="approval" name="approval" rows="2"><?= $v('approval') ?></textarea></div>
    <div class="field full"><label for="day">A typical day <span class="hint">(one per line: time | what happens)</span></label><textarea id="day" name="day" rows="5" placeholder="08:30 | Sends you the drafts to approve"><?= $v('day') ?></textarea></div>
  </div>
  <?php
  $det = $agent ? agent_details($agent) : ['features' => [], 'stats' => [], 'faqs' => [], 'sample' => []];
  $pairs = fn(string $k, array $rows) => e($old[$k] ?? implode("\n", array_map(fn($r) => $r[0] . ($r[1] !== '' ? ' | ' . str_replace(["\r\n", "\n"], '\\n', $r[1]) : ''), $rows)));
  ?>
  <h2 class="mt-2">Agent page on the website</h2>
  <p class="muted small">These fill the agent's page: feature cards, quick facts, a sample of the agent at work and common questions. One per line, with a | between the two parts.</p>
  <div class="form-grid">
    <div class="field full"><label for="d_features">What it does for customers <span class="hint">(Title | description, 4 to 6 lines)</span></label><textarea id="d_features" name="d_features" rows="6" placeholder="Answers every enquiry | Replies within seconds, day or night, using your approved answers."><?= $pairs('d_features', $det['features']) ?></textarea></div>
    <div class="field"><label for="d_stats">Quick facts <span class="hint">(Value | label, up to 4)</span></label><textarea id="d_stats" name="d_stats" rows="4" placeholder="24/7 | always on"><?= $pairs('d_stats', $det['stats']) ?></textarea></div>
    <div class="field"><label for="d_sample">Sample conversation <span class="hint">(Who | what they say)</span></label><textarea id="d_sample" name="d_sample" rows="4" placeholder="Customer | Can I book for Friday?&#10;Max | Yes, I have 10am or 2pm."><?= $pairs('d_sample', $det['sample']) ?></textarea></div>
    <div class="field full"><label for="d_faqs">Questions and answers <span class="hint">(Question | answer)</span></label><textarea id="d_faqs" name="d_faqs" rows="4" placeholder="Do I need to install anything? | No. It works in your browser."><?= $pairs('d_faqs', $det['faqs']) ?></textarea></div>
  </div>
  <h2 class="mt-2">Instructions for the AI</h2>
  <p class="muted small">This is the agent's job description and rules. It is sent with every request, so be specific about tone, what to avoid and the format you want.</p>
  <div class="field"><label class="visually-hidden" for="instructions">Instructions</label><textarea id="instructions" name="instructions" rows="9" placeholder="You are Max, a bookkeeping assistant for UK small businesses. You answer in plain English, keep answers short, and always suggest speaking to an accountant for anything about a specific tax bill."><?= $v('instructions') ?></textarea></div>
  <h2 class="mt-2">Knowledge <span class="hint">(custom agents)</span></h2>
  <p class="muted small">Facts the agent should know and use: your services, prices, policies, FAQs, opening hours, links. Custom agents answer from this first. Up to about 40 pages of text.</p>
  <div class="field"><label class="visually-hidden" for="knowledge">Knowledge</label><textarea id="knowledge" name="knowledge" rows="9" placeholder="Opening hours: Monday to Friday, 9am to 5:30pm.&#10;Self assessment return: from £250 + VAT.&#10;Book a call: https://..."><?= $v('knowledge') ?></textarea></div>
  <h2 class="mt-2">Publishing</h2>
  <label class="check"><input type="radio" name="status" value="published"<?= ($old['status'] ?? $agent['status'] ?? 'draft') === 'published' ? ' checked' : '' ?>> Published: show on the website</label>
  <label class="check mt-1"><input type="radio" name="status" value="draft"<?= ($old['status'] ?? $agent['status'] ?? 'draft') !== 'published' ? ' checked' : '' ?>> Draft: hidden from the website</label>
  <div class="btn-row mt-2"><button class="btn btn-primary" type="submit"><?= $agent ? 'Save agent' : 'Create agent' ?></button></div>
</form>

<?php if ($agent): ?>
<form class="glass admin-card mt-1" method="post" action="/admin/agents/<?= (int) $agent['id'] ?>/delete" data-confirm="Delete <?= e($agent['name']) ?> and its plans? Plans are archived in Stripe.">
  <?= csrf_field() ?><h2>Delete agent</h2><p class="muted small">Only possible when nobody is subscribed. Otherwise set it to draft.</p><button class="btn btn-danger btn-sm" type="submit">Delete agent</button>
</form>
<?php endif; ?>
