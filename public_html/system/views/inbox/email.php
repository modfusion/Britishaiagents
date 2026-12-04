<?php
use App\Services\InboxEngine;
$to = $email['reply_to'] ?: $email['from_email'];
$isDone = in_array($email['status'], ['replied', 'auto_sent', 'done'], true);
?>
<header class="admin-head">
  <div>
    <p class="crumbs mb-0"><a href="<?= e($base) ?>/mailboxes/<?= (int) $mb['id'] ?>"><?= e($mb['label']) ?></a></p>
    <h1><?= e($email['subject'] ?: '(no subject)') ?></h1>
    <p class="muted small mb-0">From <?= e($email['from_name'] ? $email['from_name'] . ' <' . $email['from_email'] . '>' : $email['from_email']) ?>, <?= e(uk_date($email['received_at'], true)) ?></p>
    <p class="small mb-0 mt-1">
      <?php if ($email['priority'] === 'urgent'): ?><span class="pill s-new">Urgent</span><?php endif; ?>
      <?php if ($email['category']): ?><span class="pill"><?= e(InboxEngine::CATEGORIES[$email['category']] ?? $email['category']) ?></span><?php endif; ?>
      <?php foreach (array_filter(explode(',', (string) ($email['labels'] ?? ''))) as $ln): ?><span class="pill s-proposal"><?= e($ln) ?></span><?php endforeach; ?>
      <span class="pill<?= $isDone ? ' s-won' : '' ?>"><?= e($email['status'] === 'auto_sent' ? 'Answered by ' . $agent['name'] : (InboxEngine::STATUSES[$email['status']] ?? $email['status'])) ?></span>
    </p>
  </div>
</header>

<?php if ($email['summary']): ?><div class="glass admin-card"><p class="mb-0"><b><?= e($agent['name']) ?>'s summary:</b> <?= e($email['summary']) ?></p></div><?php endif; ?>
<?php if ($email['error']): ?><p class="field-error"><?= e($email['error']) ?></p><?php endif; ?>

<div class="mail-view mt-1">
  <section class="glass admin-card">
    <h2>Their email</h2>
    <div class="mail-body"><?= nl2br(e($email['body'] ?: '(no text)')) ?></div>
  </section>

  <section class="glass admin-card">
    <h2><?= $email['status'] === 'replied' || $email['status'] === 'auto_sent' ? 'Reply sent' : 'Your reply' ?></h2>
    <form method="post" action="<?= e($base) ?>/emails/<?= (int) $email['id'] ?>" data-busy="Working on it.">
      <?= csrf_field() ?>
      <p class="muted small">To <?= e($to) ?><?= $email['confidence'] !== null && $email['draft_ray'] && !in_array($email['status'], ['replied', 'auto_sent'], true) ? ' · ' . e($agent['name']) . ' is ' . (int) $email['confidence'] . '% sure of this draft' : '' ?></p>
      <?php if (!empty($email['draft_note']) && !in_array($email['status'], ['replied', 'auto_sent'], true)): ?><p class="draft-note"><?= e($email['draft_note']) ?></p><?php endif; ?>
      <div class="field"><label for="draft" class="sr-only">Reply</label>
        <textarea id="draft" name="draft" rows="14"<?= in_array($email['status'], ['replied', 'auto_sent'], true) ? ' readonly' : '' ?>><?= e((string) $email['draft']) ?></textarea></div>
      <?php if (in_array($email['status'], ['replied', 'auto_sent'], true)): ?>
        <p class="muted small">Sent <?= e(uk_date($email['replied_at'], true)) ?>.</p>
      <?php else: ?>
        <div class="btn-row mt-1">
          <button class="btn btn-primary" type="submit" name="action" value="send" data-confirm="Send this reply to <?= e($to) ?>?">Send reply</button>
          <button class="btn btn-ghost" type="submit" name="action" value="save">Save draft</button>
          <?php if (!empty($mb['drafts_folder'])): ?><button class="btn btn-ghost" type="submit" name="action" value="drafts">Put in my mail app's Drafts</button><?php endif; ?>
          <?php if ($email['status'] === 'done'): ?>
            <button class="btn btn-ghost" type="submit" name="action" value="reopen">Move back to review</button>
          <?php else: ?>
            <button class="btn btn-ghost" type="submit" name="action" value="done">No reply needed</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </form>
    <?php if (!in_array($email['status'], ['replied', 'auto_sent'], true)): ?>
      <form class="mt-2" method="post" action="<?= e($base) ?>/emails/<?= (int) $email['id'] ?>/redraft" data-busy="<?= e($agent['name']) ?> is rewriting the reply.">
        <?= csrf_field() ?>
        <div class="gen-row ask-row">
          <?php if (trim((string) $email['draft']) === ''): ?>
            <div class="field"><label for="request">Ask <?= e($agent['name']) ?> to write a reply <span class="hint">(optional: what to say)</span></label><input id="request" name="request" type="text" maxlength="300" placeholder="For example: thank them and say we will reply properly on Monday"></div>
            <button class="btn btn-primary" type="submit"<?= $aiReady ? '' : ' disabled' ?>>Write a reply</button>
          <?php else: ?>
            <div class="field"><label for="request">Ask <?= e($agent['name']) ?> to rewrite it</label><input id="request" name="request" type="text" maxlength="300" placeholder="For example: shorter, offer a call on Thursday, say no politely"></div>
            <button class="btn btn-ghost" type="submit"<?= $aiReady ? '' : ' disabled' ?>>Rewrite</button>
          <?php endif; ?>
        </div>
      </form>
    <?php endif; ?>
  </section>
</div>
