<?php
/** Talk to an agent. Needs $notes, $action, $type, $agentName, $aiReady. */
use App\Services\AgentChat;
?>
<section class="glass admin-card agent-chat" id="talk" aria-labelledby="talk-h">
  <h2 id="talk-h">Talk to <?= e($agentName) ?></h2>
  <p class="muted small">Tell <?= e($agentName) ?> what to change in plain words, for example "<?= $type === 'mailbox' ? 'label emails from HMRC as Government and mark them urgent' : ($type === 'finder' ? 'look for cafés and gyms in Leeds and Bradford, 10 leads a day' : 'post every day and never mention prices') ?>". You will see exactly what changed, and you can undo it.</p>
  <?php if ($notes): ?>
    <ol class="chat-log">
      <?php foreach ($notes as $n): $c = $n['changes'] ? json_decode($n['changes'], true) : null; ?>
        <li class="chat-msg chat-<?= e($n['role']) ?><?= (int) $n['undone'] ? ' is-undone' : '' ?>">
          <span class="chat-who"><?= $n['role'] === 'user' ? 'You' : e($agentName) ?></span>
          <div class="chat-text"><?= nl2br(e($n['message'])) ?></div>
          <?php if ($c && !empty($c['set'])): ?>
            <div class="chat-changes">
              <span class="small"><b>What I changed</b><?= (int) $n['undone'] ? ' (undone)' : '' ?></span>
              <ul><?php foreach (AgentChat::describe($type, $c['set']) as $line): ?><li class="small"><?= e($line) ?></li><?php endforeach; ?></ul>
              <?php if (!(int) $n['undone'] && $n['before_state']): ?>
                <form method="post" action="<?= e($action) ?>/<?= (int) $n['id'] ?>/undo"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Undo</button></form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <?php if ($c && !empty($c['request'])): ?><p class="small muted mb-0">Passed to the British AI Agents team: <?= e($c['request']) ?></p><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <form class="chat-form" method="post" action="<?= e($action) ?>" data-busy="<?= e($agentName) ?> is thinking.">
    <?= csrf_field() ?>
    <label for="chat-msg" class="visually-hidden">Message to <?= e($agentName) ?></label>
    <textarea id="chat-msg" name="message" rows="2" maxlength="2000" placeholder="Type an instruction or a question" required></textarea>
    <button class="btn btn-primary" type="submit"<?= $aiReady ? '' : ' disabled' ?>>Send</button>
  </form>
</section>
