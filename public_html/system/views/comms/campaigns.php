<?php
$old = App\Core\Session::getFlash('old', []);
$st = ['draft' => ['Ready to start', 's-contacted'], 'running' => ['Calling', 's-won'], 'paused' => ['Paused', 's-new'], 'done' => ['Finished', 's-lost']];
?>
<?= partial('../comms/_nav', compact('ctx', 'base', 'agent', 'line', 'allowance') + ['section' => 'campaigns']) ?>

<?php if ($rows): ?>
  <div class="table-wrap mt-1"><table class="lead-table">
    <thead><tr><th>List</th><th>Status</th><th>Called</th><th>Hours</th><th>Created</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td><a class="link" href="<?= e($base) ?>/campaigns/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
      <td><span class="pill <?= $st[$r['status']][1] ?? '' ?>"><?= e($st[$r['status']][0] ?? $r['status']) ?></span></td>
      <td><?= (int) $r['done'] ?> of <?= (int) $r['total'] ?></td><td><?= e($r['hours_from'] . '–' . $r['hours_to']) ?><?= (int) $r['weekdays_only'] ? ', weekdays' : '' ?></td><td><?= e(uk_date($r['created_at'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
<?php endif; ?>

<form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/campaigns" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <h2>New call list</h2>
  <p class="muted small"><?= e($agent['name']) ?> calls people who expect to hear from you: enquiries asking for a callback, quotes to follow up, renewals and appointment reminders. UK law (PECR) does not allow automated marketing calls to people who have not agreed to them, so this is not for cold calling.</p>
  <div class="form-grid">
    <div class="field full<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="c-name">Name of the list</label><input id="c-name" name="name" type="text" maxlength="150" value="<?= e($old['name'] ?? '') ?>" placeholder="Quote follow-ups, March"><?= error_for('name') ?></div>
    <div class="field full<?= has_error('goal') ? ' is-invalid' : '' ?>"><label for="c-goal">What the calls are for</label><textarea id="c-goal" name="goal" rows="4" placeholder="These people asked for a bookkeeping quote last week. Ask if they had a chance to look at it and if they have any questions. If they are interested, offer a free 15-minute call with Sarah and text them the booking link."><?= e($old['goal'] ?? '') ?></textarea><?= error_for('goal') ?></div>
    <div class="field full<?= has_error('contacts') ? ' is-invalid' : '' ?>"><label for="c-contacts">People to call</label><textarea id="c-contacts" name="contacts" rows="6" placeholder="Jane Smith, 07700 900123, asked about payroll&#10;Tom Brown, 020 7946 0001, quote sent on 3 March"><?= e($old['contacts'] ?? '') ?></textarea><?= error_for('contacts') ?><p class="muted small mb-0">One person per line: name, phone number, then any notes for <?= e($agent['name']) ?>. Or upload a CSV file exported from Excel or your CRM.</p></div>
    <div class="field"><label for="c-csv">CSV file <span class="hint">(optional)</span></label><input id="c-csv" name="csv" type="file" accept=".csv,text/csv"></div>
    <div class="field port-pair<?= has_error('hours_from') ? ' is-invalid' : '' ?>">
      <div><label for="c-from">Call from</label><input id="c-from" name="hours_from" type="time" value="<?= e($old['hours_from'] ?? '09:30') ?>"></div>
      <div><label for="c-to">Until</label><input id="c-to" name="hours_to" type="time" value="<?= e($old['hours_to'] ?? '17:30') ?>"></div>
      <?= error_for('hours_from') ?>
    </div>
    <div class="field"><label for="c-att">Tries per person</label><select id="c-att" name="max_attempts"><option value="1">1</option><option value="2" selected>2 (try again 3 hours later)</option><option value="3">3</option></select></div>
    <label class="check full"><input type="checkbox" name="weekdays_only" value="1" checked> Weekdays only</label>
    <label class="check full<?= has_error('consent') ? ' is-invalid' : '' ?>"><input type="checkbox" name="consent" value="1"<?= !empty($old['consent']) ? ' checked' : '' ?>> I confirm these people are customers or have asked us to contact them, and none of them has asked not to be called.</label>
    <?= error_for('consent') ?>
  </div>
  <button class="btn btn-primary mt-1" type="submit">Create the list</button>
</form>

<section class="glass admin-card mt-1" id="dnc">
  <h2>Do-not-call list</h2>
  <p class="muted small">Numbers here are never called. Anyone who tells <?= e($agent['name']) ?> they do not want calls is added automatically.</p>
  <form method="post" action="<?= e($base) ?>/do-not-call" class="try-form"><?= csrf_field() ?><input name="numbers" type="text" placeholder="Add numbers, separated by commas" aria-label="Numbers to add"><button class="btn btn-ghost" type="submit">Add</button></form>
  <?php if ($optOuts): ?>
    <ul class="mini-list mt-1"><?php foreach ($optOuts as $o): ?>
      <li><span class="row-between"><span><?= e($o['phone']) ?> <span class="muted small">since <?= e(uk_date($o['created_at'])) ?></span></span>
        <form method="post" action="<?= e($base) ?>/do-not-call"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Remove</button></form></span></li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
</section>
