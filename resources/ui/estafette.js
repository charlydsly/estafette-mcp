/* Estafette: makes the pages smoother. Every page also works without it. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var tpl = $('template[data-words]');
  var words = tpl ? JSON.parse(tpl.content.textContent) : {};

  // Show / hide a password.
  $$('[data-toggle-password]').forEach(function (b) {
    var input = document.getElementById(b.getAttribute('data-toggle-password'));
    var label = $('span', b); var show = label.textContent;
    b.hidden = false;
    b.addEventListener('click', function () {
      var on = input.type === 'password';
      input.type = on ? 'text' : 'password';
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      label.textContent = on ? (words.hide || show) : show;
    });
  });

  // Copy buttons.
  $$('[data-copy]').forEach(function (b) {
    if (!navigator.clipboard) { return; }
    var label = $('span', b); var text = label.textContent;
    b.hidden = false;
    b.addEventListener('click', function () {
      navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
        label.textContent = b.getAttribute('data-copied');
        setTimeout(function () { label.textContent = text; }, 2000);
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
    var area = $('textarea', box), drop = $('[data-drop]', box), file = $('input[type=file]', box);
    var preview = $('[data-preview]', box), frame = $('[data-preview-frame]', box);
    var shadow = frame.attachShadow ? frame.attachShadow({ mode: 'open' }) : frame;
    var error = $('.es-field__error', box);
    var fail = function (text) { $('span', error).textContent = text; error.hidden = !text; };
    var render = function () {
      var html = area.value.trim();
      preview.hidden = html === '';
      // innerHTML never runs scripts, and the page's policy blocks inline handlers.
      shadow.innerHTML = html;
    };
    var read = function (f) {
      if (!f) { return; }
      if (f.size > 100000) { fail(words.file_too_big); return; }
      f.text().then(function (t) {
        if (t.indexOf('<') === -1) { fail(words.file_wrong); return; }
        fail(''); area.value = t; render();
      });
    };
    file.addEventListener('change', function () { read(file.files[0]); file.value = ''; });
    ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function () { drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); read(e.dataTransfer.files[0]); });
    area.addEventListener('input', render);
    $('[data-clear-signature]', box).addEventListener('click', function () { area.value = ''; render(); area.focus(); });
    render();
  });

  // Installation: one step at a time, each checked by the server.
  var root = $('[data-setup]'), form = $('[data-setup-form]');
  if (!root || !form) { return; }
  form.noValidate = true;
  var order = $$('.es-step', root).map(function (s) { return s.getAttribute('data-step'); });
  var current = null;
  var section = function (step) { return $('.es-step[data-step="' + step + '"]', root); };

  function show(step, focus) {
    current = step;
    $$('.es-step', root).forEach(function (s) { s.classList.toggle('is-current', s.getAttribute('data-step') === step); });
    var passed = true;
    $$('[data-progress]', root).forEach(function (p) {
      var here = p.getAttribute('data-progress') === step;
      if (here) { passed = false; p.setAttribute('aria-current', 'step'); } else { p.removeAttribute('aria-current'); }
      p.classList.toggle('is-done', passed && step !== 'welcome');
    });
    $('.es-progress', root).style.visibility = step === 'welcome' ? 'hidden' : '';
    if (step === 'recap') { recap(); }
    if (focus !== false) { var t = $('.es-step__title', section(step)); if (t) { t.focus(); } }
  }
  function move(delta) { show(order[Math.max(0, Math.min(order.length - 1, order.indexOf(current) + delta))]); }

  function setError(name, text) {
    var input = form.elements[name], box = document.getElementById((input && input.id ? input.id : name) + '-error');
    if (input && input.setAttribute) { if (text) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); } }
    if (box) { $('span', box).textContent = text || ''; box.hidden = !text; }
  }

  function check(step) {
    var s = section(step), status = $('[data-status]', s), button = $('[data-next]', s);
    $$('[aria-invalid]', s).forEach(function (i) { setError(i.name, ''); });
    status.className = 'es-step__status'; status.textContent = words.checking;
    button.disabled = true;
    var data = new FormData(form); data.set('check', step);
    if (step !== 'sending') { data.delete('signature_file'); }
    fetch(form.getAttribute('action'), { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        button.disabled = false; status.textContent = '';
        if (res.ok) {
          if (res.message) { status.textContent = res.message; status.classList.add('is-ok'); setTimeout(function () { move(1); }, 700); } else { move(1); }
          return;
        }
        if (res.message) { status.textContent = res.message; }
        if (res.servers) { $('[data-servers]', root).open = true; }
        if (res.step && res.step !== step) { show(res.step, false); }
        var first = null;
        Object.keys(res.errors || {}).forEach(function (name) { setError(name, res.errors[name]); first = first || form.elements[name]; });
        if (first && first.focus) { (first.length && !first.focus ? first[0] : first).focus(); }
      })
      .catch(function () { button.disabled = false; status.textContent = words.network; });
  }

  function recap() {
    var v = function (n) { var e = form.elements[n]; return e ? e.value.trim() : ''; };
    var set = function (k, t) { var d = $('[data-recap="' + k + '"]', root); if (d) { d.textContent = t; } };
    var access = $('input[name="access"]:checked', form);
    set('mailbox', v('email'));
    set('access', access ? $('.es-choice__title', access.parentNode).textContent : words.none);
    set('owner', v('owner_password') ? words.password_set : words.none);
    set('sending', (v('name') || words.none) + ', ' + (v('signature') ? words.signature : words.no_signature));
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

  // Guesses: the name from the address, the time zone from the browser.
  var email = form.elements.email, name = form.elements.name;
  if (email && name) {
    email.addEventListener('change', function () {
      if (name.value) { return; }
      var local = email.value.split('@')[0] || '';
      if (/^(contact|info|hello|bonjour|admin|mail)$/i.test(local)) { return; }
      name.value = local.split(/[._-]+/).filter(Boolean).map(function (p) { return p.charAt(0).toUpperCase() + p.slice(1); }).join(' ');
    });
  }
  var tz = $('[data-timezone]', form);
  try {
    var guess = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz && guess && root.getAttribute('data-start') === 'welcome' && $('option[value="' + guess + '"]', tz)) { tz.value = guess; }
  } catch (err) { /* keep the default */ }
  var url = form.elements.public_url, shown = $('[data-public-url]', root);
  if (url && shown) { url.addEventListener('input', function () { shown.textContent = url.value; }); }

  show(root.getAttribute('data-start') || 'welcome', root.getAttribute('data-start') !== 'welcome');
  var summary = $('[data-summary]', root); if (summary) { summary.focus(); }
})();
