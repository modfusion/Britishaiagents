<section class="page-head">
  <div class="wrap">
    <h1>Pricing</h1>
    <p class="lede">Subscribe to a ready-made agent and start today, or have us design and run one around your workflow.</p>
    <?php if ($cancelled): ?><div class="alert alert-error mt-1" role="status">Checkout was cancelled and you have not been charged. Pick a plan when you are ready.</div><?php endif; ?>
  </div>
</section>

<?php foreach ($sellable as $slug => $s): $a = $s['agent']; ?>
<section class="section-tight">
  <div class="wrap">
    <div class="agent-head mb-2">
      <?= partial('avatar', ['agent' => $a]) ?>
      <div>
        <h2 class="mb-0"><?= e(agent_title($a['name'], $a['role'])) ?></h2>
        <p class="muted mb-0"><?= e($a['line']) ?> <a class="link" href="/agents/<?= e($slug) ?>">See what <?= e($a['name']) ?> does</a></p>
      </div>
    </div>
    <?= partial('subscribe-plans', ['agent' => $a, 'plans' => $s['plans']]) ?>
  </div>
</section>
<?php endforeach; ?>

<?php if (setting('show_pricing', '1') === '1'): ?>
<section class="section-tight">
  <div class="wrap">
    <div class="section-head">
      <h2>Prefer us to build it for you?</h2>
      <p>For receptionists, WhatsApp assistants, bookkeeping and custom workflows, we map, build and run the agent for you.</p>
    </div>
    <?= partial('plans', ['plans' => $site['plans']]) ?>
  </div>
</section>
<?php endif; ?>

<section class="section-tight">
  <div class="wrap split">
    <div><h2>Pricing questions</h2></div>
    <div class="faq">
      <details><summary>How does the free trial work?</summary><p>Plans with a trial ask for card details at checkout, but you are not charged until the trial ends. Cancel before then from your billing page and you pay nothing.</p></details>
      <details><summary>Can I change or cancel my plan?</summary><p>Yes. Upgrade, downgrade, update your card or cancel at any time from Billing in your account. Cancelling stops renewal at the end of the period you have paid for.</p></details>
      <details><summary>Do prices include VAT?</summary><p>Prices are shown excluding VAT. VAT is added at checkout where it applies.</p></details>
      <details><summary>Is AI usage included?</summary><p>Yes. Each plan includes a monthly allowance of AI-written posts, shown on the plan. It resets on the 1st of each month.</p></details>
      <details><summary>Why is there a setup fee for done-for-you agents?</summary><p>Setup pays for mapping your workflow, configuring the agent with your services and answers, connecting your tools and testing on real examples. It is fixed before we start.</p></details>
    </div>
  </div>
</section>
<?= partial('cta') ?>
