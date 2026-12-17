/* Estafette: makes the pages smoother. Every page also works without it. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var tpl = $('template[data-words]');
  var words = tpl ? JSON.parse(tpl.content.textContent) : {};

  // Motion: one curve, arrivals in sequence, the card resizing smoothly. Skipped when the
  // person asked for less motion or the browser lacks Web Animations.
  var EASE = 'cubic-bezier(.22,1,.36,1)';
  var calm = !Element.prototype.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
  function arrive(card, first) {
    if (calm || !card) { return; }
    if (first) {
      card.animate([{ opacity: 0, transform: 'translateY(16px) scale(.985)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: EASE, fill: 'backwards' });
    }
    // First visit: the card lands, then its content top to bottom; the button waits for the checks, and what follows it comes after.
    // Between steps: a quicker cascade, the card being already there.
    Array.prototype.filter.call(card.children, function (c) { return c.getClientRects().length > 0; }).forEach(function (c, i) {
      var delay = first ? Math.min(160, i * 35) : Math.min(90, i * 20);
      c.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 240, delay: delay, easing: EASE, fill: 'backwards' });
    });
  }
  function resize(card, from) {
    if (calm || !card || !from) { return; }
    var to = card.offsetHeight;
    if (Math.abs(to - from) < 2) { return; }
    card.style.overflow = 'hidden';
    card.animate([{ height: from + 'px' }, { height: to + 'px' }], { duration: 550, easing: EASE })
      .onfinish = function () { card.style.overflow = ''; };
  }

  // Folding sections open and close smoothly: the section's own height animates (the card follows
  // naturally, and the page never jumps when it gets shorter), the content fades.
  $$('.es-details').forEach(function (d) {
    var summary = $('summary', d), busy = false;
    var content = function () { return Array.prototype.filter.call(d.children, function (c) { return c !== summary; }); };
    summary.addEventListener('click', function (e) {
      if (calm) { return; }
      e.preventDefault();
      if (busy) { return; }
      var card = d, from = card.offsetHeight;
      if (!d.open) {
        d.open = true; resize(card, from);
        content().forEach(function (c) { c.animate([{ opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' }], { duration: 400, delay: 80, easing: EASE, fill: 'backwards' }); });
        return;
      }
      // Measure the closed height, then animate down to it before actually closing.
      d.open = false; var to = card.offsetHeight; d.open = true;
      busy = true; d.classList.add('is-closing');
      card.style.overflow = 'hidden';
      var fades = content().map(function (c) { return c.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 180, easing: 'ease-out', fill: 'forwards' }); });
      // fill: forwards holds the closed height until the section is really closed (no flash back to full height).
      var shrink = card.animate([{ height: from + 'px' }, { height: to + 'px' }], { duration: 420, easing: EASE, fill: 'forwards' });
      shrink.onfinish = function () {
        d.open = false; d.classList.remove('is-closing'); card.style.overflow = ''; busy = false;
        shrink.cancel(); fades.forEach(function (f) { f.cancel(); });
      };
    });
  });

  // Access level: a handle that slides along the track and settles on the nearest level.
  // The radio buttons stay the real control (keyboard, screen readers, form); the handle is for the pointer.
  $$('.es-levels').forEach(function (box) {
    var radios = $$('.es-levels__input', box), track = $('.es-levels__track', box);
    if (!radios.length || !track) { return; }
    var range = document.createElement('input');
    range.type = 'range'; range.min = 1; range.max = radios.length; range.step = 'any';
    range.className = 'es-levels__range'; range.tabIndex = -1; range.setAttribute('aria-hidden', 'true');
    track.appendChild(range);
    box.classList.add('is-slider');
    var tween = 0;
    var paint = function (v) { box.style.setProperty('--p', ((v - 1) / (radios.length - 1)).toFixed(4)); };
    var pick = function (v) {
      var r = radios[Math.round(v) - 1];
      if (r && !r.checked) { r.checked = true; }
    };
    var glide = function (to) {
      cancelAnimationFrame(tween);
      var from = parseFloat(range.value), start = performance.now(), d = calm ? 0 : 320;
      var step = function (now) {
        var t = d ? Math.min(1, (now - start) / d) : 1, k = 1 - Math.pow(1 - t, 3), v = from + (to - from) * k;
        range.value = v; paint(v);
        if (t < 1) { tween = requestAnimationFrame(step); }
      };
      tween = requestAnimationFrame(step);
    };
    var at = 1; radios.forEach(function (r, i) { if (r.checked) { at = i + 1; } });
    range.value = at; paint(at);
    range.addEventListener('pointerdown', function () { cancelAnimationFrame(tween); box.classList.remove('is-hinting'); box.classList.add('is-dragging'); });
    range.addEventListener('input', function () { var v = parseFloat(range.value); paint(v); pick(v); });
    range.addEventListener('change', function () { box.classList.remove('is-dragging'); glide(Math.round(parseFloat(range.value))); });
    radios.forEach(function (r, i) { r.addEventListener('change', function () { if (r.checked) { glide(i + 1); } }); });

    // On arrival, the handle nudges right and back once, to show that it slides.
    var hinted = false;
    var hint = function () {
      if (hinted || calm || box.getClientRects().length === 0) { return; }
      hinted = true;
      var base = parseFloat(range.value), dir = base < radios.length ? 1 : -1, start = null;
      box.classList.add('is-hinting');
      setTimeout(function () {
        var step = function (now) {
          if (start === null) { start = now; }
          var t = Math.min(1, (now - start) / 1100);
          // out and back twice, the second smaller; never far enough to change the level
          var off = Math.abs(Math.sin(t * Math.PI * 2)) * (t < .5 ? .32 : .14);
          range.value = base + off * dir; paint(parseFloat(range.value));
          if (t < 1) { tween = requestAnimationFrame(step); } else { range.value = base; paint(base); box.classList.remove('is-hinting'); }
        };
        tween = requestAnimationFrame(step);
      }, 700);
    };
    var holder = box.closest('.es-step');
    if (holder && window.MutationObserver) {
      new MutationObserver(function () { if (holder.classList.contains('is-current')) { hint(); } }).observe(holder, { attributes: true, attributeFilter: ['class'] });
    }
    hint();
  });

  // Show / hide a password.
  $$('[data-toggle-password]').forEach(function (b) {
    var input = document.getElementById(b.getAttribute('data-toggle-password'));
    var label = $('span', b); var show = label.textContent;
    b.hidden = false;
    b.setAttribute('aria-controls', input.id);
    b.addEventListener('click', function () {
      var on = input.type === 'password';
      input.type = on ? 'text' : 'password';
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      label.textContent = on ? document.body.dataset.hidePassword : show;
    });
  });

  // Copy buttons.
  $$('[data-copy]').forEach(function (b) {
    if (!navigator.clipboard) { return; }
    var label = $('span', b); var text = label.textContent;
    var guide = b.closest('.es-guide');
    label.setAttribute('aria-live', 'polite');
    b.hidden = false;
    b.addEventListener('click', function () {
      var notice = guide && $('.es-copy-note', guide);
      if (notice) { notice.remove(); }
      navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
        label.textContent = b.getAttribute('data-copied');
        b.classList.remove('is-copied'); void b.offsetWidth; b.classList.add('is-copied');
        setTimeout(function () { label.textContent = text; b.classList.remove('is-copied'); }, 2000);
      }).catch(function () {
        var value = $('.es-copy__value', b.parentNode);
        var range = document.createRange();
        range.selectNodeContents(value);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        if (guide) {
          var hint = document.createElement('p');
          hint.className = 'es-copy-note';
          hint.setAttribute('role', 'status');
          hint.textContent = guide.dataset.copyFailed;
          b.parentNode.after(hint);
        }
      });
    });
  });

  // "At least 12 characters", ticked as you type.
  $$('[data-rule="length"]').forEach(function (rule) {
    var input = $('input', rule.closest('.es-field'));
    var update = function () { rule.classList.toggle('is-ok', input.value.length >= 12); };
    input.addEventListener('input', update); update();
  });

  // Signature: drop or choose an .html file, or paste; preview in a closed box.
  $$('[data-signature]').forEach(function (box) {
    var area = $('#signature', box), drop = $('[data-drop]', box), file = $('input[type=file]', box);
    var preview = $('[data-preview]', box), frame = $('[data-preview-frame]', box);
    var shadow = frame.attachShadow ? frame.attachShadow({ mode: 'open' }) : frame;
    var error = $('.es-field__error', box);
    var fail = function (text) { $('span', error).textContent = text; error.hidden = !text; };
    var simple = $('#signature-simple', box), formatted = false;
    $('[data-simple]', box).hidden = false;
    function encode(text) {
      var temp = document.createElement('div');
      temp.textContent = text;
      return temp.innerHTML.replace(/\r?\n/g, '<br>');
    }
    function render(event) {
      var html = area.value.trim();
      preview.hidden = html === '';
      // Parse in an inert template. Only copy basic formatting, never URLs, styles or active elements.
      var tpl = document.createElement('template');
      tpl.innerHTML = html;
      $$('script,style,title,template,object,iframe,svg,form', tpl.content).forEach(function (n) { n.remove(); });
      $$('*', tpl.content).reverse().forEach(function (n) {
        if (!/^(BR|P|DIV|STRONG|B|I|EM|U|SPAN|TABLE|TR|TD|TBODY|SMALL|HR)$/.test(n.tagName)) {
          n.replaceWith.apply(n, Array.from(n.childNodes));
        } else {
          Array.from(n.attributes).forEach(function (a) { n.removeAttribute(a.name); });
        }
      });
      shadow.replaceChildren(tpl.content);
      if (!event || event.target !== simple) {
        var copy = document.createElement('div');
        Array.from(shadow.childNodes).forEach(function (n) { copy.appendChild(n.cloneNode(true)); });
        $$('br', copy).forEach(function (n) { n.replaceWith('\n'); });
        $$('p,div,tr', copy).forEach(function (n) { n.append('\n'); });
        simple.value = copy.textContent.trim();
        formatted = encode(simple.value) !== html;
      }
    }
    simple.addEventListener('input', function (e) {
      if (formatted && !window.confirm(simple.dataset.replace)) { render(); return; }
      formatted = false;
      area.value = encode(simple.value);
      fail('');
      render(e);
    });
    $$('[data-mode]', box).forEach(function (button) {
      button.addEventListener('click', function () {
        frame.classList.toggle('is-dark', button.dataset.mode === 'dark');
        $$('[data-mode]', box).forEach(function (b) { b.setAttribute('aria-pressed', String(b === button)); });
      });
    });
    var read = function (f) {
      if (!f) { return; }
      if (f.size > 100000) { fail(error.dataset.size); return; }
      f.text().then(function (t) {
        if (t.indexOf('<') === -1) { fail(error.dataset.type); return; }
        fail(''); area.value = t; area.dispatchEvent(new Event('input', { bubbles: true }));
      });
    };
    file.addEventListener('change', function () { read(file.files[0]); file.value = ''; });
    ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function () { drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); read(e.dataTransfer.files[0]); });
    area.addEventListener('input', render);
    $('[data-clear-signature]', box).addEventListener('click', function () { area.value = ''; area.dispatchEvent(new Event('input', { bubbles: true })); simple.focus(); });
    render();
  });

  // Settings: the menu on the left shows one section at a time. Opens on the section named in the
  // address, else the one that has just been saved or has an error, else the first one.
  // Keep the intended section through the password prompt and its redirect.
  var login = $('input[name="action"][value="login"],input[name="action"][value="reset"]');
  if (login && /^#[a-z]+$/.test(location.hash)) {
    login.form.setAttribute('action', 'settings' + location.hash);
  }

  var panel = $('[data-settings]');
  if (panel) {
    // Use server time for the countdown, browser time zone for the absolute deadline.
    var startedAt = Date.now();
    $$('.es-deadline', panel).forEach(function (label) {
      var time = $('time', label), expires = Date.parse(time.dateTime);
      var remaining = expires - Number(label.dataset.now) * 1000;
      var local = new Date(expires).toLocaleTimeString(document.documentElement.lang);
      function tick() {
        var seconds = Math.ceil((remaining - (Date.now() - startedAt)) / 1000);
        if (seconds <= 0) {
          label.textContent = label.dataset.expired;
          var form = label.closest('.es-decision');
          if (form) { $$('button', form).forEach(function (b) { b.disabled = true; }); }
          return;
        }
        time.textContent = local + ' · ' + Math.floor(seconds / 60) + ' min ' + String(seconds % 60).padStart(2, '0') + ' s';
        setTimeout(tick, 1000);
      }
      tick();
    });
    var recipients = $('#recipients', panel);
    if (recipients) {
      recipients.addEventListener('input', function () {
        $('input[name="scope"][value="list"]', panel).checked = true;
      });
    }
    var parts = $$('.es-settings__section', panel), links = $$('.es-nav__link', panel);
    var picker = $('.es-section-picker', panel), active = null;
    function navigate(first) {
      var hash = location.hash.slice(1);
      var next = parts.find(function (part) { return part.id === hash; });
      // Skip links and field anchors must not hide the current section.
      if (!next && hash && active) { return; }
      next = next || document.getElementById(panel.dataset.initial) || parts[0];
      if (next === active) { return; }
      parts.forEach(function (part) { part.classList.toggle('is-current', part === next); });
      links.forEach(function (link) {
        if (link.dataset.section === next.id) { link.setAttribute('aria-current', 'page'); }
        else { link.removeAttribute('aria-current'); }
      });
      picker.value = next.id;
      $$('.es-lang__link').forEach(function (link) {
        link.setAttribute('href', link.getAttribute('href').split('#')[0] + '#' + next.id);
      });
      active = next;
      arrive(next, first);
      if (!first) {
        $('.es-step__title', next).focus({ preventScroll: true });
        panel.scrollIntoView({ block: 'start' });
      }
    }
    function go(id) {
      if (location.hash !== '#' + id) { history.pushState(null, '', '#' + id); }
      navigate(false);
    }
    $$('a[href^="#"]', panel).forEach(function (link) {
      link.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
        if (!parts.some(function (part) { return '#' + part.id === link.hash; })) { return; }
        e.preventDefault();
        go(link.hash.slice(1));
      });
    });
    picker.addEventListener('change', function () { go(picker.value); });
    window.addEventListener('hashchange', function () { navigate(false); });
    panel.classList.add('is-ready');
    navigate(true);

    // Independent forms share one document. Saving one reloads all of them.
    var dirty = new Set();
    function changed(e) {
      var owner = e.target.form;
      if (owner && owner.classList.contains('es-settings__form')) { dirty.add(owner); }
    }
    panel.addEventListener('input', changed);
    panel.addEventListener('change', changed);
    panel.addEventListener('submit', function (e) {
      if (Array.from(dirty).some(function (f) { return f !== e.target; })
          && !window.confirm(panel.dataset.discard)) { e.preventDefault(); }
    });
  }

  // Installation: one step at a time, each checked by the server.
  var root = $('[data-setup]'), form = $('[data-setup-form]');
  if (!root || !form) { return; }
  form.noValidate = true;
  var order = $$('.es-step', root).map(function (s) { return s.getAttribute('data-step'); });
  var current = null, furthest = -1;
  var section = function (step) { return $('.es-step[data-step="' + step + '"]', root); };

  function show(step, focus, first) {
    var was = current ? section(current) : null, from = was ? was.offsetHeight : 0;
    current = step;
    revision++;
    $$('.es-step', root).forEach(function (s) { s.classList.toggle('is-current', s.getAttribute('data-step') === step); });
    progress(step);
    var wasWelcome = root.classList.contains('is-welcome');
    root.classList.toggle('is-welcome', step === 'welcome');
    // Leaving the welcome card: the wide panel (menu + step) comes in as a whole.
    var panel = form;
    if (!calm && panel && step !== 'welcome' && (wasWelcome || first)) {
      panel.animate([{ opacity: 0, transform: 'translateY(16px) scale(.985)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: EASE, fill: 'backwards' });
      was = null;
    }

    if (step === 'recap') { recap(); }
    var card = section(step);
    if (card !== was) { if (was) { resize(card, from); } arrive(card, first); }
    if (focus !== false && card.getBoundingClientRect().top < 0) { form.scrollIntoView(); }
    if (focus !== false) { var t = $('.es-step__title', card); if (t) { t.focus({ preventScroll: true }); } }
  }
  function progress(step) {
    // The menu remembers the furthest step reached: going back keeps the later ones ticked and reachable.
    var items = $$('[data-progress]', root), at = -1;
    items.forEach(function (p, i) { if (p.getAttribute('data-progress') === step) { at = i; } });
    if (step === 'recap') { at = items.length; }
    furthest = Math.max(furthest, at);
    items.forEach(function (p, i) {
      if (i === at) { p.setAttribute('aria-current', 'step'); } else { p.removeAttribute('aria-current'); }
      p.classList.toggle('is-done', i !== at && i < furthest);
      var link = $('button', p); if (link) { link.disabled = i === at || i > furthest; }
    });
  }
  function move(delta) { show(order[Math.max(0, Math.min(order.length - 1, order.indexOf(current) + delta))]); }

  function setError(name, text) {
    var input = form.elements[name], box = document.getElementById((input && input.id ? input.id : name) + '-error');
    if (input && input.setAttribute) { if (text) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); } }
    if (box) { $('span', box).textContent = text || ''; box.hidden = !text; }
  }

  var revision = 0;
  form.addEventListener('input', function (e) {
    if (e.target.closest('[data-step="mailbox"]')) { $('[data-imap-ok]', form).hidden = true; }
    if (current !== 'recap') {
      furthest = -1;
      progress(current);
    }
    revision++;
  });
  function check(step) {
    var started = revision;
    var s = section(step), status = $('[data-status]', s), button = $('[data-next]', s);
    $$('[aria-invalid]', s).forEach(function (i) { setError(i.name, ''); });
    status.className = 'es-step__status'; status.textContent = words.checking;
    if (button.disabled) { return; }
    button.disabled = true;
    var data = new FormData(form); data.set('check', step);
    data.delete('signature_file');
    data.delete('signature');
    fetch(form.getAttribute('action'), { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        button.disabled = false; status.textContent = '';
        if (started !== revision) { return; }
        if (res.ok) {
          if (step === 'mailbox') { $('[data-imap-ok]', form).hidden = false; }
          move(1);
          return;
        }
        if (res.message || res.detail) { status.textContent = res.message || res.detail; }
        if (res.servers) { $('[data-servers]', root).open = true; }
        if (res.step && res.step !== step) { show(res.step, false); }
        var first = null;
        Object.keys(res.errors || {}).forEach(function (name) { setError(name, res.errors[name]); first = first || form.elements[name]; });
        if (first) {
          var field = first.focus ? first : first[0];
          if (field) {
            var details = field.closest('details');
            if (details) { details.open = true; }
            field.focus();
          }
        }
      })
      .catch(function () { button.disabled = false; status.textContent = words.network; });
  }

  function recap() {
    var v = function (n) { var e = form.elements[n]; return e ? e.value.trim() : ''; };
    var set = function (k, t) { var d = $('[data-recap="' + k + '"]', root); if (d) { d.textContent = t; } };
    var access = $('input[name="access"]:checked', form);
    set('mailbox', v('email'));
    var accessLabel = access ? document.querySelector('label[for="' + access.id + '"]') : null;
    var accessName = accessLabel ? ($('.es-levels__name', accessLabel) || $('.es-choice__title', accessLabel)) : null;
    set('access', accessName ? accessName.textContent : words.none);
    set('owner', v('owner_password') ? words.password_set : words.none);

  }

  form.addEventListener('submit', function (e) {
    if (current !== 'recap') { e.preventDefault(); check(current); return; }
    $('[data-install]', root).disabled = true;
    $('[data-status]', section('recap')).textContent = words.installing;
  });
  $$('[data-back]', root).forEach(function (b) { b.addEventListener('click', function () { move(-1); }); });
  $$('[data-goto]', root).forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-goto')); }); });
  var start = $('.es-step--welcome [data-next]', root);
  if (start) { start.addEventListener('click', function () { show('code'); }); }

  // Keep the optional sender name empty unless the owner supplies it.
  var tz = $('[data-timezone]', form);
  try {
    var guess = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz && guess && root.getAttribute('data-start') === 'welcome' && $('option[value="' + guess + '"]', tz)) { tz.value = guess; }
  } catch (err) { /* keep the default */ }
  var url = form.elements.public_url, shown = $('[data-public-url]', root);
  if (url && shown) { url.addEventListener('input', function () { shown.textContent = url.value; }); }

  show(root.getAttribute('data-start') || 'welcome', root.getAttribute('data-start') !== 'welcome', true);
  var summary = $('[data-summary]', root);
  if (summary) {
    // The full POST clears secrets. Resume from the code before revisiting later fields.
    $$('a', summary).forEach(function (a) { a.replaceWith(a.textContent); });
    summary.focus();
  }
})();
