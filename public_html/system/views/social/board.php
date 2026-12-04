<?php
use App\Services\SocialEngine;
$left = max(0, (int) $ctx['limits']['posts_per_month'] - (int) $used);
?>
<header class="admin-head">
  <div>
    <?php if (count($brands) > 1): ?><p class="crumbs mb-0"><a href="<?= e($base) ?>?all=1">All brands</a></p><?php endif; ?>
    <h1><?= e($brand['name']) ?></h1>
    <?php if ((int) $brand['autopilot']): ?><p class="muted small mb-0"><span class="pill s-won">Autopilot on</span> Writes every <?= e(App\Services\Autopilot::DAYS[(int) $brand['autopilot_day']] ?? 'Monday') ?><?= (int) $brand['auto_schedule'] ? ' and schedules automatically' : ' for your approval' ?><?= $brand['last_autopilot_at'] ? '. Last run ' . e(uk_date($brand['last_autopilot_at'], true)) : '' ?>.</p><?php endif; ?>
    <?php if (!empty($brand['autopilot_error'])): ?><p class="field-error small mb-0"><?= e($brand['autopilot_error']) ?></p><?php endif; ?>
    <p class="muted"><?= e($agent['name']) ?> <?= (int) $brand['autopilot'] && (int) $brand['auto_schedule'] ? 'writes and schedules; you can edit or stop anything.' : 'writes, you approve.' ?><?= $ctx['layout'] === 'admin' ? ' Internal workspace for our own brand.' : ' ' . number_format($left) . ' posts left this month.' ?></p>
  </div>
  <div class="btn-row">
    <a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/export">Export CSV</a>
    <a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/settings"><?= (int) $brand['autopilot'] ? 'Brand and autopilot settings' : 'Set up autopilot' ?></a>
  </div>
</header>

<form class="glass admin-card generate" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/generate" data-busy="<?= e($agent['name']) ?> is writing. This can take up to a minute.">
  <?= csrf_field() ?>
  <div class="gen-row">
    <div class="field"><label for="focus">Anything to focus on this week? <span class="hint">(optional)</span></label><input id="focus" name="focus" type="text" placeholder="For example: our new payroll service, or the January tax deadline"></div>
    <div class="field gen-count"><label for="count">Posts</label><input id="count" name="count" type="number" min="1" max="21" value="<?= (int) $brand['posts_per_week'] ?>"></div>
    <button class="btn btn-primary" type="submit"<?= $left <= 0 ? ' disabled' : '' ?>>Write next week's posts</button>
  </div>
  <?php $curTpl = (string) ($brand['template'] ?? 'rotate'); if (!isset(App\Services\PostImage::CHOICES[$curTpl])) { $curTpl = 'rotate'; } ?>
  <fieldset class="tpl-picker">
    <legend>Poster template for this week <span class="hint">(<?= e(explode(':', App\Services\PostImage::CHOICES[$curTpl])[0]) ?> is selected)</span></legend>
    <div class="tpl-grid">
      <?php foreach (App\Services\PostImage::CHOICES as $k => $l): [$tName, $tNote] = array_pad(explode(':', $l, 2), 2, ''); ?>
        <label class="tpl-option">
          <input type="radio" name="template" value="<?= e($k) ?>"<?= $curTpl === $k ? ' checked' : '' ?>>
          <?php if ($k === 'rotate'): ?>
            <span class="tpl-thumb tpl-mix" aria-hidden="true"><?php foreach (array_slice(array_keys(App\Services\PostImage::TEMPLATES), 0, 4) as $mk): ?><img src="/assets/img/templates/<?= e($mk) ?>.jpg" alt="" width="60" height="60" loading="lazy"><?php endforeach; ?></span>
          <?php else: ?>
            <img class="tpl-thumb" src="/assets/img/templates/<?= e($k) ?>.jpg" alt="" width="120" height="120" loading="lazy">
          <?php endif; ?>
          <span class="tpl-name"><?= e($tName) ?></span>
          <span class="tpl-note"><?= e(trim($tNote)) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="muted small mb-0">Your choice is remembered for next week and used by autopilot. You can change the template of a single post under its picture.</p>
  </fieldset>
  <?php if (!$aiReady): ?><p class="field-error mb-0">Content generation is not switched on yet<?= $ctx['layout'] === 'admin' ? ': add an AI key in Integrations.' : '. We have been notified.' ?></p><?php endif; ?>
</form>

<?php
$q = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['status' => $filter, 'platform' => $platform], $over), fn($v) => $v !== ''));
$shown = count($posts);
$drafts = count(array_filter($posts, fn($p) => $p['status'] === 'draft'));
$ready = count(array_filter($posts, fn($p) => in_array($p['status'], ['draft', 'approved'], true)));
$platName = $platform !== '' ? SocialEngine::PLATFORMS[$platform] : '';
?>
<div class="board-filters mt-1">
  <nav class="tabs" aria-label="Filter by platform">
    <a href="<?= e($q(['platform' => ''])) ?>"<?= $platform === '' ? ' aria-current="page"' : '' ?>>All platforms <span><?= (int) array_sum($platformCounts) ?></span></a>
    <?php foreach (SocialEngine::PLATFORMS as $k => $l): ?>
      <a class="plat-tab" href="<?= e($q(['platform' => $k])) ?>"<?= $platform === $k ? ' aria-current="page"' : '' ?> title="<?= $connected[$k] ? e($l) . ' is connected: scheduled posts go out automatically' : e($l) . ' is not connected' ?>">
        <i class="plat-dot<?= $connected[$k] ? ' on' : '' ?>" aria-hidden="true"></i><?= e($l) ?> <span><?= (int) ($platformCounts[$k] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <nav class="tabs" aria-label="Filter by status">
    <a href="<?= e($q(['status' => ''])) ?>"<?= $filter === '' ? ' aria-current="page"' : '' ?>>All active</a>
    <?php foreach (SocialEngine::STATUSES as $k => $l): ?>
      <a href="<?= e($q(['status' => $k])) ?>"<?= $filter === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?> <span><?= (int) ($counts[$k] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($ready > 0): ?>
  <form class="bulk-bar" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/bulk" data-confirm="This changes every <?= e($platName !== '' ? $platName . ' ' : '') ?>post shown below. Continue?">
    <?= csrf_field() ?><input type="hidden" name="return_status" value="<?= e($filter) ?>"><input type="hidden" name="return_platform" value="<?= e($platform) ?>">
    <span class="muted small">Showing <?= $shown ?> <?= e($platName) ?> post<?= $shown === 1 ? '' : 's' ?><?= $platform !== '' ? ($connected[$platform] ? ' · ' . e($platName) . ' connected' : ' · ' . e($platName) . ' not connected') : '' ?></span>
    <?php if ($drafts > 0): ?><button class="btn btn-ghost btn-sm" name="bulk" value="approve">Approve all <?= $drafts ?> draft<?= $drafts === 1 ? '' : 's' ?></button><?php endif; ?>
    <button class="btn btn-primary btn-sm" name="bulk" value="schedule">Schedule all <?= $ready ?> <?= e($platName) ?> post<?= $ready === 1 ? '' : 's' ?></button>
    <?php if ($platform !== '' && !$connected[$platform]): ?><a class="link small" href="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/settings#accounts">Connect <?= e($platName) ?></a><?php endif; ?>
  </form>
  <?php endif; ?>
</div>

<?php if (!$posts): ?>
  <div class="glass admin-card empty mt-1"><p><?= $filter || $platform ? 'No ' . e($platName !== '' ? $platName . ' ' : '') . 'posts' . ($filter ? ' with this status' : '') . '.' : 'No posts yet. Tell ' . e($agent['name']) . ' what to focus on and press "Write next week\'s posts".' ?></p></div>
<?php endif; ?>

<?php foreach ($posts as $p): $f = $base . '/posts/' . (int) $p['id']; ?>
  <article class="glass admin-card post" id="post-<?= (int) $p['id'] ?>">
    <form method="post" action="<?= e($f) ?>">
      <?= csrf_field() ?><input type="hidden" name="return_status" value="<?= e($filter) ?>"><input type="hidden" name="return_platform" value="<?= e($platform) ?>">
      <div class="post-meta">
        <span class="plat plat-<?= e($p['platform']) ?>"><?= e(SocialEngine::PLATFORMS[$p['platform']] ?? $p['platform']) ?></span>
        <span class="pill s-<?= ['draft' => 'contacted', 'approved' => 'proposal', 'scheduled' => 'call_booked', 'published' => 'won', 'rejected' => 'lost'][$p['status']] ?? 'lost' ?>"><?= e(SocialEngine::STATUSES[$p['status']] ?? $p['status']) ?></span>
        <?php if ($p['topic']): ?><span class="muted small"><?= e($p['topic']) ?></span><?php endif; ?>
        <span class="muted small post-count" data-count-for="c<?= (int) $p['id'] ?>"></span>
      </div>
      <label class="visually-hidden" for="c<?= (int) $p['id'] ?>">Post text</label>
      <textarea id="c<?= (int) $p['id'] ?>" name="content" rows="6" data-counter><?= e($p['content']) ?></textarea>
      <?php if ((int) ($brand['contact_in_text'] ?? 0) === 1 && ($contact = SocialEngine::contactBlock($brand, $p['platform'])) !== ''): ?><p class="muted small contact-note">Added when posting:<br><?= nl2br(e($contact)) ?></p><?php endif; ?>
      <div class="post-fields">
        <div class="field"><label for="h<?= (int) $p['id'] ?>">Hashtags</label><input id="h<?= (int) $p['id'] ?>" name="hashtags" type="text" value="<?= e($p['hashtags']) ?>"></div>
        <div class="field"><label for="d<?= (int) $p['id'] ?>">Post on</label><input id="d<?= (int) $p['id'] ?>" name="scheduled_for" type="datetime-local" value="<?= $p['scheduled_for'] ? e(date('Y-m-d\TH:i', strtotime($p['scheduled_for']))) : '' ?>"></div>
        <div class="field"><label for="pl<?= (int) $p['id'] ?>">Platform</label>
          <select id="pl<?= (int) $p['id'] ?>" name="platform"><?php foreach (SocialEngine::PLATFORMS as $k => $l): ?><option value="<?= e($k) ?>"<?= $p['platform'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        </div>
      </div>
      <?php if ($p['image_path'] === 'redraw') { $p['image_path'] = null; } ?>
      <?php if ($p['image_path']): ?>
        <figure class="post-image"><img src="/<?= e($p['image_path']) ?>" alt="<?= e($p['headline'] ?: 'Post picture') ?>" width="180" height="180" loading="lazy"></figure>
      <?php elseif ($p['image_idea']): ?><p class="muted small image-idea"><strong>Image idea:</strong> <?= e($p['image_idea']) ?></p><?php endif; ?>
      <?php if ($p['status'] === 'published' && !empty($p['external_url'])): ?><p class="small"><a class="link" href="<?= e($p['external_url']) ?>" target="_blank" rel="noopener">View the live post</a></p><?php endif; ?>
      <?php if ($p['publish_error']): ?><p class="field-error">Publishing problem: <?= e($p['publish_error']) ?></p><?php endif; ?>
      <div class="post-actions">
        <?php if (in_array($p['status'], ['draft', 'rejected'], true)): ?>
          <button class="btn btn-primary btn-sm" name="action" value="approve">Approve</button>
        <?php endif; ?>
        <?php if (in_array($p['status'], ['draft', 'approved'], true)): ?>
          <button class="btn <?= $p['status'] === 'approved' ? 'btn-primary' : 'btn-ghost' ?> btn-sm" name="action" value="schedule">Schedule</button>
        <?php endif; ?>
        <button class="btn btn-ghost btn-sm" name="action" value="save">Save edits</button>
        <button class="btn btn-ghost btn-sm" type="button" data-copy="c<?= (int) $p['id'] ?>">Copy text</button>
        <?php if ($p['status'] !== 'published'): ?><button class="btn btn-ghost btn-sm" name="action" value="published">Mark as published</button><?php endif; ?>
        <?php if (in_array($p['status'], ['scheduled', 'approved', 'published'], true)): ?><button class="btn btn-ghost btn-sm" name="action" value="draft">Back to draft</button><?php endif; ?>
        <?php if ($p['status'] !== 'rejected'): ?><button class="btn btn-danger btn-sm" name="action" value="reject">Reject</button><?php endif; ?>
      </div>
    </form>
    <?php if ($p['status'] !== 'published'): ?>
    <form class="rewrite picture-form" method="post" action="<?= e($f) ?>/image" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <label class="visually-hidden" for="hl<?= (int) $p['id'] ?>">Picture headline</label>
      <input id="hl<?= (int) $p['id'] ?>" name="headline" type="text" maxlength="160" value="<?= e($p['headline']) ?>" placeholder="Words on the picture">
      <input name="subline" type="text" maxlength="200" value="<?= e($p['subline'] ?? '') ?>" placeholder="Second line (optional)" aria-label="Second line on the picture">
      <input name="accent" type="text" maxlength="120" value="<?= e($p['accent'] ?? '') ?>" placeholder="Words to highlight in colour (copied from the headline)" aria-label="Words to highlight">
      <input name="points" type="text" maxlength="500" value="<?= e($p['points'] ?? '') ?>" placeholder="Key points, separated by | (optional)" aria-label="Key points on the picture">
      <input name="cta" type="text" maxlength="40" value="<?= e($p['cta'] ?? '') ?>" placeholder="Button text, for example Book a Free Consultation" aria-label="Button text">
      <label class="small muted">Photo for this post <span class="hint">(optional; otherwise your brand photos take turns)</span>
        <input name="photo" type="file" accept="image/png,image/jpeg,image/webp"></label>
      <?php if (!empty($p['photo_path'])): ?><label class="check small"><input type="checkbox" name="remove_photo" value="1"> Remove this post's own photo</label><?php endif; ?>
      <?php $pt = App\Services\PostImage::templateFor($p, $brand); ?>
      <select name="template" aria-label="Poster template"><?php foreach (App\Services\PostImage::TEMPLATES as $k => $l): ?><option value="<?= e($k) ?>"<?= $pt === $k ? ' selected' : '' ?>><?= e(explode(':', $l)[0]) ?></option><?php endforeach; ?></select>
      <span class="btn-row">
        <button class="btn btn-ghost btn-sm" type="submit"><?= $p['image_path'] ? 'Update picture' : 'Add picture' ?></button>
        <?php if ($p['image_path']): ?><button class="btn btn-ghost btn-sm" type="submit" name="remove" value="1">Remove picture</button><?php endif; ?>
      </span>
    </form>
    <?php endif; ?>
    <form class="rewrite" method="post" action="<?= e($f) ?>/rewrite" data-busy="Rewriting…">
      <?= csrf_field() ?>
      <label class="visually-hidden" for="r<?= (int) $p['id'] ?>">How should it change?</label>
      <input id="r<?= (int) $p['id'] ?>" name="request" type="text" placeholder="Ask for a change, for example: shorter, add a question at the end">
      <button class="btn btn-ghost btn-sm" type="submit"<?= $aiReady ? '' : ' disabled' ?>>Rewrite</button>
    </form>
  </article>
<?php endforeach; ?>
</div>

<?= partial('agent-chat', ['notes' => $notes, 'action' => $base . '/brands/' . (int) $brand['id'] . '/chat', 'type' => 'brand', 'agentName' => $agent['name'], 'aiReady' => $aiReady]) ?>
