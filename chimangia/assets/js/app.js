/* ChiMangia — piattaforma: comportamento delle tre aree.
 * Tutto funziona anche senza script (moduli e collegamenti normali): qui si aggiungono
 * conferme, contatori, righe ripetibili, suggerimenti e piccoli aiuti. */
(function () {
  'use strict';
  var d = document;
  var $ = function (sel, root) { return (root || d).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || d).querySelectorAll(sel)); };
  d.documentElement.classList.add('js');

  var root = d.documentElement;

  /* ---------- Barra in alto: il titolo compatto compare quando quello grande esce dallo schermo ---------- */
  var big = $('[data-title]');
  if (big && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) {
      root.classList.toggle('scrolled', !entries[0].isIntersecting);
    }, { rootMargin: '-64px 0px 0px 0px' }).observe(big);
  }

  /* ---------- Foglio dal basso («Altro»): senza script si apre con l'ancora #altro ---------- */
  var lastOpener = null;
  var openSheet = function (sheet, opener) {
    lastOpener = opener || null;
    sheet.classList.remove('closing');
    sheet.classList.add('open');
    root.classList.add('sheet-open');
    var close = $('.bsheet-close', sheet);
    if (close) { close.focus(); }
  };
  var closeSheet = function (sheet) {
    if (!sheet.classList.contains('open')) { return; }
    sheet.classList.add('closing');
    setTimeout(function () { sheet.classList.remove('open', 'closing'); root.classList.remove('sheet-open'); }, 210);
    if (lastOpener) { lastOpener.focus(); }
  };
  $$('[data-sheet]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var sheet = d.getElementById(a.getAttribute('data-sheet'));
      if (!sheet) { return; }
      e.preventDefault();
      openSheet(sheet, a);
    });
  });
  $$('.bsheet').forEach(function (sheet) {
    $$('.bsheet-backdrop, .bsheet-close', sheet).forEach(function (x) {
      x.addEventListener('click', function (e) { e.preventDefault(); closeSheet(sheet); });
    });
    if (location.hash === '#' + sheet.id) {
      history.replaceState(null, '', location.pathname + location.search);
      openSheet(sheet, null);
    }
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { $$('.bsheet.open').forEach(closeSheet); }
  });

  /* ---------- Avvisi a comparsa: quelli brevi spariscono da soli ---------- */
  var dismiss = function (t) {
    t.classList.add('out');
    setTimeout(function () { t.hidden = true; }, 260);
  };
  $$('.toast').forEach(function (t, i) {
    var x = $('.toast-x', t);
    if (x) { x.hidden = false; x.addEventListener('click', function () { dismiss(t); }); }
    if (!t.hasAttribute('data-keep')) {
      var timer = setTimeout(function () { dismiss(t); }, 4500 + i * 900);
      t.addEventListener('mouseenter', function () { clearTimeout(timer); });
      t.addEventListener('focusin', function () { clearTimeout(timer); });
    }
  });

  /* ---------- Conferma prima delle azioni delicate, in una finestra dell'app ---------- */
  var dlg = null;
  var askConfirm = function (text, okLabel, danger, onOk) {
    if (!window.HTMLDialogElement) { if (window.confirm(text)) { onOk(); } return; }
    if (!dlg) {
      dlg = d.createElement('dialog');
      dlg.className = 'confirm';
      dlg.setAttribute('aria-labelledby', 'confirm-t');
      var title = d.createElement('p'); title.className = 'confirm-title'; title.id = 'confirm-t'; title.textContent = 'Sei sicuro?';
      var body = d.createElement('p'); body.className = 'confirm-text';
      var actions = d.createElement('div'); actions.className = 'confirm-actions';
      var no = d.createElement('button'); no.type = 'button'; no.className = 'btn btn-line'; no.setAttribute('data-no', ''); no.textContent = 'Annulla';
      var yes = d.createElement('button'); yes.type = 'button'; yes.setAttribute('data-yes', '');
      actions.appendChild(no); actions.appendChild(yes);
      dlg.appendChild(title); dlg.appendChild(body); dlg.appendChild(actions);
      d.body.appendChild(dlg);
      no.addEventListener('click', function () { dlg.close(); });
      yes.addEventListener('click', function () { dlg.close(); if (dlg.onOk) { var fn = dlg.onOk; dlg.onOk = null; fn(); } });
      dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
    }
    $('.confirm-text', dlg).textContent = text;
    var yesBtn = $('[data-yes]', dlg);
    yesBtn.textContent = okLabel || 'Conferma';
    yesBtn.className = 'btn ' + (danger ? 'btn-danger-solid' : 'btn-dark');
    dlg.onOk = onOk;
    dlg.showModal();
    $('[data-no]', dlg).focus();
  };

  d.addEventListener('submit', function (e) {
    var form = e.target;
    var sub = e.submitter || null;
    // La domanda può stare sul modulo oppure sul singolo pulsante (es. «Disdico» accanto a «Confermo»).
    var msg = (sub && sub.getAttribute('data-confirm')) || (form.getAttribute && form.getAttribute('data-confirm'));
    if (msg && form.getAttribute('data-confirmed') !== '1') {
      e.preventDefault();
      var label = sub ? sub.textContent.replace(/\s+/g, ' ').trim() : '';
      askConfirm(msg, label, !!(sub && /btn-danger/.test(sub.className)), function () {
        form.setAttribute('data-confirmed', '1');
        if (form.requestSubmit) { form.requestSubmit(sub || undefined); } else { form.submit(); }
      });
      return;
    }
    form.removeAttribute('data-confirmed');
    // Evita il doppio invio.
    if (form.hasAttribute && form.hasAttribute('data-once')) {
      if (form.getAttribute('data-sent') === '1') { e.preventDefault(); return; }
      form.setAttribute('data-sent', '1');
    }
    // Il pulsante mostra che sta lavorando (dopo l'invio, così il suo valore resta nel modulo).
    if (sub && sub.classList.contains('btn')) {
      setTimeout(function () {
        if (e.defaultPrevented) { return; }
        sub.classList.add('is-busy');
        sub.setAttribute('aria-busy', 'true');
        setTimeout(function () { sub.classList.remove('is-busy'); sub.removeAttribute('aria-busy'); }, 6000);
      }, 0);
    }
  });
  // Tornando indietro con il browser, i pulsanti non restano «in attesa».
  window.addEventListener('pageshow', function () {
    $$('.is-busy').forEach(function (b) { b.classList.remove('is-busy'); b.removeAttribute('aria-busy'); });
    $$('form[data-sent]').forEach(function (f) { f.removeAttribute('data-sent'); });
  });

  /* ---------- Area ospiti: pagina «senza connessione» quando manca la rete ---------- */
  if ('serviceWorker' in navigator && d.body.classList.contains('pf-guest') && /\/ospiti\//.test(window.location.pathname)) {
    navigator.serviceWorker.register('sw.js', { scope: './' }).catch(function () {});
  }

  /* ---------- Piatti già usati: scegliendone uno si riempiono prezzo e allergeni (se vuoti) ---------- */
  d.addEventListener('change', function (e) {
    var input = e.target;
    if (!input.matches || !input.matches('[data-dish-name]') || !input.list) { return; }
    var opt = null;
    Array.prototype.forEach.call(input.list.options, function (o) { if (o.value === input.value) { opt = o; } });
    if (!opt) { return; }
    var row = input.closest('[data-row]');
    var price = row && row.querySelector('input[name$="[price][]"]');
    var all = row && row.querySelector('[data-allergens]');
    if (price && price.value === '' && opt.getAttribute('data-price')) { price.value = opt.getAttribute('data-price'); }
    if (all && all.value === '' && opt.getAttribute('data-allergens')) { all.value = opt.getAttribute('data-allergens'); }
  });

  /* ---------- Pagine che si aggiornano da sole (cucina, cruscotto) ---------- */
  // Solo con la scheda in vista e senza nulla a metà: niente campi toccati, finestre o menu aperti.
  var auto = $('[data-autorefresh]');
  if (auto) {
    var every = Math.max(30, parseInt(auto.getAttribute('data-autorefresh'), 10) || 60) * 1000;
    var since = Date.now();
    var busy = false;
    d.addEventListener('input', function () { busy = true; });
    setInterval(function () {
      if (busy || d.visibilityState !== 'visible' || Date.now() - since < every) { return; }
      if ($('dialog[open], .bsheet:target, details[open] form, input:focus, textarea:focus, select:focus')) { return; }
      window.location.reload();
    }, 10000);
  }

  /* ---------- «Tutti / Nessuno» per un elenco di caselle ---------- */
  $$('[data-tick]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = btn.closest('form') || d;
      var on = btn.getAttribute('data-to') === '1';
      $$('input[type=checkbox]', form).forEach(function (cb) {
        if (cb.name === btn.getAttribute('data-tick') && !cb.disabled) { cb.checked = on; }
      });
    });
  });

  /* ---------- Schede scorrevoli su telefono: quella aperta resta in vista ---------- */
  $$('.tabs-scroll [aria-current]').forEach(function (a) {
    var box = a.closest('.tabs-scroll');
    box.scrollLeft += a.getBoundingClientRect().left - box.getBoundingClientRect().left - (box.clientWidth - a.offsetWidth) / 2;
  });

  /* ---------- Invio automatico al cambio (filtri, selettori) ---------- */
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) { el.form.submit(); } });
  });

  /* ---------- Messaggio WhatsApp modificabile: i collegamenti seguono il testo ---------- */
  $$('[data-wa-text]').forEach(function (area) {
    var box = area.closest('.card') || d;
    var sync = function () {
      $$('[data-wa-link]', box).forEach(function (a) {
        a.setAttribute('href', a.getAttribute('data-wa-link') + encodeURIComponent(area.value));
      });
    };
    area.addEventListener('input', sync);
    sync();
  });

  /* ---------- Copia negli appunti ---------- */
  $$('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.getAttribute('data-copy');
      var el = target ? $(target) : null;
      var text = el ? (el.value !== undefined && el.tagName !== 'CODE' ? el.value : el.textContent) : '';
      var done = function () {
        var old = btn.getAttribute('data-label') || btn.textContent;
        btn.setAttribute('data-label', old);
        btn.textContent = 'Copiato ✓';
        setTimeout(function () { btn.textContent = old; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () {});
      } else {
        var ta = d.createElement('textarea');
        ta.value = text; ta.className = 'sr-only'; d.body.appendChild(ta); ta.select();
        try { d.execCommand('copy'); done(); } catch (err) { /* nessuna copia disponibile */ }
        d.body.removeChild(ta);
      }
    });
  });

  /* ---------- Stampa ---------- */
  $$('[data-print]').forEach(function (btn) { btn.addEventListener('click', function () { window.print(); }); });

  /* ---------- CAPTCHA: nuovo codice senza ricaricare ---------- */
  $$('[data-captcha]').forEach(function (box) {
    var btn = $('.captcha-new', box);
    var img = $('.captcha-img', box);
    var hidden = $('input[name="captcha_t"]', box);
    var input = $('input[name="captcha"]', box);
    if (!btn || !img || !hidden) { return; }
    btn.hidden = false;
    btn.addEventListener('click', function () {
      var url = box.getAttribute('data-captcha');
      fetch(url + '?new=1', { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.t) { return; }
          hidden.value = j.t;
          img.src = url + '?t=' + encodeURIComponent(j.t);
          if (input) { input.value = ''; input.focus(); }
        })
        .catch(function () { window.location.reload(); });
    });
  });

  /* ---------- Righe ripetibili (piatti, formule, camere) ---------- */
  d.addEventListener('click', function (e) {
    // Sezione nuova del listino: il modello usa la chiave «xnuovo0», sostituita con una chiave unica.
    var sec = e.target.closest ? e.target.closest('[data-add-section]') : null;
    if (sec) {
      var stpl = d.getElementById(sec.getAttribute('data-add-section'));
      var sbox = d.getElementById(sec.getAttribute('data-into'));
      if (stpl && sbox) {
        var abc = 'abcdefghijklmnopqrstuvwxyz0123456789', key = 'x';
        for (var i = 0; i < 6; i++) { key += abc.charAt(Math.floor(Math.random() * abc.length)); }
        var holder = d.createElement('div');
        holder.innerHTML = stpl.innerHTML.split('xnuovo0').join(key);
        var block = holder.firstElementChild;
        sbox.appendChild(block);
        var name = $('input[type="text"]', block);
        if (name) { name.focus(); }
      }
      return;
    }
    var add = e.target.closest ? e.target.closest('[data-add-row]') : null;
    if (add) {
      var tpl = d.getElementById(add.getAttribute('data-add-row'));
      var box = d.getElementById(add.getAttribute('data-into'));
      if (tpl && box) {
        var node = tpl.content.firstElementChild.cloneNode(true);
        box.appendChild(node);
        var first = $('input, select, textarea', node);
        if (first) { first.focus(); }
      }
      return;
    }
    var rem = e.target.closest ? e.target.closest('[data-remove-row]') : null;
    if (rem) {
      var row = rem.closest('[data-row]');
      if (row) { row.parentNode.removeChild(row); }
    }
  });

  /* ---------- Società: suggerimenti mentre si scrive ---------- */
  $$('[data-suggest]').forEach(function (input) {
    var list;
    try { list = JSON.parse(input.getAttribute('data-suggest') || '[]'); } catch (err) { list = []; }
    var box = d.getElementById(input.getAttribute('data-suggest-box'));
    var note = d.getElementById(input.getAttribute('data-suggest-note'));
    if (!box) { return; }
    var render = function () {
      var q = input.value.trim().toLowerCase();
      box.textContent = '';
      if (q.length < 3) { box.hidden = true; if (note) { note.hidden = true; } return; }
      var found = list.filter(function (n) { return n.toLowerCase().indexOf(q) !== -1; }).slice(0, 6);
      var exact = list.some(function (n) { return n.toLowerCase() === q; });
      found.forEach(function (n) {
        var b = d.createElement('button');
        b.type = 'button'; b.textContent = n;
        b.addEventListener('click', function () { input.value = n; box.hidden = true; if (note) { note.textContent = '✓ Società selezionata'; note.hidden = false; } });
        box.appendChild(b);
      });
      if (!exact && input.hasAttribute('data-suggest-new')) {
        var a = d.createElement('button');
        a.type = 'button'; a.className = 'add';
        a.textContent = '+ Aggiungi «' + input.value.trim() + '» come nuova società';
        a.addEventListener('click', function () { box.hidden = true; if (note) { note.textContent = 'Nuova società: la reception la verificherà'; note.hidden = false; } });
        box.appendChild(a);
      }
      box.hidden = box.children.length === 0 || exact;
      if (note && !exact) { note.hidden = true; }
    };
    input.addEventListener('input', render);
    input.addEventListener('focus', render);
  });

  /* ---------- Ospite: pranzi e cene (contatore e scelte rapide) ---------- */
  var mealForm = $('[data-meals]');
  if (mealForm) {
    var counter = $('[data-meal-count]', mealForm);
    var count = function () {
      if (counter) { counter.textContent = String($$('.mealbox input:checked', mealForm).length); }
    };
    mealForm.addEventListener('change', count);
    $$('[data-check]', mealForm).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var which = btn.getAttribute('data-check');
        $$('.mealbox input', mealForm).forEach(function (cb) {
          if (cb.disabled) { return; }
          if (which === 'none') { cb.checked = false; } else if (cb.getAttribute('data-meal') === which) { cb.checked = true; }
        });
        count();
      });
    });
    count();
  }

  /* ---------- Ospite: formula, portate e totale ---------- */
  var choice = $('[data-choice]');
  if (choice) {
    var money = function (n) { return n.toFixed(2).replace('.', ',') + ' €'; };
    var update = function () {
      var formula = $('input[name="formula"]:checked', choice);
      var pathBox = $('[data-paths]', choice);
      var need = null;
      if (formula) {
        var paths = [];
        try { paths = JSON.parse(formula.getAttribute('data-courses') || '[]'); } catch (err) { paths = []; }
        if (pathBox) { pathBox.hidden = paths.length < 2; }
        var pi = 0;
        if (paths.length > 1) {
          var p = $('input[name="path"]:checked', choice);
          pi = p ? parseInt(p.value, 10) : 0;
          if (!p) { var firstPath = $('input[name="path"]', choice); if (firstPath) { firstPath.checked = true; } }
        }
        need = paths[pi] || paths[0] || null;
      }
      $$('[data-course]', choice).forEach(function (sec) {
        var show = !need || need.indexOf(sec.getAttribute('data-course')) !== -1;
        sec.hidden = !show;
        $$('input', sec).forEach(function (i) { i.disabled = !show; });
      });
      var total = $('[data-total]', choice);
      if (total) {
        var sum = 0;
        var mode = choice.getAttribute('data-choice');
        $$('input:checked', choice).forEach(function (i) {
          if (i.disabled) { return; }
          var price = parseFloat(i.getAttribute('data-price') || '0') || 0;
          if (i.name.indexOf('dish[') === 0 && mode === 'formule') { return; }
          if (i.name === 'path') { return; }
          sum += price;
        });
        total.textContent = money(sum);
      }
    };
    choice.addEventListener('change', update);
    update();
    $$('[data-show]', choice).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var box = d.getElementById(btn.getAttribute('data-show'));
        if (box) { box.hidden = !box.hidden; var ta = $('textarea', box); if (ta && !box.hidden) { ta.focus(); } }
      });
    });
  }

  /* ---------- Mostra / nascondi blocchi collegati a una scelta ---------- */
  $$('[data-toggle-for]').forEach(function (box) {
    var name = box.getAttribute('data-toggle-for');
    var value = box.getAttribute('data-toggle-value');
    var sync = function () {
      var el = $('[name="' + name + '"]:checked') || $('select[name="' + name + '"]') || $('input[type="hidden"][name="' + name + '"]');
      // Più valori separati da spazi: il blocco si vede con ognuno di essi; data-mode dice quale è scelto (per lo stile).
      box.hidden = !el || value.split(/\s+/).indexOf(el.value) < 0;
      box.setAttribute('data-mode', el ? el.value : '');
    };
    d.addEventListener('change', function (e) { if (e.target && e.target.name === name) { sync(); } });
    sync();
  });

  /* ---------- Anteprima della foto scelta ---------- */
  $$('input[type="file"][data-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      var img = d.getElementById(input.getAttribute('data-preview'));
      var f = input.files && input.files[0];
      if (img && f && window.URL) { img.src = URL.createObjectURL(f); img.hidden = false; }
    });
  });
})();
