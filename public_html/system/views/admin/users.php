<header class="admin-head"><div><h1>Team</h1><p class="muted">People who can sign in to this admin area.</p></div></header>
<div class="admin-grid">
  <section class="glass admin-card">
    <div class="table-wrap">
      <table class="lead-table">
        <thead><tr><th scope="col">Name</th><th scope="col">Last signed in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td><strong><?= e($u['name']) ?></strong><br><span class="muted small"><?= e($u['email']) ?></span></td>
              <td class="muted small"><?= $u['last_login_at'] ? e(uk_date($u['last_login_at'], true)) : 'Never' ?></td>
              <td class="right">
                <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                  <form method="post" action="/admin/users/<?= (int) $u['id'] ?>/delete" data-confirm="Remove <?= e($u['name']) ?>? They will no longer be able to sign in."><?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Remove</button></form>
                <?php else: ?><span class="muted small">You</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <form class="glass admin-card" method="post" action="/admin/users" novalidate>
    <?= csrf_field() ?>
    <h2>Add a team member</h2>
    <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="u-name">Name</label><input id="u-name" name="name" type="text" value="<?= old('name') ?>"><?= error_for('name') ?></div>
    <div class="field mt-1<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="u-email">Email</label><input id="u-email" name="email" type="email" value="<?= old('email') ?>"><?= error_for('email') ?></div>
    <div class="field mt-1<?= has_error('password') ? ' is-invalid' : '' ?>"><label for="u-password">Temporary password <span class="hint">(12 characters or more)</span></label><input id="u-password" name="password" type="password" autocomplete="new-password"><?= error_for('password') ?></div>
    <p class="muted small mt-1">Share the password securely. They can change it in Settings after signing in.</p>
    <button class="btn btn-primary mt-1" type="submit">Add team member</button>
  </form>
</div>

