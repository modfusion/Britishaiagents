<?php
$agents = agents_live();
$industries = content('industries');
$legal = setting('legal_name');
$number = setting('company_number');
$address = setting('registered_address');
$vat = setting('vat_number');
?>
<footer class="site-footer">
  <div class="wrap">
    <div class="footer-grid">
      <div>
        <a class="brand" href="/"><?= partial('mark', ['size' => 34]) ?><span>British <b>AI</b> Agents</span></a>
        <p class="mt-1">Custom AI agents, built for your business. Designed, built and supported for UK companies.</p>
        <p><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a><?php if (setting('contact_phone')): ?><br><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a><?php endif; ?></p>
      </div>
      <div>
        <h2>Agents</h2>
        <ul>
          <?php foreach ($agents as $slug => $a): ?>
            <li><a href="/agents/<?= e($slug) ?>"><?= e(agent_title($a['name'], $a['role'])) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div>
        <h2>Industries</h2>
        <ul>
          <?php foreach ($industries as $slug => $i): ?>
            <li><a href="/industries/<?= e($slug) ?>"><?= e($i['short']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div>
        <h2>Company</h2>
        <ul>
          <li><a href="/about">About us</a></li>
          <li><a href="/how-it-works">How it works</a></li>
          <?php if (setting('show_pricing', '1') === '1'): ?><li><a href="/pricing">Pricing</a></li><?php endif; ?>
          <li><a href="/roi-calculator">ROI calculator</a></li>
          <li><a href="/book">Book a free review</a></li>
          <li><a href="/contact">Contact</a></li>
          <?php if (setting('linkedin_url')): ?><li><a href="<?= e(setting('linkedin_url')) ?>" rel="noopener">LinkedIn</a></li><?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="footer-legal">
      <span>
        &copy; <?= date('Y') ?> <?= e($legal ?: setting('company_name', 'British AI Agents')) ?>.
        <?php if ($number): ?>Registered in England and Wales, company number <?= e($number) ?>.<?php endif; ?>
        <?php if ($address): ?>Registered office: <?= e($address) ?>.<?php endif; ?>
        <?php if ($vat): ?>VAT number <?= e($vat) ?>.<?php endif; ?>
      </span>
      <span class="made-in"><svg viewBox="0 0 60 30" aria-hidden="true"><clipPath id="uf-s"><path d="M30 15h30v15zv15H0zH0V0zV0h30z"/></clipPath><path d="M0 0v30h60V0z" fill="#012169"/><path d="M0 0l60 30m0-30L0 30" stroke="#fff" stroke-width="6"/><path d="M0 0l60 30m0-30L0 30" clip-path="url(#uf-s)" stroke="#C8102E" stroke-width="4"/><path d="M30 0v30M0 15h60" stroke="#fff" stroke-width="10"/><path d="M30 0v30M0 15h60" stroke="#C8102E" stroke-width="6"/></svg>Designed, built and supported in Britain</span>
      <span><a href="/privacy">Privacy</a> &nbsp; <a href="/cookies">Cookies</a> &nbsp; <a href="/terms">Terms</a></span>
    </div>
  </div>
</footer>
