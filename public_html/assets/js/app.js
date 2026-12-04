(function () {
  'use strict';
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Header: glass background once the page scrolls; mobile menu toggle.
  var header = document.querySelector('[data-header]');
  if (header) {
    var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 8); };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    var toggle = header.querySelector('[data-menu-toggle]');
    if (toggle) {
      toggle.addEventListener('click', function () {
        var open = header.classList.toggle('menu-open');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.textContent = open ? 'Close' : 'Menu';
      });
    }
  }

  // Agents menu in the header: opens on click (and on hover for mouse users), closes on Escape or outside click.
  document.querySelectorAll('[data-drop]').forEach(function (drop) {
    var btn = drop.querySelector('[data-drop-btn]');
    var set = function (open) { drop.classList.toggle('is-open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false'); };
    btn.addEventListener('click', function (e) { e.stopPropagation(); set(!drop.classList.contains('is-open')); });
    var fine = window.matchMedia('(hover: hover) and (min-width: 981px)');
    var timer;
    drop.addEventListener('mouseenter', function () { if (fine.matches) { clearTimeout(timer); set(true); } });
    drop.addEventListener('mouseleave', function () { if (fine.matches) { timer = setTimeout(function () { set(false); }, 180); } });
    document.addEventListener('click', function (e) { if (!drop.contains(e.target)) { set(false); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && drop.classList.contains('is-open')) { set(false); btn.focus(); } });
  });

  // Orbit console: dispatch one task at a time to an agent and add it to the log.
  var orbit = document.querySelector('[data-orbit]');
  if (orbit && !reduceMotion) {
    var log = orbit.querySelector('[data-log]');
    var tasks = [
      ['oliver', 'Oliver', 'spotted a company with overdue accounts near your office and drafted a short introduction.', 'Waiting for your approval'],
      ['isla', 'Isla', 'received two bank statements on WhatsApp, checked them and filed them in the client folder.', 'Done, client thanked'],
      ['arthur', 'Arthur', 'categorised 44 of 47 bank transactions and flagged 3 that need a decision.', 'Ready for review'],
      ['grace', 'Grace', 'took an evening enquiry about payroll and booked a callback for 9:30 tomorrow.', 'Summary emailed to you'],
      ['ava', 'Ava', 'drafted a reminder post about the 31 January Self Assessment deadline.', 'Waiting for your approval'],
      ['isla', 'Isla', 'sent reminders to six clients who still owe year-end records.', 'Two replied within the hour'],
      ['oliver', 'Oliver', 'found four new limited companies in your area this morning and ranked them by fit.', 'Shortlist ready'],
      ['grace', 'Grace', 'answered a call during your team meeting and passed an urgent HMRC letter query to a partner.', 'Transferred with notes']
    ];
    var minutes = 10 * 60 + 5;
    var i = 0;
    var spokes = orbit.querySelectorAll('[data-spoke]');
    var nodes = orbit.querySelectorAll('[data-node]');
    var clear = function () {
      spokes.forEach(function (s) { s.classList.remove('is-live'); });
      nodes.forEach(function (n) { n.classList.remove('is-live'); });
    };
    var fmt = function (m) { var h = Math.floor(m / 60), mm = m % 60; return (h < 10 ? '0' : '') + h + ':' + (mm < 10 ? '0' : '') + mm; };
    var tick = function () {
      if (document.hidden) return;
      var t = tasks[i % tasks.length];
      clear();
      var spoke = orbit.querySelector('[data-spoke="' + t[0] + '"]');
      var node = orbit.querySelector('[data-node="' + t[0] + '"]');
      if (spoke) spoke.classList.add('is-live');
      if (node) node.classList.add('is-live');
      minutes += 7 + (i % 3) * 6;
      var li = document.createElement('li');
      li.className = 'is-new';
      var time = document.createElement('time'); time.textContent = fmt(minutes);
      var div = document.createElement('div');
      var b = document.createElement('b'); b.textContent = t[1];
      var span = document.createElement('span'); span.textContent = ' ' + t[2];
      var state = document.createElement('span'); state.className = 'state'; state.textContent = t[3];
      div.appendChild(b); div.appendChild(span); div.appendChild(state);
      li.appendChild(time); li.appendChild(div);
      log.insertBefore(li, log.firstChild);
      while (log.children.length > 3) log.removeChild(log.lastChild);
      setTimeout(function () { li.classList.remove('is-new'); }, 1600);
      i++;
    };
    setTimeout(tick, 1400);
    setInterval(tick, 4200);
  }

  // ROI calculator.
  var roi = document.querySelector('[data-roi]');
  if (roi) {
    var task = roi.querySelector('[data-roi-task]');
    var hours = roi.querySelector('[data-roi-hours]');
    var rate = roi.querySelector('[data-roi-rate]');
    var share = roi.querySelector('[data-roi-share]');
    var form = roi.querySelector('[data-roi-form]');
    var out = function (k) { return roi.querySelector('[data-out="' + k + '"]'); };
    var gbp = function (v) { return (v < 0 ? '-£' : '£') + Math.abs(Math.round(v)).toLocaleString('en-GB'); };
    var calc = function () {
      var opt = task.options[task.selectedIndex];
      var h = +hours.value, r = +rate.value, s = +share.value / 100;
      var cost = +opt.getAttribute('data-cost');
      var monthlyHours = h * 52 / 12 * s;
      var value = monthlyHours * r;
      var net = value - cost;
      out('hours').textContent = h;
      out('rate').textContent = '£' + r;
      out('share').textContent = Math.round(s * 100) + '%';
      out('value').textContent = gbp(value);
      out('hoursSaved').textContent = Math.round(monthlyHours) + ' hours';
      out('cost').textContent = gbp(cost);
      out('net').textContent = gbp(net);
      if (form) {
        form.elements.task.value = opt.textContent;
        form.elements.hours.value = h;
        form.elements.rate.value = r;
        form.elements.share.value = Math.round(s * 100);
        form.elements.monthly_value.value = gbp(value);
        form.elements.agent_cost.value = gbp(cost);
        form.elements.net.value = gbp(net);
      }
    };
    task.addEventListener('change', function () {
      share.value = task.options[task.selectedIndex].getAttribute('data-share');
      calc();
    });
    [hours, rate, share].forEach(function (el) { el.addEventListener('input', calc); });
    calc();
  }

  // Booking form: earliest date is tomorrow.
  document.querySelectorAll('[data-min-tomorrow]').forEach(function (el) {
    var d = new Date(); d.setDate(d.getDate() + 1);
    el.min = d.toISOString().slice(0, 10);
  });

  // Confirm destructive admin actions.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  document.querySelectorAll('button[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      if (!window.confirm(b.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Mailbox form: fill server settings from the chosen provider.
  var preset = document.querySelector('[data-mail-preset]');
  if (preset) {
    preset.addEventListener('change', function () {
      var o = preset.options[preset.selectedIndex];
      if (!o.value) return;
      var set = function (id, v) { var el = document.getElementById(id); if (el && v !== null) el.value = v; };
      set('m-imap', o.getAttribute('data-imap')); set('m-iport', o.getAttribute('data-imap-port')); set('m-ienc', o.getAttribute('data-imap-enc'));
      set('m-smtp', o.getAttribute('data-smtp')); set('m-sport', o.getAttribute('data-smtp-port')); set('m-senc', o.getAttribute('data-smtp-enc'));
      var focus = document.getElementById(o.value === 'other' ? 'm-imap' : 'm-pass'); if (focus) focus.focus();
    });
  }

  // Move focus to the first invalid field after a failed submit.
  var firstInvalid = document.querySelector('.is-invalid input, .is-invalid textarea, .is-invalid select');
  if (firstInvalid) {
    firstInvalid.setAttribute('aria-invalid', 'true');
    firstInvalid.focus({ preventScroll: false });
  }
})();

// Agent workspaces: copy buttons, character counts and busy states for slow AI requests.
(function () {
  'use strict';
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var el = document.getElementById(btn.getAttribute('data-copy'));
      if (!el) return;
      var done = function () { var t = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = t; }, 1500); };
      if (navigator.clipboard) { navigator.clipboard.writeText(el.value).then(done); } else { el.select(); document.execCommand('copy'); done(); }
    });
  });
  document.querySelectorAll('[data-counter]').forEach(function (ta) {
    var out = document.querySelector('[data-count-for="' + ta.id + '"]');
    if (!out) return;
    var upd = function () { out.textContent = ta.value.length + ' characters'; };
    ta.addEventListener('input', upd); upd();
  });
  document.querySelectorAll('form[data-busy]').forEach(function (f) {
    f.addEventListener('submit', function () {
      if (f.classList.contains('is-busy')) return;
      setTimeout(function () {
        f.classList.add('is-busy');
        var p = document.createElement('p'); p.className = 'busy-note'; p.setAttribute('role', 'status');
        p.textContent = f.getAttribute('data-busy'); f.appendChild(p);
      }, 0);
    });
  });
})();

/* Admin > Integrations: AI provider and model dropdowns, and "Use free Gemini models". */
(function () {
  var prov = document.querySelector('[data-ai-provider]');
  if (!prov) return;
  var defaults = { anthropic: ['claude-sonnet-5-5', 'claude-haiku-5-5'], gemini: ['gemini-3.8-flash', 'gemini-3.5-flash-lite'], openai: ['gpt-5-mini', 'gpt-5-mini'] };
  var selects = document.querySelectorAll('[data-ai-model]');
  function syncOther(sel) {
    var other = document.querySelector('[data-ai-other="' + sel.getAttribute('data-ai-model') + '"]');
    if (other) other.hidden = sel.value !== '__other';
  }
  function show(p, pickDefaults) {
    selects.forEach(function (sel, i) {
      Array.prototype.forEach.call(sel.options, function (o) {
        var op = o.getAttribute('data-provider');
        if (op) o.hidden = op !== p;
      });
      var cur = sel.options[sel.selectedIndex];
      if (pickDefaults || (cur && cur.getAttribute('data-provider') && cur.getAttribute('data-provider') !== p)) {
        sel.value = defaults[p][i];
      }
      syncOther(sel);
    });
    document.querySelectorAll('[data-ai-key]').forEach(function (el) { el.hidden = el.getAttribute('data-ai-key') !== p; });
  }
  prov.addEventListener('change', function () { show(prov.value, true); });
  selects.forEach(function (sel) { sel.addEventListener('change', function () { syncOther(sel); }); });
  var free = document.querySelector('[data-ai-free]');
  if (free) free.addEventListener('click', function () {
    prov.value = 'gemini';
    show('gemini', true);
    var key = document.getElementById('ai_key_gemini');
    if (key) key.focus();
    free.textContent = 'Free Gemini models selected: add your Gemini key, then save';
  });
  show(prov.value, false);
})();

/* Mark: fill in a suggested brand set-up from "Whose brand is this?" and "Type of business". */
(function () {
  var btn = document.querySelector('[data-brand-suggest]');
  var data = document.getElementById('brand-presets');
  if (!btn || !data) return;
  var presets = JSON.parse(data.textContent);
  var note = document.querySelector('[data-brand-suggest-note]');
  var form = btn.closest('form');
  function field(name) { return form.querySelector('[name="' + name + '"]'); }
  btn.addEventListener('click', function () {
    var type = presets.types[field('brand_type').value] || presets.types.business;
    var sector = presets.sectors[field('sector').value];
    if (!sector) { note.textContent = ' Choose your type of business first.'; field('sector').focus(); return; }
    var personal = field('brand_type').value === 'personal';
    var values = {
      industry: sector.industry,
      audience: sector.audience,
      voice: type.voice,
      avoid: [type.avoid, sector.avoid].filter(Boolean).join(' '),
      themes: personal ? type.themes : sector.themes,
      seo_keywords: sector.keywords,
      posts_per_week: String(sector.ppw || 4)
    };
    var filled = Object.keys(values).filter(function (k) { var f = field(k); return f && f.value.trim() !== '' && f.value.trim() !== values[k]; });
    if (filled.length && !window.confirm('Replace what you have already written in ' + filled.length + ' box' + (filled.length > 1 ? 'es' : '') + ' with the suggestions?')) return;
    Object.keys(values).forEach(function (k) { var f = field(k); if (f && values[k]) f.value = values[k]; });
    var plats = (personal && type.platforms.length ? type.platforms : sector.platforms) || [];
    form.querySelectorAll('input[name="platforms[]"]').forEach(function (c) { c.checked = plats.indexOf(c.value) !== -1; });
    note.textContent = ' Suggestions filled in. Check them, add your own details, then save.';
  });
})();
