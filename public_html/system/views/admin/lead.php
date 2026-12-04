<?php
use App\Controllers\AdminController;
use App\Controllers\LeadController;
$roi = $lead['roi_data'] ? json_decode($lead['roi_data'], true) : null;
$details = [
    'Email' => '<a class="link" href="mailto:' . e($lead['email']) . '">' . e($lead['email']) . '</a>',
    'Phone' => $lead['phone'] ? '<a class="link" href="tel:' . e(preg_replace('/[^0-9+]/', '', $lead['phone'])) . '">' . e($lead['phone']) . '</a>' : '',
    'Company' => e($lead['company']),
    'Website' => $lead['website'] ? e($lead['website']) : '',
    'Industry' => e($lead['industry']),
    'Team size' => e($lead['team_size']),
    'Agents' => $lead['agents_interest'] ? e(implode(', ', array_map(fn($s) => $agents[$s]['name'] ?? $s, explode(',', $lead['agents_interest'])))) : '',
    'Preferred call' => $lead['preferred_date'] ? e(uk_date($lead['preferred_date']) . ($lead['preferred_time'] ? ', ' . (LeadController::TIMES[$lead['preferred_time']] ?? '') : '')) : '',
    'Marketing emails' => $lead['consent_marketing'] ? 'Yes, opted in' : 'No',
    'Came from' => e($lead['source_page']),
    'Campaign' => e(trim(implode(' / ', array_filter([$lead['utm_source'], $lead['utm_medium'], $lead['utm_campaign']])))),
];
?>
<header class="admin-head">
  <div>
    <p class="crumbs mb-0"><a href="/admin/leads">Leads</a></p>
    <h1><?= e($lead['company'] ?: $lead['name']) ?></h1>
    <p class="muted"><?= e(AdminController::TYPES[$lead['type']] ?? $lead['type']) ?> from <?= e($lead['name']) ?>, received <?= e(uk_date($lead['created_at'], true)) ?></p>
  </div>
  <a class="btn btn-primary" href="mailto:<?= e($lead['email']) ?>?subject=<?= rawurlencode('Your workflow review with British AI Agents') ?>">Email <?= e(explode(' ', $lead['name'])[0]) ?></a>
</header>

<div class="admin-grid">
  <div class="stack">
    <?php if ($lead['message']): ?>
      <section class="glass admin-card"><h2>Their message</h2><p class="message"><?= nl2br(e($lead['message'])) ?></p></section>
    <?php endif; ?>
    <?php if ($roi): ?>
      <section class="glass admin-card"><h2>ROI estimate they created</h2>
        <dl class="details">
          <div><dt>Task</dt><dd><?= e($roi['task'] ?? '') ?></dd></div>
          <div><dt>Hours a week</dt><dd><?= e($roi['hours'] ?? '') ?></dd></div>
          <div><dt>Cost per hour</dt><dd>£<?= e($roi['rate'] ?? '') ?></dd></div>
          <div><dt>Share automated</dt><dd><?= e($roi['share'] ?? '') ?>%</dd></div>
          <div><dt>Monthly value</dt><dd><?= e($roi['monthly_value'] ?? '') ?></dd></div>
          <div><dt>Net benefit</dt><dd><?= e($roi['net'] ?? '') ?></dd></div>
        </dl>
      </section>
    <?php endif; ?>
    <section class="glass admin-card">
      <h2>Notes and activity</h2>
      <form method="post" action="/admin/leads/<?= (int) $lead['id'] ?>/notes" class="note-form">
        <?= csrf_field() ?>
        <div class="field<?= has_error('body') ? ' is-invalid' : '' ?>"><label class="visually-hidden" for="body">New note</label><textarea id="body" name="body" placeholder="Add a note, for example: called, left voicemail, follow up Thursday."></textarea><?= error_for('body') ?></div>
        <button class="btn btn-ghost btn-sm mt-1" type="submit">Add note</button>
      </form>
      <?php if ($notes): ?>
        <ol class="notes">
          <?php foreach ($notes as $n): ?>
            <li><p><?= nl2br(e($n['body'])) ?></p><span><?= e($n['author'] ?: 'System') ?>, <?= e(uk_date($n['created_at'], true)) ?></span></li>
          <?php endforeach; ?>
        </ol>
      <?php else: ?><p class="muted small mt-1">No notes yet.</p><?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="glass admin-card">
      <h2>Status</h2>
      <form method="post" action="/admin/leads/<?= (int) $lead['id'] ?>/status" class="status-form">
        <?= csrf_field() ?>
        <label class="visually-hidden" for="lead-status">Status</label>
        <select id="lead-status" name="status">
          <?php foreach (AdminController::STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $lead['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" type="submit">Update status</button>
      </form>
    </section>
    <section class="glass admin-card">
      <h2>Details</h2>
      <dl class="details">
        <?php foreach ($details as $k => $v): if ($v === '' || $v === null) continue; ?>
          <div><dt><?= e($k) ?></dt><dd><?= $v ?></dd></div>
        <?php endforeach; ?>
      </dl>
    </section>
    <section class="glass admin-card">
      <h2>Delete lead</h2>
      <p class="muted small">Use this when someone asks for their data to be erased. This cannot be undone.</p>
      <form method="post" action="/admin/leads/<?= (int) $lead['id'] ?>/delete" data-confirm="Delete this lead and all its notes permanently?">
        <?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Delete permanently</button>
      </form>
    </section>
  </div>
</div>
