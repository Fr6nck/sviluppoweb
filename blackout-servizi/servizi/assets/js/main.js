/* Blackout — Servizi su misura · interazioni (JavaScript vanilla, nessuna libreria) */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var $ = function (s, ctx) { return (ctx || doc).querySelector(s); };
  var $$ = function (s, ctx) { return Array.prototype.slice.call((ctx || doc).querySelectorAll(s)); };

  var reduceMotion = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ------------------------------------------------------------------
   * 0. Logo: l'agente si guarda intorno da solo; con il mouse segue il cursore.
   * ------------------------------------------------------------------ */
  var agent = $('.logo__agent');
  if (agent && !reduceMotion && window.matchMedia && matchMedia('(pointer: fine)').matches) {
    var idle;
    window.addEventListener('pointermove', function (e) {
      var r = agent.getBoundingClientRect();
      var dx = e.clientX - (r.left + r.width / 2);
      var dy = e.clientY - (r.top + r.height / 2);
      var d = Math.sqrt(dx * dx + dy * dy) || 1;
      var k = Math.min(1, d / 160);
      agent.style.setProperty('--px', (dx / d * 2.5 * k).toFixed(2) + 'px');
      agent.style.setProperty('--py', (dy / d * 2.5 * k).toFixed(2) + 'px');
      agent.classList.add('is-tracking');
      clearTimeout(idle);
      idle = setTimeout(function () { agent.classList.remove('is-tracking'); }, 2500);
    }, { passive: true });
  }

  /* ------------------------------------------------------------------
   * 1. Servizi: righe apribili, una alla volta (la prima aperta di default).
   *    Il pannello passa da display:none a visibile, quindi l'animazione
   *    .px dell'icona a pixel riparte e si compone quadratino per quadratino.
   * ------------------------------------------------------------------ */
  var rows = $$('.pillars .row');
  function setRow(btn, open) {
    var panel = doc.getElementById(btn.getAttribute('aria-controls'));
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.classList.toggle('is-open', open);
    $('.row__sign', btn).textContent = open ? '−' : '+';
    if (panel) panel.hidden = !open;
  }
  rows.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var wasOpen = btn.getAttribute('aria-expanded') === 'true';
      rows.forEach(function (b) { setRow(b, false); });
      if (!wasOpen) setRow(btn, true);
    });
  });

  /* ------------------------------------------------------------------
   * 2. FAQ ad accordion (la prima aperta di default).
   * ------------------------------------------------------------------ */
  var faqs = $$('.faq__q');
  function setFaq(btn, open) {
    var item = btn.closest('.faq__item');
    var ans = doc.getElementById(btn.getAttribute('aria-controls'));
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    item.classList.toggle('is-open', open);
    $('.faq__icon', btn).textContent = open ? '−' : '+';
    if (ans) ans.hidden = !open;
  }
  faqs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var wasOpen = btn.getAttribute('aria-expanded') === 'true';
      faqs.forEach(function (b) { setFaq(b, false); });
      if (!wasOpen) setFaq(btn, true);
    });
  });

  /* ------------------------------------------------------------------
   * 3. Obiettivi: scelta multipla. Ogni pulsante si accende e si spegne da solo;
   *    i valori scelti finiscono in campi hidden obiettivi[] dentro #obiettivi.
   * ------------------------------------------------------------------ */
  function bindGoals(scope) {
    var goals = $$('.goal', scope);
    var box = $('#obiettivi', scope);
    function sync() {
      if (!box) return;
      box.textContent = '';
      goals.forEach(function (o) {
        if (o.getAttribute('aria-pressed') !== 'true') return;
        var input = doc.createElement('input');
        input.type = 'hidden';
        input.name = 'obiettivi[]';
        input.value = o.getAttribute('data-value');
        box.appendChild(input);
      });
    }
    goals.forEach(function (g) {
      g.addEventListener('click', function () {
        g.setAttribute('aria-pressed', g.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
        sync();
      });
    });
    sync();
  }
  bindGoals(doc);

  /* ------------------------------------------------------------------
   * Pannello cliente in azione: le schermate si alternano da sole mentre
   * la sezione è visibile; un tocco su una voce ferma l'alternanza.
   * ------------------------------------------------------------------ */
  (function () {
    var pn = doc.querySelector('[data-panel]');
    if (!pn) return;
    var tabs = pn.querySelectorAll('.pn-tab');
    var views = pn.querySelectorAll('.pn__view');
    var navs = pn.querySelectorAll('.pn__nav');
    var cur = 0;
    function show(n, focus) {
      cur = (n + tabs.length) % tabs.length;
      for (var i = 0; i < tabs.length; i++) {
        var on = i === cur;
        tabs[i].classList.toggle('is-on', on);
        tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
        tabs[i].tabIndex = on ? 0 : -1;
        if (views[i]) views[i].classList.toggle('is-active', on);
      }
      var nv = views[cur] ? parseInt(views[cur].getAttribute('data-nav'), 10) : -1;
      for (var j = 0; j < navs.length; j++) navs[j].classList.toggle('is-on', j === nv);
      var row = tabs[cur].parentNode;
      if (row.scrollWidth > row.clientWidth) row.scrollLeft = tabs[cur].offsetLeft - row.offsetLeft - 16;
      if (focus) tabs[cur].focus();
    }
    function hold() { pn.classList.add('is-held'); pn.classList.remove('is-playing'); }
    for (var i = 0; i < tabs.length; i++) {
      (function (i) {
        tabs[i].addEventListener('click', function () { hold(); show(i); });
      })(i);
    }
    pn.querySelector('.pn__tabs').addEventListener('keydown', function (ev) {
      var d = ev.key === 'ArrowDown' || ev.key === 'ArrowRight' ? 1 : ev.key === 'ArrowUp' || ev.key === 'ArrowLeft' ? -1 : 0;
      if (!d) return;
      ev.preventDefault(); hold(); show(cur + d, true);
    });
    pn.addEventListener('animationend', function (ev) {
      if (ev.animationName === 'pn-prog' && pn.classList.contains('is-playing')) show(cur + 1);
    });
    if (reduceMotion || !('IntersectionObserver' in window)) { pn.classList.add('is-held'); return; }
    new IntersectionObserver(function (entries) {
      if (pn.classList.contains('is-held')) return;
      pn.classList.toggle('is-playing', entries[0].isIntersecting);
    }, { threshold: 0.35 }).observe(pn);
  })();

  /* ------------------------------------------------------------------
   * 4. Feed "Attività in corso" + contatori: un tick ogni 2,6 s.
   *    Stessa logica del design:
   *    righe = FEED[(tick + 10 - k) % n] con opacità 1 / 0,7 / 0,45
   *    contatori = ⌊partenza + tick · passo⌋ (valori in data-start / data-step)
   * ------------------------------------------------------------------ */
  var feedEl = $('#feed');
  var FEED = [];
  try { FEED = JSON.parse(feedEl.getAttribute('data-feed')) || []; } catch (e) { FEED = []; }
  var OPAC = [1, 0.7, 0.45];
  var counters = doc.querySelectorAll('[data-counter]');
  var tick = 0;

  function feedRow(item, k) {
    var row = doc.createElement('div');
    row.className = 'feed__row';
    row.style.opacity = OPAC[k];
    var inner = doc.createElement('div');
    inner.className = 'fade feed__item';
    var bot = doc.createElement('span');
    bot.className = 'feed__bot';
    bot.setAttribute('aria-hidden', 'true');
    bot.style.background = item.c;
    bot.appendChild(doc.createElement('span'));
    bot.appendChild(doc.createElement('span'));
    var text = doc.createElement('span');
    text.className = 'feed__text';
    var who = doc.createElement('span');
    who.textContent = item.who;
    text.appendChild(who);
    text.appendChild(doc.createTextNode(' ' + item.t));
    inner.appendChild(bot);
    inner.appendChild(text);
    row.appendChild(inner);
    return row;
  }

  function render() {
    if (feedEl && FEED.length) {
      var frag = doc.createDocumentFragment();
      for (var k = 0; k < 3; k++) frag.appendChild(feedRow(FEED[(tick + 10 - k) % FEED.length], k));
      feedEl.replaceChildren ? feedEl.replaceChildren(frag) : (feedEl.innerHTML = '', feedEl.appendChild(frag));
    }
    for (var i = 0; i < counters.length; i++) {
      var start = parseFloat(counters[i].getAttribute('data-start')) || 0;
      var step = parseFloat(counters[i].getAttribute('data-step')) || 0;
      counters[i].textContent = Math.floor(start + tick * step);
    }
  }
  setInterval(function () { tick++; render(); }, 2600);

  /* ------------------------------------------------------------------
   * 5. Fallback reveal allo scroll dove animation-timeline non esiste
   *    (la classe .no-sdt viene messa nell'<head>).
   * ------------------------------------------------------------------ */
  if (root.classList.contains('no-sdt')) {
    var targets = $$('.rv, .wd, .st, .fl, .rd');
    if (reduceMotion || !('IntersectionObserver' in window)) {
      targets.forEach(function (el) { el.classList.add('in'); });
    } else {
      var make = function (margin, threshold) {
        return new IntersectionObserver(function (entries, obs) {
          entries.forEach(function (en) {
            if (en.isIntersecting) { en.target.classList.add('in'); obs.unobserve(en.target); }
          });
        }, { rootMargin: margin, threshold: threshold });
      };
      var ioBlock = make('0px 0px -8% 0px', 0);     // .rv, .st
      var ioWord = make('0px 0px -40% 0px', 0);     // .wd: parola per parola mentre si scorre
      var ioLine = make('0px 0px -30% 0px', 0);     // .fl, .rd: linea del metodo
      $$('.stripes .st').forEach(function (el, i) { el.style.transitionDelay = (i * 0.08) + 's'; });
      targets.forEach(function (el) {
        if (el.classList.contains('wd')) ioWord.observe(el);
        else if (el.classList.contains('fl') || el.classList.contains('rd')) ioLine.observe(el);
        else ioBlock.observe(el);
      });
    }
  }

  /* ------------------------------------------------------------------
   * 6. Modulo preventivo: invio con fetch a send.php, senza ricaricare.
   * ------------------------------------------------------------------ */
  var wrap = $('#form-wrap');
  var form = $('#form');
  if (!wrap || !form || !window.fetch || !window.FormData) return;

  var tplOk = $('#tpl-ok');
  var tplErr = $('#tpl-err');
  var REQUIRED = { nome: 'nome e cognome', azienda: "l'azienda", email: "l'email aziendale" };

  function showMsg(text) {
    var m = $('#form-msg', form);
    m.textContent = text;
    m.hidden = !text;
  }

  function markInvalid(fields) {
    $$('[aria-invalid]', form).forEach(function (el) { el.removeAttribute('aria-invalid'); });
    var consent = $('.consent', form);
    consent.classList.remove('is-invalid');
    var first = null;
    Object.keys(fields).forEach(function (name) {
      var el = form.elements[name];
      if (!el) return;
      if (name === 'privacy') consent.classList.add('is-invalid');
      el.setAttribute('aria-invalid', 'true');
      if (!first) first = el;
    });
    if (first) first.focus();
  }

  function validate() {
    var errs = {};
    Object.keys(REQUIRED).forEach(function (n) {
      if (!form.elements[n].value.trim()) errs[n] = 'Inserite ' + REQUIRED[n] + '.';
    });
    var em = form.elements.email.value.trim();
    if (em && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(em)) errs.email = "L'indirizzo email non sembra valido.";
    if (!form.elements.privacy.checked) errs.privacy = "Serve il consenso all'informativa sulla privacy.";
    return errs;
  }

  function swap(tpl, message) {
    var node = tpl.content.firstElementChild.cloneNode(true);
    if (message) {
      var p = $('[data-msg]', node);
      if (p) p.textContent = message;
    }
    form.hidden = true;
    wrap.appendChild(node);
    var back = $('[data-back]', node);
    if (back) {
      back.addEventListener('click', function () {
        node.parentNode.removeChild(node);
        form.hidden = false;
        var sb = $('[type="submit"]', form);
        if (sb) sb.focus();
      });
    }
    node.focus({ preventScroll: true });
    var top = wrap.getBoundingClientRect().top + window.pageYOffset - 120;
    window.scrollTo({ top: top, behavior: 'smooth' });
  }

  form.addEventListener('input', function (ev) {
    if (ev.target.getAttribute('aria-invalid')) ev.target.removeAttribute('aria-invalid');
  });

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var errs = validate();
    var keys = Object.keys(errs);
    if (keys.length) {
      markInvalid(errs);
      showMsg(keys.map(function (k) { return errs[k]; }).join(' '));
      return;
    }
    markInvalid({});
    showMsg('');
    var btn = $('[type="submit"]', form);
    btn.disabled = true;

    fetch(form.getAttribute('action'), {
      method: 'POST',
      body: new FormData(form),
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' },
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().catch(function () { return { ok: false, message: '' }; }).then(function (data) {
        return { status: res.status, data: data || {} };
      });
    }).then(function (r) {
      btn.disabled = false;
      if (r.data.ok) {
        form.reset();
        swap(tplOk);
      } else if (r.status === 422 && r.data.errors) {
        markInvalid(r.data.errors);
        showMsg(r.data.message || Object.keys(r.data.errors).map(function (k) { return r.data.errors[k]; }).join(' '));
      } else {
        swap(tplErr, r.data.message);
      }
    }).catch(function () {
      btn.disabled = false;
      swap(tplErr, 'Connessione non riuscita. Controllate la rete e riprovate.');
    });
  });

  /* ------------------------------------------------------------------
   * Footer: la fascia di quadratini segue il cursore.
   * I quadratini vicini al puntatore si sollevano (più vicino = più in alto)
   * e l'agent smette di passeggiare per mettersi sopra il cursore.
   * Quando il puntatore esce, tutto torna all'animazione normale.
   * ------------------------------------------------------------------ */
  (function () {
    var band = $('.footer__band');
    var grid = band && $('.footer__pixels', band);
    if (!grid || !window.PointerEvent) return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    var footer = band.closest('.footer') || band;
    var cells = $$('span', grid).filter(function (c) { return c.parentNode === grid; });
    var COLS = 36, RADIUS = 3.4;      // raggio d'azione, in celle
    var lifts = [], px = 0, py = 0, raf = 0, live = false, leaveTimer = 0;

    function draw() {
      raf = 0;
      var r = grid.getBoundingClientRect();
      var size = r.width / COLS;
      for (var i = 0; i < cells.length; i++) {
        var cx = r.left + (i % COLS + 0.5) * size;
        var cy = r.top + (Math.floor(i / COLS) + 0.5) * size;
        var d = Math.sqrt((cx - px) * (cx - px) + (cy - py) * (cy - py)) / size;
        var v = live && d < RADIUS ? Math.round((1 - d / RADIUS) * 100) / 100 : 0;
        if (v !== (lifts[i] || 0)) { lifts[i] = v; cells[i].style.setProperty('--lift', v); }
      }
      if (live) band.style.setProperty('--ax', Math.max(0, Math.min(r.width, px - r.left)).toFixed(1) + 'px');
    }
    function schedule() { if (!raf) raf = requestAnimationFrame(draw); }

    function enter() {
      clearTimeout(leaveTimer);
      band.classList.remove('is-leaving');
      if (!live) { live = true; band.classList.add('is-live'); }
    }
    function leave() {
      if (!live) return;
      live = false;
      schedule();                               // i quadratini tornano giù
      band.classList.add('is-leaving');         // l'agent svanisce, poi riprende a passeggiare
      clearTimeout(leaveTimer);
      leaveTimer = setTimeout(function () { band.classList.remove('is-live', 'is-leaving'); }, 260);
    }

    footer.addEventListener('pointermove', function (e) {
      var r = band.getBoundingClientRect();
      // zona attiva: la fascia più un margine sopra, dove cammina l'agent
      if (e.clientY < r.top - 110 || e.clientY > r.bottom + 10) { leave(); return; }
      px = e.clientX; py = e.clientY;
      enter();
      schedule();
    });
    footer.addEventListener('pointerleave', leave);
    footer.addEventListener('pointercancel', leave);
    footer.addEventListener('pointerup', function (e) { if (e.pointerType !== 'mouse') leave(); });
  })();

})();
