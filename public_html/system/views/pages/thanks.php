<section class="section">
  <div class="wrap">
    <div class="glass thanks">
      <?= partial('avatar', ['agent' => ['name' => 'Orbit', 'hue' => 'violet'], 'size' => 'avatar-lg']) ?>
      <?php if ($kind === 'booking'): ?>
        <h1 class="mt-2" style="font-size:var(--fs-3xl)">Your review request is in</h1>
        <p class="lede">We will email you within one working day to confirm a time. A confirmation is on its way to your inbox now.</p>
        <p class="muted">While you wait, you might like to see how each agent spends a typical day.</p>
        <a class="btn btn-ghost" href="/agents">Meet the agents</a>
      <?php elseif ($kind === 'roi'): ?>
        <h1 class="mt-2" style="font-size:var(--fs-3xl)">Your estimate is on its way</h1>
        <p class="lede">Check your inbox for a copy of your figures. If you would like us to test them against your real workflow, book a free review.</p>
        <a class="btn btn-primary" href="/book">Book a free review</a>
      <?php else: ?>
        <h1 class="mt-2" style="font-size:var(--fs-3xl)">Message received</h1>
        <p class="lede">Thanks for getting in touch. We will reply within one working day.</p>
        <a class="btn btn-ghost" href="/">Back to the home page</a>
      <?php endif; ?>
    </div>
  </div>
</section>
