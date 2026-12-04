<section class="section">
  <div class="wrap">
    <h1 style="font-size:var(--fs-3xl)"><?= (int) $status === 419 ? 'Your session expired' : 'Something went wrong' ?></h1>
    <p class="lede"><?= e($message ?: 'Please try again in a minute.') ?></p>
    <div class="btn-row mt-1"><a class="btn btn-primary" href="/">Go to the home page</a></div>
  </div>
</section>
