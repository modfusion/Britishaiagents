<?php $byNumber = []; foreach ($lines as $l) { if ($l['number']) { $byNumber[$l['number']][] = $l; } } ?>
<header class="admin-head"><div><h1>Phone numbers</h1><p class="muted">Give each customer's Grace, Max or Brian a number. Customers appear here as soon as they open the agent.</p></div></header>
<?php if (!$twilio): ?><p class="field-error">Connect Twilio first in <a class="link" href="/admin/integrations#twilio">Integrations</a>.</p><?php endif; ?>
<?php if ($error): ?><p class="field-error"><?= e($error) ?></p><?php endif; ?>

<?php if ($numbers): ?>
<section class="glass admin-card">
  <h2>Numbers on your Twilio account</h2>
  <p class="muted small">Buy UK numbers in the Twilio Console (Phone Numbers, Buy a number; UK numbers need an address on file). Then press "Connect" so calls and texts come here.</p>
  <div class="table-wrap"><table class="lead-table"><thead><tr><th>Number</th><th>Given to</th><th>Connected here</th><th></th></tr></thead><tbody>
  <?php foreach ($numbers as $n): $ok = str_starts_with($n['voice_url'], url('/voice/inbound')); ?>
    <tr><td><b><?= e($n['number']) ?></b><br><span class="muted small"><?= e($n['name']) ?></span></td>
      <td class="small"><?= isset($byNumber[$n['number']]) ? e(implode(', ', array_map(fn($l) => $l['agent_name'] . ' for ' . ($l['customer_company'] ?: $l['customer_name'] ?: 'us'), $byNumber[$n['number']]))) : '<span class="muted">Free</span>' ?></td>
      <td><?= $ok ? '<span class="pill s-won">Yes</span>' : '<span class="pill s-new">No</span>' ?></td>
      <td><?php if (!$ok): ?><form method="post" action="/admin/numbers"><?= csrf_field() ?><input type="hidden" name="action" value="point"><input type="hidden" name="number_sid" value="<?= e($n['sid']) ?>"><button class="btn btn-ghost btn-sm" type="submit">Connect</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>

<section class="glass admin-card mt-1">
  <h2>Customers' agents</h2>
  <?php if (!$lines): ?><p class="muted">No one has opened Grace, Max or Brian yet.</p><?php endif; ?>
  <?php foreach ($lines as $l): ?>
    <form class="number-row" method="post" action="/admin/numbers">
      <?= csrf_field() ?><input type="hidden" name="line" value="<?= (int) $l['id'] ?>">
      <div><b><?= e($l['customer_company'] ?: $l['customer_name'] ?: 'British AI Agents (our own)') ?></b><br><span class="muted small"><?= e(agent_title($l['agent_name'], $l['agent_role'])) ?><?= $l['customer_email'] ? ', ' . e($l['customer_email']) : '' ?></span></div>
      <div class="field mb-0"><label class="small" for="n<?= (int) $l['id'] ?>"><?= $l['channel'] === 'whatsapp' ? 'WhatsApp number' : 'Phone number' ?></label>
        <input id="n<?= (int) $l['id'] ?>" name="number" type="tel" value="<?= e($l['number'] ?? '') ?>" placeholder="+44 20 7946 0000" list="twilio-numbers"></div>
      <?php if ($l['channel'] === 'whatsapp'): ?>
        <div class="field mb-0"><label class="small" for="p<?= (int) $l['id'] ?>">Through</label><select id="p<?= (int) $l['id'] ?>" name="provider"><option value="twilio">Twilio</option><option value="meta"<?= $l['provider'] === 'meta' ? ' selected' : '' ?>>Meta (Cloud API)</option></select></div>
        <div class="field mb-0"><label class="small" for="m<?= (int) $l['id'] ?>">Meta phone number ID</label><input id="m<?= (int) $l['id'] ?>" name="meta_phone_id" type="text" value="<?= e($l['meta_phone_id'] ?? '') ?>" placeholder="Only for Meta"></div>
        <div class="field mb-0"><label class="small" for="t<?= (int) $l['id'] ?>">Meta access token</label><input id="t<?= (int) $l['id'] ?>" name="meta_token" type="password" autocomplete="off" placeholder="<?= $l['meta_token'] ? 'Saved. Leave empty to keep' : 'Only for Meta' ?>"></div>
      <?php endif; ?>
      <button class="btn btn-primary btn-sm" type="submit">Save</button>
    </form>
  <?php endforeach; ?>
  <datalist id="twilio-numbers"><?php foreach ($numbers as $n): ?><option value="<?= e($n['number']) ?>"><?php endforeach; ?></datalist>
</section>

<section class="glass admin-card mt-1">
  <h2>Addresses to give Twilio and Meta</h2>
  <p class="small mb-0"><b>Calls</b> (set automatically by "Connect"): <code><?= e(url('/voice/inbound')) ?></code>, status <code><?= e(url('/voice/status')) ?></code></p>
  <p class="small mb-0 mt-1"><b>WhatsApp through Twilio</b> (Twilio Console, Messaging, WhatsApp senders, your sender, "Webhook URL for incoming messages"): <code><?= e(url('/whatsapp/twilio')) ?></code></p>
  <p class="small mb-0 mt-1"><b>WhatsApp through Meta</b> (your Meta app, WhatsApp, Configuration): callback URL <code><?= e(url('/whatsapp/meta')) ?></code>, verify token <code><?= e($verifyToken) ?></code>. Subscribe to "messages". Uses the Meta app secret from Integrations.</p>
</section>
