<?php $active = array_filter($subs, fn($s) => in_array($s['status'], ['active', 'trialing', 'past_due', 'free'], true)); ?>
<header class="admin-head">
  <div><h1>Welcome, <?= e(explode(' ', $customer['name'])[0]) ?></h1><p class="muted"><?= $active ? 'Your agents are ready for you.' : 'Choose an agent to get started.' ?></p></div>
  <?php if ($active): ?><a class="btn btn-ghost" href="/app/billing">Manage billing</a><?php endif; ?>
</header>

<?php if ($active): ?>
  <div class="agent-cards">
    <?php foreach ($active as $s): $st = $controls[(int) $s['agent_id']] ?? null; ?>
      <section class="glass admin-card agent-card" id="agent-<?= (int) $s['agent_id'] ?>">
        <div class="row-between">
          <?= partial('avatar', ['agent' => ['name' => (string) $s['agent_name'], 'hue' => $s['agent_hue'] ?: 'violet']]) ?>
          <span class="btn-row" style="gap:.4rem"><?= $st ? partial('agent-state', ['st' => $st]) : '' ?><?= partial('sub-status', ['status' => $s['status']]) ?></span>
        </div>
        <h2 class="mt-1"><?= e(agent_title((string) $s['agent_name'], (string) $s['agent_role'])) ?></h2>
        <p class="muted small"><?= e($s['plan_name']) ?> plan<?= $s['current_period_end'] ? ($s['cancel_at_period_end'] ? '. Ends ' : '. Renews ') . e(uk_date($s['current_period_end'])) : '' ?>.</p>
        <?php if ($s['status'] === 'past_due'): ?><p class="field-error">Your last payment failed. Update your card in Billing to keep access.</p><?php endif; ?>
        <?php if (in_array($s['agent_kind'], App\Services\Catalog::SELF_SERVE, true)): ?>
          <a class="btn btn-primary mt-1" href="/app/agents/<?= e($s['agent_slug']) ?>">Open <?= e($s['agent_name']) ?></a>
        <?php else: ?>
          <p class="muted small mt-1">Our team runs this agent for you. We will be in touch to set it up.</p>
        <?php endif; ?>
        <?php if ($st): ?>
          <div class="agent-power">
            <?= partial('credits', ['st' => $st]) ?>
            <?php if ($st['admin_paused']): ?>
              <p class="small mb-0"><strong>Paused by our team.</strong> <?= $st['admin_note'] !== '' ? e(rtrim($st['admin_note'], '.')) . '. ' : '' ?>Contact us to turn <?= e($s['agent_name']) ?> back on.</p>
            <?php elseif ($st['owner_paused']): ?>
              <p class="small mb-0"><?= e($s['agent_name']) ?> is stopped<?= $st['paused_by'] !== '' ? ' by ' . e($st['paused_by']) : '' ?><?= $st['paused_at'] ? ' on ' . e(uk_date($st['paused_at'])) : '' ?>. It is not reading, writing, posting, calling or replying.</p>
              <form method="post" action="/app/agents/<?= e($s['agent_slug']) ?>/power"><?= csrf_field() ?><input type="hidden" name="power" value="on"><button class="btn btn-primary btn-sm" type="submit">Start <?= e($s['agent_name']) ?></button></form>
            <?php else: ?>
              <form method="post" action="/app/agents/<?= e($s['agent_slug']) ?>/power" data-confirm="Stop <?= e($s['agent_name']) ?>? It stops all work (including scheduled posts, calls and replies) until you start it again. Your settings are kept."><?= csrf_field() ?><input type="hidden" name="power" value="off"><button class="btn btn-danger btn-sm" type="submit">Stop <?= e($s['agent_name']) ?></button></form>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($sellable): ?>
  <section class="mt-2">
    <h2 class="mb-2" style="font-size:var(--fs-xl)"><?= $active ? 'Add another agent' : 'Choose your first agent' ?></h2>
    <?php foreach ($sellable as $slug => $s): ?>
      <div class="glass admin-card mb-2">
        <div class="agent-head mb-2"><?= partial('avatar', ['agent' => $s['agent']]) ?><div><h3 class="mb-0"><?= e(agent_title($s['agent']['name'], $s['agent']['role'])) ?></h3><p class="muted small mb-0"><?= e($s['agent']['line']) ?></p></div></div>
        <?= partial('subscribe-plans', ['agent' => $s['agent'], 'plans' => $s['plans']]) ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php elseif (!$active): ?>
  <div class="glass admin-card"><p class="mb-0">Plans are being prepared. <a class="link" href="/book">Book a free review</a> and we will set you up.</p></div>
<?php endif; ?>
