<?php
use App\Services\Comms;
$isChat = $conv['channel'] === 'whatsapp';
$fileUrl = fn(array $f) => $base . '/files/' . (int) $conv['id'] . '/' . e(pathinfo($f['file'], PATHINFO_FILENAME)) . '?ext=' . e(pathinfo($f['file'], PATHINFO_EXTENSION));
?>
<header class="admin-head">
  <div>
    <p class="crumbs mb-0"><a href="<?= e($base) ?>"><?= $isChat ? 'Conversations' : 'Calls' ?></a></p>
    <h1><?= e($conv['contact_name'] ?: $conv['contact']) ?></h1>
    <p class="muted small mb-0"><?= e($conv['contact']) ?> ·
      <?= $isChat ? 'WhatsApp' : ($conv['direction'] === 'out' ? 'Call made by ' . e($agent['name']) : 'Call answered by ' . e($agent['name'])) ?>,
      <?= e(uk_date($conv['created_at'], true)) ?><?= !$isChat && $conv['duration'] ? ', ' . gmdate('i:s', (int) $conv['duration']) . ' long' : '' ?>
    </p>
  </div>
  <div class="btn-row">
    <?php if ($conv['status'] === 'handover'): ?><span class="pill s-new">Needs you</span><?php elseif ($conv['outcome']): ?><span class="pill s-contacted"><?= e(Comms::OUTCOMES[$conv['outcome']] ?? $conv['outcome']) ?></span><?php endif; ?>
  </div>
</header>

<?php if ($conv['summary']): ?>
  <section class="glass admin-card mt-1"><h2>Summary</h2><p class="mb-0" style="white-space:pre-wrap"><?= e($conv['summary']) ?></p>
  <?php if ($conv['recording_url']): ?><p class="small mt-1 mb-0"><a class="link" href="<?= e($conv['recording_url']) ?>.mp3" target="_blank" rel="noopener">Listen to the recording</a> (opens Twilio; you may need to sign in)</p><?php endif; ?></section>
<?php endif; ?>

<section class="glass admin-card mt-1">
  <h2><?= $isChat ? 'Messages' : 'Transcript' ?></h2>
  <ol class="chat-log">
    <?php foreach ($msgs as $m): ?>
      <?php if ($m['role'] === 'note'): ?>
        <li class="chat-note"><?= e($m['body']) ?> <time><?= e(uk_date($m['created_at'], true)) ?></time></li>
      <?php else: ?>
        <li class="chat-msg <?= $m['role'] === 'in' ? 'them' : 'us' ?>">
          <span class="who"><?= $m['role'] === 'in' ? e($conv['contact_name'] ?: ($isChat ? 'Customer' : 'Caller')) : ($m['role'] === 'staff' ? e($m['sent_by'] ?: 'Team') : e($agent['name'])) ?> <time><?= e(uk_date($m['created_at'], true)) ?></time></span>
          <?php if (trim((string) $m['body']) !== ''): ?><p><?= nl2br(e($m['body'])) ?></p><?php endif; ?>
          <?php foreach ((array) json_decode((string) $m['media'], true) as $f): ?>
            <?php if (str_starts_with((string) $f['type'], 'image/')): ?><a href="<?= $fileUrl($f) ?>" target="_blank"><img class="chat-img" src="<?= $fileUrl($f) ?>" alt="Photo sent by the customer"></a>
            <?php else: ?><a class="link small" href="<?= $fileUrl($f) ?>">Download file (<?= e(strtoupper(pathinfo($f['file'], PATHINFO_EXTENSION))) ?>, <?= number_format($f['size'] / 1024) ?> KB)</a><?php endif; ?>
          <?php endforeach; ?>
          <?php if ($m['error']): ?><p class="field-error small mb-0">Not delivered: <?= e($m['error']) ?></p><?php endif; ?>
        </li>
      <?php endif; ?>
    <?php endforeach; ?>
  </ol>
</section>

<?php if ($isChat): ?>
  <form class="glass admin-card mt-1" method="post" action="<?= e($base) ?>/conversations/<?= (int) $conv['id'] ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="reply">
    <div class="field"><label for="reply">Reply as your team</label><textarea id="reply" name="message" rows="3" placeholder="Type your reply. WhatsApp allows replies within 24 hours of the customer's last message."></textarea></div>
    <p class="muted small">When you reply, <?= e($agent['name']) ?> stays quiet in this conversation until you hand it back.</p>
    <button class="btn btn-primary" type="submit">Send on WhatsApp</button>
  </form>
<?php endif; ?>

<div class="btn-row mt-1">
  <?php if ($isChat && $conv['status'] !== 'open'): ?>
    <form method="post" action="<?= e($base) ?>/conversations/<?= (int) $conv['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="handback"><button class="btn btn-ghost btn-sm" type="submit">Let <?= e($agent['name']) ?> answer again</button></form>
  <?php endif; ?>
  <?php if ($isChat && $conv['status'] !== 'closed'): ?>
    <form method="post" action="<?= e($base) ?>/conversations/<?= (int) $conv['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="resolve"><button class="btn btn-ghost btn-sm" type="submit">Mark as resolved</button></form>
  <?php endif; ?>
  <form method="post" action="<?= e($base) ?>/conversations/<?= (int) $conv['id'] ?>" data-confirm="Delete this conversation and any files the customer sent?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form>
</div>
