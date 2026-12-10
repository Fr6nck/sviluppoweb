/* Blackout · Pannello admin — JavaScript senza dipendenze. */
(function () {
  'use strict';

  var doc = document;
  var app = doc.getElementById('app');
  if (!app) return;
  var CSRF = app.getAttribute('data-csrf');
  if (location.search && history.replaceState) history.replaceState(null, '', location.pathname + location.hash);

  var S = {
    schema: [], content: null, published: '', media: [], versions: [],
    user: app.getAttribute('data-user') || '', writable: true, mailReady: true,
    open: {}, device: 'phone', draftTimer: null, draftBusy: false, draftAgain: false, busy: false
  };
  var ACCENTS = ['#D08BE3', '#F2B880', '#9EC4F0', '#B8F2A6'];
  var TABS = [
    { id: 'contenuti', label: 'Contenuti', icon: 'edit' },
    { id: 'media', label: 'Foto', icon: 'image' },
    { id: 'versioni', label: 'Versioni', icon: 'clock' },
    { id: 'account', label: 'Account', icon: 'user' }
  ];
  var ICONS = {
    edit: '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
    image: '<rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M4 17l5-4 4 3 3-2 4 3"/>',
    clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
    user: '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 19.5c1-3.5 4-5 7-5s6 1.5 7 5"/>',
    back: '<path d="M14.5 5.5L8 12l6.5 6.5"/>',
    eye: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
    chev: '<path d="M9.5 5.5L16 12l-6.5 6.5"/>',
    up: '<path d="M6 14.5l6-6 6 6"/>',
    down: '<path d="M6 9.5l6 6 6-6"/>',
    trash: '<path d="M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    upload: '<path d="M12 16V5M7.5 9.5L12 5l4.5 4.5M5 19h14"/>',
    phone: '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/>',
    desktop: '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M9 20h6M12 17v3"/>',
    ext: '<path d="M14 5h5v5M19 5l-8 8M11 7H6v11h11v-5"/>',
    check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    grid: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>'
  };

  /* ---------- piccoli helper ---------- */
  function h(tag, attrs, kids) {
    var el = doc.createElement(tag);
    if (attrs) for (var k in attrs) {
      var v = attrs[k];
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
      else if (k === 'style') el.style.cssText = v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    if (kids != null) (Array.isArray(kids) ? kids : [kids]).forEach(function (c) {
      if (c == null || c === false) return;
      el.appendChild(typeof c === 'string' ? doc.createTextNode(c) : c);
    });
    return el;
  }
  function ic(name) {
    var s = h('span', { class: 'ic', 'aria-hidden': 'true' });
    s.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + ICONS[name] + '</svg>';
    return s;
  }
  function btn(label, cls, onclick, icon, attrs) {
    var a = { class: 'btn ' + (cls || ''), type: 'button', onclick: onclick };
    if (attrs) for (var k in attrs) a[k] = attrs[k];
    return h('button', a, [icon ? ic(icon) : null, label ? h('span', { text: label }) : null]);
  }
  function iconBtn(icon, label, onclick, cls) {
    return h('button', { class: 'ibtn ' + (cls || ''), type: 'button', 'aria-label': label, title: label, onclick: onclick }, ic(icon));
  }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function isDirty() { return JSON.stringify(S.content) !== S.published; }
  function sectionDirty(key) { return JSON.stringify(S.content[key]) !== JSON.stringify(JSON.parse(S.published)[key]); }
  function fmtDate(iso) {
    if (!iso) return '';
    var d = new Date(iso);
    if (isNaN(d)) return '';
    return d.toLocaleDateString('it-IT', { day: 'numeric', month: 'long', year: 'numeric' }) + ', ' + d.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' });
  }
  function imgUrl(src) {
    if (!src) return '';
    var m = S.media.filter(function (x) { return x.src === src; })[0];
    return '../' + src + '.jpg' + (m ? '?v=' + m.v : '');
  }
  function usedSrcs() {
    var out = {};
    (function walk(o) {
      if (o && typeof o === 'object') {
        if (typeof o.src === 'string' && o.src) out[o.src] = true;
        for (var k in o) walk(o[k]);
      }
    })(S.content);
    return out;
  }

  /* ---------- API ---------- */
  function api(action, body, isForm) {
    var opt = { method: body === undefined ? 'GET' : 'POST', headers: { 'X-CSRF': CSRF, 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
      if (isForm) opt.body = body;
      else { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    }
    return fetch('api.php?a=' + action, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, message: 'Risposta del server non valida.' }; }).then(function (j) {
        if (r.status === 401) { location.reload(); }
        if (!r.ok || !j.ok) throw new Error(j.message || 'Qualcosa non ha funzionato. Riprovate.');
        return j;
      });
    }, function () { throw new Error('Connessione assente. Controllate la rete e riprovate.'); });
  }

  /* ---------- toast e finestre ---------- */
  var toasts = h('div', { class: 'toasts', 'aria-live': 'polite' });
  function toast(msg, kind) {
    var t = h('div', { class: 'toast' + (kind ? ' toast--' + kind : ''), role: kind === 'err' ? 'alert' : 'status', text: msg });
    toasts.appendChild(t);
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 250); }, kind === 'err' ? 5200 : 2600);
  }
  function sheet(title, content, opts) {
    opts = opts || {};
    var prev = doc.activeElement;
    var wrap = h('div', { class: 'sheet' + (opts.wide ? ' sheet--wide' : '') });
    function close() { doc.removeEventListener('keydown', onKey); wrap.remove(); if (prev && prev.focus) prev.focus(); if (opts.onclose) opts.onclose(); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    var box = h('div', { class: 'sheet__box', role: 'dialog', 'aria-modal': 'true', 'aria-label': title, tabindex: '-1' }, [
      h('div', { class: 'sheet__head' }, [h('h2', { text: title }), iconBtn('close', 'Chiudi', close)]),
      h('div', { class: 'sheet__body' }, content)
    ]);
    wrap.appendChild(h('div', { class: 'sheet__scrim', onclick: close }));
    wrap.appendChild(box);
    doc.body.appendChild(wrap);
    doc.addEventListener('keydown', onKey);
    box.focus();
    return close;
  }
  function confirmSheet(title, text, okLabel, danger) {
    return new Promise(function (resolve) {
      var done = false;
      var close = sheet(title, [
        h('p', { class: 'sheet__text', text: text }),
        h('div', { class: 'sheet__actions' }, [
          btn('Annulla', 'btn--ghost', function () { close(); }),
          btn(okLabel, danger ? 'btn--danger' : 'btn--primary', function () { done = true; close(); })
        ])
      ], { onclose: function () { resolve(done); } });
    });
  }

  /* ---------- struttura della pagina ---------- */
  var elTitle = h('h1', { class: 'bar__title' });
  var elBack = iconBtn('back', 'Indietro', function () { location.hash = '#/' + route().tab; }, 'bar__back');
  var elView = h('main', { class: 'view', id: 'view', tabindex: '-1' });
  var elSide = h('nav', { class: 'side', 'aria-label': 'Navigazione' });
  var elTabs = h('nav', { class: 'tabs', 'aria-label': 'Sezioni del pannello' });
  var elPub = h('div', { class: 'pub', hidden: true });
  var elPubText = h('p', { class: 'pub__text' });
  var frame = h('iframe', { class: 'preview__frame', title: 'Anteprima della pagina' });
  var elStage = h('div', { class: 'preview__stage' }, frame);
  var elPreview = h('aside', { class: 'preview', 'aria-label': 'Anteprima' });
  var btnPublish = btn('Pubblica', 'btn--primary', publish, 'check');

  function buildShell() {
    app.innerHTML = '';
    var bar = h('header', { class: 'bar' }, [
      elBack, elTitle,
      btn('Anteprima', 'btn--soft bar__preview', function () { togglePreview(true); }, 'eye')
    ]);
    elPub.appendChild(elPubText);
    elPub.appendChild(h('div', { class: 'pub__actions' }, [btn('Annulla', 'btn--ghost', discard), btnPublish]));

    var devPhone = iconBtn('phone', 'Anteprima telefono', function () { setDevice('phone'); }, 'dev');
    var devDesk = iconBtn('desktop', 'Anteprima computer', function () { setDevice('desktop'); }, 'dev');
    devPhone.setAttribute('data-dev', 'phone'); devDesk.setAttribute('data-dev', 'desktop');
    elPreview.appendChild(h('div', { class: 'preview__bar' }, [
      h('p', { class: 'preview__label' }, [h('span', { class: 'dot', 'aria-hidden': 'true' }), 'Anteprima', h('small', { text: ' · non ancora pubblica', id: 'pv-note' })]),
      h('div', { class: 'preview__tools' }, [
        devPhone, devDesk,
        h('a', { class: 'ibtn', href: '../', target: '_blank', rel: 'noopener', 'aria-label': 'Apri il sito pubblicato', title: 'Apri il sito pubblicato' }, ic('ext')),
        iconBtn('close', 'Chiudi anteprima', function () { togglePreview(false); }, 'preview__close')
      ])
    ]));
    elPreview.appendChild(elStage);

    app.appendChild(elSide);
    app.appendChild(h('div', { class: 'col' }, [bar, elView, elPub]));
    app.appendChild(elPreview);
    app.appendChild(elTabs);
    app.appendChild(toasts);
    setDevice(window.innerWidth >= 1500 ? 'desktop' : 'phone');
  }

  function setDevice(d) {
    S.device = d;
    elStage.className = 'preview__stage preview__stage--' + d;
    [].forEach.call(elPreview.querySelectorAll('.dev'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-dev') === d ? 'true' : 'false'); });
  }
  function togglePreview(on) {
    doc.body.classList.toggle('preview-open', on);
    if (on) { loadPreview(currentAnchor()); elPreview.querySelector('.preview__close').focus(); }
  }

  /* ---------- anteprima ---------- */
  var frameLoaded = false;
  function currentAnchor() {
    var r = route();
    if (r.tab !== 'contenuti' || !r.section) return '';
    var s = S.schema.filter(function (x) { return x.key === r.section; })[0];
    return s ? s.anchor : '';
  }
  function previewVisible() { return window.innerWidth >= 1080 || doc.body.classList.contains('preview-open'); }
  function loadPreview(anchor) {
    if (!previewVisible()) return;
    var y = 0, keep = false;
    try { if (frameLoaded && frame.contentWindow && anchor === undefined) { y = frame.contentWindow.scrollY; keep = true; } } catch (e) {}
    frame.onload = function () {
      frameLoaded = true;
      try {
        var w = frame.contentWindow;
        w.document.documentElement.style.scrollBehavior = 'auto';
        if (keep) w.scrollTo(0, y);
        else if (anchor) { var el = w.document.getElementById(anchor); if (el) el.scrollIntoView(); }
      } catch (e) {}
    };
    frame.src = '../?anteprima=1&t=' + Date.now();
  }
  function scrollPreview(anchor) {
    if (!previewVisible()) return;
    if (!frameLoaded) { loadPreview(anchor); return; }
    try {
      var el = frame.contentWindow.document.getElementById(anchor || 'top');
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) { loadPreview(anchor); }
  }

  /* ---------- bozza, pubblicazione ---------- */
  function refreshStatus() {
    var dirty = isDirty();
    elPub.hidden = !dirty;
    doc.body.classList.toggle('is-dirty', dirty);
    elPubText.textContent = 'Modifiche in bozza';
    var note = doc.getElementById('pv-note');
    if (note) note.textContent = dirty ? ' · con le modifiche in corso' : ' · uguale al sito';
    [].forEach.call(doc.querySelectorAll('[data-sec]'), function (el) {
      el.classList.toggle('has-changes', sectionDirty(el.getAttribute('data-sec')));
    });
  }
  function changed() {
    refreshStatus();
    clearTimeout(S.draftTimer);
    S.draftTimer = setTimeout(saveDraft, 700);
  }
  function saveDraft() {
    clearTimeout(S.draftTimer);
    if (S.draftBusy) { S.draftAgain = true; return Promise.resolve(); }
    S.draftBusy = true;
    return api('draft', { content: S.content }).then(function () { loadPreview(); }, function (e) { toast(e.message, 'err'); })
      .then(function () { S.draftBusy = false; if (S.draftAgain) { S.draftAgain = false; return saveDraft(); } });
  }
  function publish() {
    if (S.busy) return;
    S.busy = true; btnPublish.disabled = true; btnPublish.classList.add('is-busy');
    clearTimeout(S.draftTimer);
    api('save', { content: S.content }).then(function (r) {
      S.content = r.content; S.published = JSON.stringify(r.content); S.versions = r.versions; S.media = r.media;
      toast('Pubblicato. Il sito è aggiornato.', 'ok');
      render(true); loadPreview();
    }, function (e) { toast(e.message, 'err'); }).then(function () {
      S.busy = false; btnPublish.disabled = false; btnPublish.classList.remove('is-busy');
    });
  }
  function discard() {
    confirmSheet('Annullare le modifiche?', 'Tornate ai contenuti pubblicati sul sito. Le modifiche non pubblicate andranno perse.', 'Sì, annulla', true).then(function (ok) {
      if (!ok) return;
      clearTimeout(S.draftTimer);
      api('discard', {}).then(function (r) {
        S.content = r.content; S.published = JSON.stringify(r.content);
        render(true); loadPreview(); toast('Modifiche annullate.');
      }, function (e) { toast(e.message, 'err'); });
    });
  }

  /* ---------- foto ---------- */
  function shrink(file) {
    // Riduce le foto molto grandi prima dell'invio (connessioni mobili, limiti del server).
    var MAX = 2400;
    if (!window.createImageBitmap || !/^image\/(jpeg|png|webp)$/.test(file.type)) return Promise.resolve(file);
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
      var s = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
      if (s === 1 && file.size < 3e6) return file;
      var c = doc.createElement('canvas');
      c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
      var ctx = c.getContext('2d');
      ctx.fillStyle = '#12071A'; ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (res) { c.toBlob(function (b) { res(b || file); }, 'image/jpeg', 0.9); });
    }).catch(function () { return file; });
  }
  function pickFile(cb) {
    var input = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'sr' });
    input.addEventListener('change', function () {
      var f = input.files && input.files[0];
      input.remove();
      if (!f) return;
      toast('Carico la foto…');
      shrink(f).then(function (blob) {
        var fd = new FormData();
        fd.append('file', blob, 'foto.jpg');
        return api('upload', fd, true);
      }).then(function (r) { S.media = r.media; toast('Foto caricata.', 'ok'); cb(r.image); }, function (e) { toast(e.message, 'err'); });
    });
    doc.body.appendChild(input);
    input.click();
  }
  function mediaGrid(onPick) {
    var used = usedSrcs();
    if (!S.media.length) return h('p', { class: 'empty', text: 'Nessuna foto. Caricate la prima.' });
    return h('div', { class: 'media' }, S.media.map(function (m) {
      var tile = h(onPick ? 'button' : 'div', { class: 'media__tile', type: onPick ? 'button' : null, onclick: onPick ? function () { onPick(m); } : null, 'aria-label': onPick ? 'Usa questa foto' : null }, [
        h('img', { src: '../' + m.src + '.jpg?v=' + m.v, alt: '', loading: 'lazy', width: m.w, height: m.h }),
        used[m.src] ? h('span', { class: 'media__badge', text: 'In uso' }) : null,
        h('span', { class: 'media__meta', text: m.w + ' × ' + m.h + ' · ' + (m.kb >= 1024 ? (m.kb / 1024).toFixed(1) + ' MB' : m.kb + ' KB') })
      ]);
      if (!onPick && m.deletable && !used[m.src]) {
        tile.appendChild(iconBtn('trash', 'Elimina foto', function () {
          confirmSheet('Eliminare la foto?', 'La foto viene tolta dal server. Non si può annullare.', 'Elimina', true).then(function (ok) {
            if (!ok) return;
            api('media_delete', { src: m.src, content: S.content }).then(function (r) { S.media = r.media; render(true); toast('Foto eliminata.'); }, function (e) { toast(e.message, 'err'); });
          });
        }, 'media__del'));
      }
      return tile;
    }));
  }

  /* ---------- campi ---------- */
  var uid = 0;
  function autosize(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
  function wrapField(f, id, control, extra) {
    return h('div', { class: 'f f--' + f.type }, [
      h('label', { class: 'f__label', for: id, text: f.label }),
      control,
      f.help ? h('p', { class: 'f__help', text: f.help }) : null,
      extra || null
    ]);
  }

  function renderField(f, obj, onTitle) {
    var id = 'f' + (++uid);
    var set = function (v) { obj[f.k] = v; if (onTitle) onTitle(); changed(); };

    if (f.type === 'text' || f.type === 'url') {
      return wrapField(f, id, h('input', {
        id: id, class: 'in', type: 'text', value: obj[f.k], maxlength: f.type === 'url' ? 500 : 400,
        inputmode: f.type === 'url' ? 'url' : null, autocapitalize: f.type === 'url' ? 'none' : null, spellcheck: f.type === 'url' ? 'false' : null,
        oninput: function (e) { set(e.target.value); }
      }));
    }
    if (f.type === 'textarea' || f.type === 'rich') {
      var ta = h('textarea', { id: id, class: 'in in--area', rows: f.type === 'rich' ? 2 : 3, maxlength: 5000, oninput: function (e) { autosize(e.target); set(e.target.value); } });
      ta.value = obj[f.k];
      return wrapField(f, id, ta);
    }
    if (f.type === 'number') {
      return wrapField(f, id, h('input', {
        id: id, class: 'in in--num', type: 'number', inputmode: 'decimal', value: obj[f.k], min: f.min, max: f.max, step: f.step || 'any',
        oninput: function (e) { var n = parseFloat(e.target.value); if (!isNaN(n)) set(n); }
      }));
    }
    if (f.type === 'select') {
      var sel = h('select', { id: id, class: 'in', onchange: function (e) { set(e.target.value); } },
        Object.keys(f.options).map(function (k) { return h('option', { value: k, selected: obj[f.k] === k, text: f.options[k] }); }));
      return wrapField(f, id, sel);
    }
    if (f.type === 'color') {
      var txt = h('input', { id: id, class: 'in in--hex', type: 'text', value: obj[f.k], maxlength: 7, spellcheck: 'false', autocapitalize: 'characters' });
      var pick = h('input', { class: 'swatch-pick', type: 'color', value: obj[f.k], 'aria-label': f.label + ' (selettore)' });
      var apply = function (v) { v = v.toUpperCase(); txt.value = v; pick.value = v; set(v); };
      pick.addEventListener('input', function () { apply(pick.value); });
      txt.addEventListener('input', function () { if (/^#[0-9a-fA-F]{6}$/.test(txt.value)) apply(txt.value); });
      var presets = h('div', { class: 'swatches' }, ACCENTS.map(function (c) {
        return h('button', { type: 'button', class: 'swatch', style: 'background:' + c, 'aria-label': 'Colore ' + c, title: c, onclick: function () { apply(c); } });
      }));
      return wrapField(f, id, h('div', { class: 'color' }, [pick, txt, presets]));
    }
    if (f.type === 'image') return renderImage(f, obj, id);
    if (f.type === 'strings') return renderStrings(f, obj);
    if (f.type === 'list') return renderList(f, obj);
    return h('div');
  }

  function renderImage(f, obj, id) {
    var box = h('div', { class: 'f f--image' });
    function draw() {
      var im = obj[f.k];
      box.innerHTML = '';
      box.appendChild(h('p', { class: 'f__label', text: f.label }));
      if (im.src) {
        var p = im.pos.split(' ');
        var dot = h('span', { class: 'img__dot', style: 'left:' + p[0] + ';top:' + p[1], 'aria-hidden': 'true' });
        var pic = h('div', { class: 'img__frame', style: 'aspect-ratio:' + im.w + '/' + im.h + ';max-width:' + Math.round(340 * im.w / im.h) + 'px', role: 'button', tabindex: '0', 'aria-label': 'Scegliete il punto da tenere sempre visibile' }, [
          h('img', { src: imgUrl(im.src), alt: '', width: im.w, height: im.h }), dot
        ]);
        var setPos = function (cx, cy) {
          var r = pic.getBoundingClientRect();
          var x = Math.max(0, Math.min(100, Math.round((cx - r.left) / r.width * 100)));
          var y = Math.max(0, Math.min(100, Math.round((cy - r.top) / r.height * 100)));
          im.pos = x + '% ' + y + '%'; dot.style.left = x + '%'; dot.style.top = y + '%'; changed();
        };
        pic.addEventListener('click', function (e) { setPos(e.clientX, e.clientY); });
        pic.addEventListener('keydown', function (e) {
          var d = { ArrowLeft: [-5, 0], ArrowRight: [5, 0], ArrowUp: [0, -5], ArrowDown: [0, 5] }[e.key];
          if (!d) return;
          e.preventDefault();
          var q = im.pos.split(' ').map(parseFloat);
          var x = Math.max(0, Math.min(100, q[0] + d[0])), y = Math.max(0, Math.min(100, q[1] + d[1]));
          im.pos = x + '% ' + y + '%'; dot.style.left = x + '%'; dot.style.top = y + '%'; changed();
        });
        box.appendChild(pic);
        box.appendChild(h('p', { class: 'f__help', text: 'Toccate la foto per scegliere il punto che resta sempre visibile quando viene ritagliata.' }));
      } else {
        box.appendChild(h('div', { class: 'img__empty', text: 'Nessuna foto' }));
      }
      var use = function (m) { obj[f.k] = { src: m.src, w: m.w, h: m.h, alt: im.alt, pos: '50% 50%' }; draw(); changed(); };
      box.appendChild(h('div', { class: 'img__actions' }, [
        btn('Carica foto', 'btn--soft', function () { pickFile(use); }, 'upload'),
        btn('Scegli dalle foto', 'btn--soft', function () {
          var close = sheet('Scegliete una foto', mediaGrid(function (m) { close(); use(m); }), { wide: true });
        }, 'grid')
      ]));
      if (f.k !== 'bg') {
        var aid = id + 'a';
        box.appendChild(h('label', { class: 'f__label f__label--sub', for: aid, text: 'Descrizione della foto' }));
        box.appendChild(h('input', { id: aid, class: 'in', type: 'text', value: im.alt, maxlength: 300, oninput: function (e) { obj[f.k].alt = e.target.value; changed(); } }));
        box.appendChild(h('p', { class: 'f__help', text: 'Una frase che racconta cosa si vede: serve a Google e a chi usa un lettore di schermo.' }));
      }
      if (f.help) box.appendChild(h('p', { class: 'f__help', text: f.help }));
    }
    draw();
    return box;
  }

  function moveBtns(arr, i, redraw, min, fixed, label) {
    if (fixed) return null;
    var swap = function (a, b) { var t = arr[a]; arr[a] = arr[b]; arr[b] = t; redraw(); changed(); };
    return h('span', { class: 'row-tools' }, [
      i > 0 ? iconBtn('up', 'Sposta su', function (e) { e.stopPropagation(); swap(i, i - 1); }) : h('span', { class: 'ibtn ibtn--ghost' }),
      i < arr.length - 1 ? iconBtn('down', 'Sposta giù', function (e) { e.stopPropagation(); swap(i, i + 1); }) : h('span', { class: 'ibtn ibtn--ghost' }),
      iconBtn('trash', 'Elimina ' + label, function (e) {
        e.stopPropagation();
        if (arr.length <= (min || 0)) { toast('Servono almeno ' + min + ' voci in questo elenco.', 'err'); return; }
        arr.splice(i, 1); redraw(); changed();
      }, 'ibtn--danger')
    ]);
  }

  function renderStrings(f, obj) {
    var box = h('div', { class: 'f f--list' });
    function draw(focusLast) {
      var arr = obj[f.k];
      box.innerHTML = '';
      box.appendChild(h('p', { class: 'f__label', text: f.label }));
      if (f.help) box.appendChild(h('p', { class: 'f__help', text: f.help }));
      var last;
      arr.forEach(function (v, i) {
        last = h('input', { class: 'in', type: 'text', value: v, maxlength: 300, 'aria-label': f.item + ' ' + (i + 1), oninput: function (e) { arr[i] = e.target.value; changed(); } });
        box.appendChild(h('div', { class: 'srow' }, [last, moveBtns(arr, i, draw, 0, false, f.item.toLowerCase())]));
      });
      box.appendChild(btn('Aggiungi ' + f.item.toLowerCase(), 'btn--add', function () { arr.push(''); draw(true); }, 'plus'));
      if (focusLast && last) last.focus();
    }
    draw();
    return box;
  }

  function blank(fields) {
    var o = {};
    fields.forEach(function (f) {
      o[f.k] = f.type === 'number' ? (f.min || 0) : f.type === 'select' ? Object.keys(f.options)[0] : f.type === 'color' ? '#D08BE3'
        : f.type === 'image' ? { src: '', w: 1, h: 1, alt: '', pos: '50% 50%' } : (f.type === 'strings' || f.type === 'list') ? [] : '';
    });
    return o;
  }

  function renderList(f, obj) {
    var box = h('div', { class: 'f f--list' });
    var openItem = null;
    function draw() {
      var arr = obj[f.k];
      box.innerHTML = '';
      box.appendChild(h('p', { class: 'f__label', text: f.label }));
      if (f.help) box.appendChild(h('p', { class: 'f__help', text: f.help }));
      arr.forEach(function (item, i) {
        var isOpen = openItem === item;
        var name = h('span', { class: 'item__name' });
        var setName = function () { name.textContent = item[f.titleKey] || f.item + ' ' + (i + 1); };
        setName();
        var body = h('div', { class: 'item__body', hidden: !isOpen });
        var head = h('div', { class: 'item__head' }, [
          h('button', { type: 'button', class: 'item__toggle', 'aria-expanded': isOpen ? 'true' : 'false', onclick: function () { openItem = isOpen ? null : item; draw(); } }, [
            h('span', { class: 'item__n', text: String(i + 1) }), name, h('span', { class: 'item__chev' }, ic(isOpen ? 'up' : 'down'))
          ])
        ]);
        if (isOpen) {
          f.fields.forEach(function (sf) { body.appendChild(renderField(sf, item, sf.k === f.titleKey ? setName : null)); });
          if (!f.fixed) {
            var swap = function (a, b) { var t = arr[a]; arr[a] = arr[b]; arr[b] = t; draw(); changed(); };
            body.appendChild(h('div', { class: 'item__tools' }, [
              btn('Su', 'btn--soft', function () { swap(i, i - 1); }, 'up', { disabled: i === 0, 'aria-label': 'Sposta su' }),
              btn('Giù', 'btn--soft', function () { swap(i, i + 1); }, 'down', { disabled: i === arr.length - 1, 'aria-label': 'Sposta giù' }),
              btn('Elimina', 'btn--ghost btn--del', function () {
                if (arr.length <= (f.min || 0)) { toast('Servono almeno ' + f.min + ' voci in questo elenco.', 'err'); return; }
                confirmSheet('Eliminare «' + name.textContent + '»?', 'La voce viene tolta dall’elenco. Finché non pubblicate potete ancora annullare le modifiche.', 'Elimina', true).then(function (ok) {
                  if (!ok) return;
                  arr.splice(arr.indexOf(item), 1); openItem = null; draw(); changed();
                });
              }, 'trash')
            ]));
          }
        }
        box.appendChild(h('div', { class: 'item' + (isOpen ? ' is-open' : '') }, [head, body]));
      });
      if (!f.fixed) box.appendChild(btn('Aggiungi ' + f.item.toLowerCase(), 'btn--add', function () {
        var n = blank(f.fields); arr.push(n); openItem = n; draw(); changed();
        var el = box.querySelector('.item.is-open .in'); if (el) el.focus();
      }, 'plus'));
      [].forEach.call(box.querySelectorAll('textarea'), autosize);
    }
    draw();
    return box;
  }

  /* ---------- viste ---------- */
  function route() {
    var p = location.hash.replace(/^#\/?/, '').split('/');
    var tab = TABS.some(function (t) { return t.id === p[0]; }) ? p[0] : 'contenuti';
    return { tab: tab, section: tab === 'contenuti' && p[1] ? p[1] : null };
  }

  function viewSections() {
    var warn = [];
    if (!S.writable) warn.push('La cartella «storage» non è scrivibile: le modifiche non si possono salvare. Impostate i permessi a 755 dal File Manager.');
    if (!S.mailReady) warn.push('Il modulo contatti non ha ancora un destinatario: impostate «mail_to» nel file config.php.');
    return h('div', { class: 'pad' }, [
      h('p', { class: 'lead', text: 'Scegliete la parte della pagina da modificare. Le modifiche restano in bozza finché non premete Pubblica.' }),
      warn.length ? h('div', { class: 'notice', role: 'status' }, warn.map(function (w) { return h('p', { text: w }); })) : null,
      h('div', { class: 'cards' }, S.schema.map(function (s, i) {
        return h('a', { class: 'card', href: '#/contenuti/' + s.key, 'data-sec': s.key }, [
          h('span', { class: 'card__n', text: ('0' + (i + 1)).slice(-2) }),
          h('span', { class: 'card__txt' }, [h('strong', { text: s.title }), h('small', { text: s.desc })]),
          h('span', { class: 'card__dot', title: 'Modifiche non pubblicate' }),
          ic('chev')
        ]);
      }))
    ]);
  }

  function viewEditor(sec) {
    var form = h('form', { class: 'pad editor', onsubmit: function (e) { e.preventDefault(); }, novalidate: true });
    if (sec.desc) form.appendChild(h('p', { class: 'lead', text: sec.desc + '.' }));
    sec.fields.forEach(function (f) { form.appendChild(renderField(f, S.content[sec.key])); });
    return form;
  }

  function viewMedia() {
    return h('div', { class: 'pad' }, [
      h('p', { class: 'lead', text: 'Le foto della pagina. Per cambiarne una aprite la sezione in Contenuti; qui potete caricarne di nuove ed eliminare quelle non usate.' }),
      btn('Carica una foto', 'btn--primary btn--block', function () { pickFile(function () { render(true); }); }, 'upload'),
      mediaGrid(null)
    ]);
  }

  function viewVersions() {
    return h('div', { class: 'pad' }, [
      h('p', { class: 'lead', text: 'A ogni pubblicazione viene conservata la versione precedente (le ultime 30). Potete riprenderne una, controllarla e pubblicarla di nuovo.' }),
      h('div', { class: 'vers' }, S.versions.map(function (v) {
        var title = v.original ? 'Testi originali' : fmtDate(v.at) || 'Versione salvata';
        var sub = v.original ? 'La pagina com’era alla consegna' : (v.by ? 'Pubblicata da ' + v.by : '');
        return h('div', { class: 'ver' + (v.current ? ' is-current' : '') }, [
          h('div', { class: 'ver__txt' }, [h('strong', { text: title }), sub ? h('small', { text: sub }) : null]),
          v.current ? h('span', { class: 'pill', text: 'Online ora' }) : btn('Riprendi', 'btn--soft', function () {
            confirmSheet('Riprendere questa versione?', 'I contenuti vengono caricati nell’editor come bozza: controllateli e premete Pubblica per metterli online.', 'Riprendi').then(function (ok) {
              if (!ok) return;
              api('version', { id: v.id }).then(function (r) {
                S.content = r.content; changed(); render(true);
                toast(isDirty() ? 'Versione caricata. Premete Pubblica per metterla online.' : 'È già la versione online.');
              }, function (e) { toast(e.message, 'err'); });
            });
          })
        ]);
      }))
    ]);
  }

  function viewAccount() {
    var cur = h('input', { class: 'in', type: 'password', id: 'pw0', autocomplete: 'current-password', required: true });
    var usr = h('input', { class: 'in', type: 'text', id: 'pw1', value: S.user, autocomplete: 'username', autocapitalize: 'none', spellcheck: 'false', required: true });
    var nw = h('input', { class: 'in', type: 'password', id: 'pw2', autocomplete: 'new-password', minlength: 10, required: true });
    var form = h('form', { class: 'box', onsubmit: function (e) {
      e.preventDefault();
      api('password', { current: cur.value, user: usr.value, 'new': nw.value }).then(function (r) {
        S.user = r.user; CSRF = r.csrf; cur.value = ''; nw.value = ''; toast('Credenziali aggiornate.', 'ok');
      }, function (er) { toast(er.message, 'err'); });
    } }, [
      h('h2', { text: 'Utente e password' }),
      h('div', { class: 'f' }, [h('label', { class: 'f__label', for: 'pw0', text: 'Password attuale' }), cur]),
      h('div', { class: 'f' }, [h('label', { class: 'f__label', for: 'pw1', text: 'Nome utente' }), usr]),
      h('div', { class: 'f' }, [h('label', { class: 'f__label', for: 'pw2', text: 'Nuova password' }), nw, h('p', { class: 'f__help', text: 'Almeno 10 caratteri. Gli altri dispositivi collegati dovranno rientrare.' })]),
      h('button', { class: 'btn btn--primary btn--block', type: 'submit' }, h('span', { text: 'Salva credenziali' }))
    ]);
    return h('div', { class: 'pad' }, [
      h('div', { class: 'box box--who' }, [
        h('span', { class: 'agent', 'aria-hidden': 'true' }, [h('i'), h('i')]),
        h('div', null, [h('strong', { text: S.user }), h('small', { text: 'Collegato al pannello' })])
      ]),
      h('a', { class: 'btn btn--soft btn--block', href: '../', target: '_blank', rel: 'noopener' }, [ic('ext'), h('span', { text: 'Apri il sito pubblicato' })]),
      h('div', { class: 'box' }, [
        h('h2', { text: 'Usatelo come un’app' }),
        h('p', { class: 'box__p', text: 'Sul telefono aprite il menu del browser e scegliete «Aggiungi a schermata Home»: il pannello si aprirà a tutto schermo, come un’app.' })
      ]),
      form,
      btn('Esci', 'btn--ghost btn--block', function () { api('logout', {}).then(function () { location.href = './'; }, function () { location.href = './'; }); })
    ]);
  }

  var lastKey = '';
  function render(keepScroll) {
    var r = route();
    var sec = r.section ? S.schema.filter(function (s) { return s.key === r.section; })[0] : null;
    var key = r.tab + '/' + (sec ? sec.key : '');
    var y = elView.scrollTop;
    var title = { contenuti: 'Contenuti', media: 'Foto', versioni: 'Versioni', account: 'Account' }[r.tab];
    var view = r.tab === 'media' ? viewMedia() : r.tab === 'versioni' ? viewVersions() : r.tab === 'account' ? viewAccount() : sec ? viewEditor(sec) : viewSections();

    elTitle.textContent = sec ? sec.title : title;
    doc.title = (sec ? sec.title : title) + ' · Blackout';
    elBack.hidden = !sec;
    doc.body.classList.toggle('in-editor', !!sec);
    elView.innerHTML = '';
    view.classList.add(key !== lastKey ? (sec ? 'enter-push' : 'enter-fade') : 'enter-none');
    elView.appendChild(view);
    [].forEach.call(elView.querySelectorAll('textarea'), autosize);
    elView.scrollTop = keepScroll && key === lastKey ? y : 0;

    // barra in basso (telefono) e colonna laterale (computer)
    elTabs.innerHTML = '';
    TABS.forEach(function (t) {
      elTabs.appendChild(h('a', { class: 'tab', href: '#/' + t.id, 'aria-current': t.id === r.tab ? 'page' : null }, [ic(t.icon), h('span', { text: t.label })]));
    });
    elSide.innerHTML = '';
    elSide.appendChild(h('div', { class: 'side__brand' }, [h('span', { class: 'agent', 'aria-hidden': 'true' }, [h('i'), h('i')]), h('p', null, ['BLACKOUT ', h('em', { text: 'agenti' })])]));
    TABS.forEach(function (t) {
      elSide.appendChild(h('a', { class: 'side__tab', href: '#/' + t.id, 'aria-current': t.id === r.tab && !sec ? 'page' : null }, [ic(t.icon), h('span', { text: t.label })]));
      if (t.id === 'contenuti') {
        elSide.appendChild(h('div', { class: 'side__secs' }, S.schema.map(function (s) {
          return h('a', { class: 'side__sec', href: '#/contenuti/' + s.key, 'data-sec': s.key, 'aria-current': sec && sec.key === s.key ? 'page' : null }, [h('span', { text: s.title }), h('span', { class: 'card__dot' })]);
        })));
      }
    });
    refreshStatus();
    if (key !== lastKey) {
      if (r.tab === 'contenuti') scrollPreview(sec ? sec.anchor : 'top');
      if (lastKey) elView.focus({ preventScroll: true });
    }
    lastKey = key;
  }

  /* ---------- avvio ---------- */
  window.addEventListener('hashchange', function () { render(false); });
  window.addEventListener('resize', function () { if (window.innerWidth >= 1080 && !frameLoaded) loadPreview(currentAnchor()); });
  window.addEventListener('pagehide', function () {
    if (S.draftTimer && isDirty()) {
      try { fetch('api.php?a=draft', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'X-CSRF': CSRF, 'Content-Type': 'application/json' }, body: JSON.stringify({ content: S.content }) }); } catch (e) {}
    }
  });

  api('state').then(function (r) {
    S.schema = r.schema; S.published = JSON.stringify(r.content); S.content = r.draft || clone(r.content);
    S.media = r.media; S.versions = r.versions; S.user = r.user; S.writable = r.writable; S.mailReady = r.mail_ready;
    buildShell();
    render(false);
    loadPreview(currentAnchor());
  }, function (e) {
    app.innerHTML = '';
    app.appendChild(h('div', { class: 'boot' }, [h('p', { text: e.message }), btn('Riprova', 'btn--primary', function () { location.reload(); })]));
  });
})();
