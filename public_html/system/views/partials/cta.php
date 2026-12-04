<section class="section-tight">
  <div class="wrap">
    <div class="glass cta-band">
      <div>
        <h2><?= e($heading ?? 'Find out what an agent could take off your desk') ?></h2>
        <p><?= e($text ?? 'Book a free 20-minute workflow review. We will look at where your team loses the most time and tell you honestly whether an agent can help.') ?></p>
      </div>
      <div class="btn-row">
        <a class="btn btn-primary btn-lg" href="/book<?= isset($query) ? '?' . e($query) : '' ?>">Book a free review</a>
      </div>
    </div>
  </div>
</section>
