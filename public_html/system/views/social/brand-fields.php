<?php
use App\Services\SocialEngine;
$old = App\Core\Session::getFlash('old', []);
$val = fn(string $k) => e($old[$k] ?? ($brand[$k] ?? ''));
$plats = $old['platforms_arr'] ?? explode(',', (string) ($brand['platforms'] ?? 'linkedin,facebook'));
$flag = fn(string $k, int $def = 0) => isset($old['_posted']) ? !empty($old[$k]) : (bool) ($brand[$k] ?? $def);
$aDay = (int) ($old['autopilot_day'] ?? ($brand['autopilot_day'] ?? 1));
$presets = content('brand-presets');
$bType = $old['brand_type'] ?? ($brand['brand_type'] ?? 'business');
$bSector = $old['sector'] ?? ($brand['sector'] ?? '');
?>
<script type="application/json" id="brand-presets"><?= json_encode($presets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<div class="preset-box full">
  <h3>Quick set-up</h3>
  <p class="muted small mt-0">Choose who the posts are for and your type of business. Mark suggests an audience, voice, weekly themes, SEO keywords and platforms that work well for it. You can change anything afterwards.</p>
  <div class="form-grid">
    <div class="field"><label for="b-type">Whose brand is this?</label>
      <select id="b-type" name="brand_type"><?php foreach ($presets['types'] as $k => $t): ?><option value="<?= e($k) ?>"<?= $bType === $k ? ' selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="b-sector">Type of business</label>
      <select id="b-sector" name="sector"><option value="">Choose your type of business</option><?php foreach ($presets['sectors'] as $k => $t): ?><option value="<?= e($k) ?>"<?= $bSector === $k ? ' selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select></div>
  </div>
  <button class="btn btn-ghost btn-sm mt-1" type="button" data-brand-suggest>Fill in the suggested set-up</button>
  <span class="muted small" data-brand-suggest-note role="status"></span>
</div>
<div class="form-grid">
  <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="b-name">Business or brand name</label><input id="b-name" name="name" type="text" value="<?= $val('name') ?>"><?= error_for('name') ?></div>
  <div class="field"><label for="b-website">Website <span class="hint">(optional)</span></label><input id="b-website" name="website" type="text" placeholder="yourcompany.co.uk" value="<?= $val('website') ?>"></div>
  <div class="field"><label for="b-industry">Industry</label><input id="b-industry" name="industry" type="text" placeholder="For example, accountancy" value="<?= $val('industry') ?>"></div>
  <div class="field"><label for="b-location">Where you work</label><input id="b-location" name="location" type="text" placeholder="For example, Manchester and remote across the UK" value="<?= $val('location') ?>"></div>
  <div class="field full<?= has_error('services') ? ' is-invalid' : '' ?>"><label for="b-services">What you offer</label><textarea id="b-services" name="services" rows="3" placeholder="Your main services, packages and what makes you different."><?= $val('services') ?></textarea><?= error_for('services') ?></div>
  <div class="field full"><label for="b-audience">Who you want to reach</label><textarea id="b-audience" name="audience" rows="2" placeholder="For example: sole traders and small limited companies, mostly trades and creative businesses."><?= $val('audience') ?></textarea></div>
  <div class="field full"><label for="b-voice">Voice and tone</label><textarea id="b-voice" name="voice" rows="2" placeholder="For example: friendly, plain English, confident but never salesy. We say 'we', not 'I'."><?= $val('voice') ?></textarea></div>
  <div class="field full"><label for="b-avoid">Never say or do <span class="hint">(optional)</span></label><textarea id="b-avoid" name="avoid" rows="2" placeholder="For example: no emojis, never mention competitors, no pricing in posts."><?= $val('avoid') ?></textarea></div>
  <div class="field full"><label for="b-seo">SEO keywords <span class="hint">(optional, separated by commas)</span></label><textarea id="b-seo" name="seo_keywords" rows="2" placeholder="For example: accountant in Leeds, self assessment help, small business accountant"><?= $val('seo_keywords') ?></textarea>
    <p class="muted small mb-0">The words your customers type into Google, LinkedIn or Instagram. Mark works one or two into each post and its hashtags, naturally, so your posts are easier to find. Add your town for local searches.</p></div>
  <div class="field full<?= has_error('platforms') ? ' is-invalid' : '' ?>">
    <fieldset><legend>Platforms</legend>
      <div class="agent-picks">
        <?php foreach (SocialEngine::PLATFORMS as $k => $label): ?>
          <label><input type="checkbox" name="platforms[]" value="<?= e($k) ?>"<?= in_array($k, $plats, true) ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset><?= error_for('platforms') ?>
  </div>
  <div class="field full autopilot-box">
    <h3>Autopilot</h3>
    <label class="check"><input type="checkbox" name="autopilot" value="1"<?= $flag('autopilot') ? ' checked' : '' ?>> Write next week's posts automatically every
      <select name="autopilot_day" aria-label="Day of the week" class="inline-select"><?php foreach (App\Services\Autopilot::DAYS as $k => $d): ?><option value="<?= $k ?>"<?= $aDay === $k ? ' selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select>
      morning, and email me when they are ready.</label>
    <label class="check mt-1"><input type="checkbox" name="auto_schedule" value="1"<?= $flag('auto_schedule') ? ' checked' : '' ?>> Schedule them straight away without waiting for my approval. Posts go out at their suggested times to your connected accounts.</label>
    <div class="field mt-1"><label for="b-themes">Themes to cover each week <span class="hint">(optional)</span></label><textarea id="b-themes" name="themes" rows="2" placeholder="For example: one MTD tip, one client question, one post about our team, one offer."><?= $val('themes') ?></textarea></div>
  </div>
  <div class="field"><label for="b-ppw">Posts a week <span class="hint">(7 = one every day, 14 = two a day)</span></label><input id="b-ppw" name="posts_per_week" type="number" min="1" max="21" value="<?= $val('posts_per_week') ?: 5 ?>"></div>
  <div class="field full brand-media">
    <h3>Contact details</h3>
    <p class="muted small mt-0">Shown in the footer of every picture and added to the end of every post, so people can reach you straight away.</p>
    <div class="form-grid">
      <div class="field"><label for="b-phone">Phone number</label><input id="b-phone" name="phone" type="tel" placeholder="020 3355 4947" value="<?= $val('phone') ?>"></div>
      <div class="field<?= has_error('email') ? ' is-invalid' : '' ?>"><label for="b-email">Email address</label><input id="b-email" name="email" type="email" placeholder="info@yourcompany.co.uk" value="<?= $val('email') ?>"><?= error_for('email') ?></div>
    </div>
    <label class="check mt-1"><input type="checkbox" name="contact_in_text" value="1"<?= $flag('contact_in_text', 1) ? ' checked' : '' ?>> Add the phone, email and website to the end of every post.</label>
  </div>
  <div class="field full brand-media">
    <h3>Pictures</h3>
    <label class="check"><input type="checkbox" name="images" value="1"<?= $flag('images', 1) ? ' checked' : '' ?>> Add a branded picture to every post (needed for Instagram).</label>
    <div class="form-grid mt-1">
      <div class="field"><label for="b-logo">Logo <span class="hint">(PNG with a clear background works best)</span></label>
        <?php if (!empty($brand['logo_path'])): ?>
          <span class="logo-preview"><img src="/<?= e($brand['logo_path']) ?>" alt="Current logo" height="56"></span>
          <label class="check small"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label>
        <?php endif; ?>
        <input id="b-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp">
      </div>
      <div class="field"><label for="b-tagline">Tagline <span class="hint">(optional, top right)</span></label><input id="b-tagline" name="tagline" type="text" maxlength="120" placeholder="Your trusted partner for business growth" value="<?= $val('tagline') ?>"></div>
      <div class="field"><label for="b-color">Main brand colour</label>
        <span class="color-row"><input id="b-color" name="brand_color" type="color" value="<?= e($val('brand_color') ?: '#12306B') ?>"><span class="muted small">Used for headlines and the footer.</span></span></div>
      <div class="field"><label for="b-accent">Accent colour</label>
        <span class="color-row"><input id="b-accent" name="accent_color" type="color" value="<?= e($val('accent_color') ?: '#1E8FE1') ?>">
        <label class="check small"><input type="checkbox" name="use_accent" value="1"<?= ($old['use_accent'] ?? !empty($brand['accent_color'])) ? ' checked' : '' ?>> Use this accent</label></span></div>
      <div class="field"><label for="b-style">Poster template <span class="hint">(default for new posts and autopilot)</span></label>
        <select id="b-style" name="template"><?php $st = $old['template'] ?? ($brand['template'] ?? 'rotate'); foreach (App\Services\PostImage::CHOICES as $k => $l): ?><option value="<?= e($k) ?>"<?= $st === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="b-photos">Photos <span class="hint">(recommended: 6 to 12 of your team, office, clients or good stock photos from Pexels or Unsplash. The posters are built around them and take turns.)</span></label>
        <input id="b-photos" name="photos[]" type="file" accept="image/png,image/jpeg,image/webp" multiple></div>
    </div>
    <?php $photos = json_decode((string) ($brand['photos'] ?? ''), true) ?: []; if ($photos): ?>
      <ul class="photo-grid">
        <?php foreach ($photos as $ph): ?>
          <li><img src="/<?= e($ph) ?>" alt="" width="96" height="96" loading="lazy"><label class="check small"><input type="checkbox" name="remove_photos[]" value="<?= e($ph) ?>"> Remove</label></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($brand): ?><label class="check mt-1"><input type="checkbox" name="redraw" value="1"> Redraw the pictures of upcoming posts with these settings.</label><?php endif; ?>
  </div>
  <details class="advanced full">
    <summary class="small">Advanced: send posts to Zapier, Make or n8n instead</summary>
    <div class="field mt-1<?= has_error('webhook_url') ? ' is-invalid' : '' ?>">
      <label for="b-webhook">Publishing webhook</label>
      <input id="b-webhook" name="webhook_url" type="url" placeholder="https://hook.eu2.make.com/..." value="<?= $val('webhook_url') ?>"><?= error_for('webhook_url') ?>
      <p class="muted small mt-0" style="margin-top:.4rem">Only needed for platforms you have not connected above. Connected accounts always come first.</p>
    </div>
  </details>
</div>
