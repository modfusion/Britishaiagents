<?php use App\Services\SocialAccounts; ?>
<header class="admin-head"><div>
  <p class="crumbs mb-0"><a href="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/settings"><?= e($brand['name']) ?></a></p>
  <h1>Choose where to post</h1>
  <p class="muted">You manage more than one <?= e(SocialAccounts::PLATFORMS[$choices['platform']]) ?>. Pick the one for <?= e($brand['name']) ?>.</p>
</div></header>
<form class="glass admin-card" method="post" action="<?= e($base) ?>/brands/<?= (int) $brand['id'] ?>/connect/choose">
  <?= csrf_field() ?>
  <fieldset class="choice-list"><legend class="visually-hidden">Accounts</legend>
    <?php foreach ($choices['items'] as $i => $c): ?>
      <label class="check"><input type="radio" name="choice" value="<?= (int) $i ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
    <?php endforeach; ?>
  </fieldset>
  <button class="btn btn-primary mt-1" type="submit">Connect this one</button>
</form>
