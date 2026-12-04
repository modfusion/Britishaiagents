<?php
$old = App\Core\Session::getFlash('old', []);
$labels = ['active' => 'Chasing', 'replied' => 'They replied', 'completed' => 'Finished', 'stopped' => 'Stopped'];
?>
<?= partial('../inbox/_nav', ['mb' => $mb, 'boxes' => $boxes, 'base' => $base, 'section' => 'chasers']) ?>

<form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>/chasers" novalidate>
  <?= csrf_field() ?>
  <h2>Chase people for something</h2>
  <p class="muted small"><?= e($agent['name']) ?> sends a polite reminder from <?= e($mb['email']) ?>, a little firmer each time, and stops as soon as they reply.</p>
  <div class="form-grid">
    <div class="field full"><label for="c-request">What do you need from them?</label><textarea id="c-request" name="request" rows="3" placeholder="For example: their bank statements for April to June so we can finish the VAT return due on 7 August."><?= e($old['request'] ?? '') ?></textarea></div>
    <div class="field full"><label for="c-people">Who to chase <span class="hint">(one per line: Name, email)</span></label><textarea id="c-people" name="people" rows="4" placeholder="Jane Smith, jane@example.co.uk&#10;Tom Patel, tom@example.com"><?= e($old['people'] ?? '') ?></textarea></div>
    <div class="field"><label for="c-cad">Days between reminders</label><input id="c-cad" name="cadence_days" type="number" min="1" max="30" value="4"></div>
    <div class="field"><label for="c-max">Most reminders to send</label><input id="c-max" name="max_reminders" type="number" min="1" max="10" value="4"></div>
    <label class="check full"><input type="checkbox" name="start_now" value="1"> Send the first reminder now. Otherwise it goes tomorrow at 9:30am.</label>
  </div>
  <button class="btn btn-primary mt-1" type="submit">Start chasing</button>
</form>

<?php if ($rows): ?>
  <div class="glass admin-card mt-1 table-wrap">
    <table class="lead-table">
      <thead><tr><th>Person</th><th>For</th><th>Sent</th><th>Next</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr>
          <td><?= e($c['name']) ?><br><span class="muted small"><?= e($c['email']) ?></span></td>
          <td class="small"><?= e(mb_strimwidth($c['request'], 0, 90, '...')) ?><?= $c['error'] ? '<br><span class="field-error">' . e($c['error']) . '</span>' : '' ?></td>
          <td><?= (int) $c['sent_count'] ?> of <?= (int) $c['max_reminders'] ?></td>
          <td class="small"><?= $c['status'] === 'active' ? e(uk_date($c['next_at'], true)) : '' ?></td>
          <td><span class="pill<?= $c['status'] === 'replied' ? ' s-won' : ($c['status'] === 'active' ? ' s-contacted' : '') ?>"><?= e($labels[$c['status']] ?? $c['status']) ?></span></td>
          <td>
            <form method="post" action="<?= e($base) ?>/chasers/<?= (int) $c['id'] ?>" class="btn-row">
              <?= csrf_field() ?>
              <?php if ($c['status'] === 'active'): ?>
                <button class="btn btn-ghost btn-sm" name="action" value="replied">They replied</button>
                <button class="btn btn-ghost btn-sm" name="action" value="stop">Stop</button>
              <?php else: ?>
                <button class="btn btn-ghost btn-sm" name="action" value="resume">Restart</button>
                <button class="btn btn-ghost btn-sm" name="action" value="delete" data-confirm="Delete this chaser?">Delete</button>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
