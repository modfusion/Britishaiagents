<?php
use App\Services\AssistantEngine;
$old = App\Core\Session::getFlash('old', []);
$isAdmin = $ctx['layout'] === 'admin';
$left = max(0, (int) $ctx['limits']['messages_per_month'] - (int) $used);
?>
<header class="admin-head">
  <div><h1><?= e(agent_title($agent['name'], $agent['role'])) ?></h1>
  <p class="muted"><?= e($agent['line'] ?? '') ?><?= $isAdmin ? '' : ' ' . number_format($left) . ' messages left this month.' ?></p></div>
  <?php if ($chat): ?><a class="btn btn-ghost btn-sm" href="<?= e($base) ?>">New conversation</a><?php endif; ?>
</header>
<?php if (!$aiReady): ?><p class="field-error"><?= $isAdmin ? 'Add a Claude API key in Integrations first.' : 'This agent is not switched on yet. We have been notified.' ?></p><?php endif; ?>

<div class="assist-grid">
  <section class="glass admin-card assist-chat" aria-label="Conversation">
    <?php if ($chat): ?>
      <div class="card-head"><h2><?= e($chat['title']) ?></h2>
        <form method="post" action="<?= e($base) ?>/chats/<?= (int) $chat['id'] ?>/delete" data-confirm="Delete this conversation?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form></div>
      <ol class="chat-log assist-log">
        <?php foreach ($messages as $i => $m): ?>
          <li class="chat-msg chat-<?= $m['role'] === 'user' ? 'user' : 'agent' ?>"<?= $i === count($messages) - 1 ? ' id="latest"' : '' ?>>
            <span class="chat-who"><?= $m['role'] === 'user' ? 'You' : e($agent['name']) ?></span>
            <div class="chat-text"><?= nl2br(e($m['content'])) ?></div>
            <?php if ($m['role'] !== 'user'): ?><button class="btn btn-ghost btn-sm mt-1" type="button" data-copy="msg<?= (int) $m['id'] ?>">Copy</button><textarea id="msg<?= (int) $m['id'] ?>" class="visually-hidden" tabindex="-1" aria-hidden="true"><?= e($m['content']) ?></textarea><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php else: ?>
      <h2>Ask <?= e($agent['name']) ?></h2>
      <p class="muted small">Start a conversation. <?= e($agent['name']) ?> remembers everything said in it.</p>
    <?php endif; ?>
    <form class="chat-form" method="post" action="<?= e($base) ?>/chats<?= $chat ? '/' . (int) $chat['id'] : '' ?>" data-busy="<?= e($agent['name']) ?> is writing.">
      <?= csrf_field() ?>
      <label for="chat-msg" class="visually-hidden">Message</label>
      <textarea id="chat-msg" name="message" rows="3" maxlength="8000" required placeholder="Type your message"><?= e($old['message'] ?? '') ?></textarea>
      <button class="btn btn-primary" type="submit"<?= $aiReady && ($isAdmin || $left > 0) ? '' : ' disabled' ?>>Send</button>
    </form>
  </section>

  <aside class="stack">
    <section class="glass admin-card">
      <h2>Conversations</h2>
      <?php if (!$chats): ?><p class="muted small mb-0">None yet.</p><?php else: ?>
        <ul class="mini-list"><?php foreach ($chats as $c): ?><li><a class="link<?= $chat && (int) $chat['id'] === (int) $c['id'] ? ' is-current' : '' ?>" href="<?= e($base) ?>/chats/<?= (int) $c['id'] ?>"><?= e($c['title']) ?></a><br><span class="muted small"><?= e(uk_date($c['updated_at'], true)) ?></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
    <section class="glass admin-card" id="tasks">
      <h2>Scheduled tasks</h2>
      <p class="muted small"><?= e($agent['name']) ?> does these on a schedule and emails you the result. For monthly tasks, the day is the date.</p>
      <?php foreach ($tasks as $t): ?>
        <div class="task" id="task-<?= (int) $t['id'] ?>">
          <p class="mb-0"><b><?= e($t['title']) ?></b> <span class="pill<?= (int) $t['active'] ? ' s-won' : '' ?>"><?= (int) $t['active'] ? 'On' : 'Paused' ?></span></p>
          <p class="muted small mb-0"><?= e(AssistantEngine::CADENCES[$t['cadence']] ?? $t['cadence']) ?><?= (int) $t['active'] ? ', next ' . e(uk_date($t['next_at'], true)) : '' ?></p>
          <?php if ($t['error']): ?><p class="field-error small mb-0"><?= e($t['error']) ?></p><?php endif; ?>
          <?php if ($t['last_result']): ?><details class="advanced"><summary class="small">Last result, <?= e(uk_date($t['last_at'], true)) ?></summary><div class="small mt-1"><?= nl2br(e($t['last_result'])) ?></div></details><?php endif; ?>
          <form class="btn-row mt-1" method="post" action="<?= e($base) ?>/tasks/<?= (int) $t['id'] ?>" data-busy="Working on it."><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" name="action" value="run">Run now</button>
            <button class="btn btn-ghost btn-sm" name="action" value="<?= (int) $t['active'] ? 'pause' : 'resume' ?>"><?= (int) $t['active'] ? 'Pause' : 'Resume' ?></button>
            <button class="btn btn-ghost btn-sm" name="action" value="delete" data-confirm="Delete this task?">Delete</button>
          </form>
        </div>
      <?php endforeach; ?>
      <details class="advanced mt-1"<?= $tasks ? '' : ' open' ?>>
        <summary class="small">Add a scheduled task</summary>
        <form class="mt-1" method="post" action="<?= e($base) ?>/tasks"><?= csrf_field() ?>
          <div class="field"><label for="t-title">Name</label><input id="t-title" name="title" type="text" maxlength="190" value="<?= e($old['title'] ?? '') ?>" placeholder="For example: Monday tax deadlines"></div>
          <div class="field mt-1"><label for="t-prompt">What should <?= e($agent['name']) ?> do?</label><textarea id="t-prompt" name="prompt" rows="3" placeholder="For example: list the UK tax and Companies House deadlines in the next 14 days, with one line on who each affects."><?= e($old['prompt'] ?? '') ?></textarea></div>
          <div class="form-grid mt-1">
            <div class="field"><label for="t-cad">How often</label><select id="t-cad" name="cadence"><?php foreach (AssistantEngine::CADENCES as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === 'weekly' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="t-day">Day <span class="hint">(1 = Mon)</span></label><input id="t-day" name="day" type="number" min="1" max="28" value="1"></div>
            <div class="field"><label for="t-hour">Time</label><select id="t-hour" name="hour"><?php for ($h = 6; $h <= 20; $h++): ?><option value="<?= $h ?>"<?= $h === 8 ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?></select></div>
          </div>
          <button class="btn btn-primary btn-sm mt-1" type="submit">Schedule task</button>
        </form>
      </details>
    </section>
  </aside>
</div>
