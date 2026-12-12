/* Owner app: service worker, number on the app icon, install banner, phone notifications.
   Plain script, no dependencies. Everything here is an extra: the admin works without it. */
(function () {
  'use strict';
  var body = document.body;
  var base = body.getAttribute('data-base');
  if (base === null) { return; }
  var signedIn = body.hasAttribute('data-signed-in');
  var ua = navigator.userAgent;
  var isIos = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var installed = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
  var canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

  function each(selector, fn) { Array.prototype.forEach.call(document.querySelectorAll(selector), fn); }
  function store(kind) { try { return window[kind]; } catch (e) { return null; } }

  /* ---- number on the app icon: every admin page sets or clears it ---- */
  if (signedIn && 'setAppBadge' in navigator) {
    var toRead = parseInt(body.getAttribute('data-to-read'), 10) || 0;
    (toRead > 0 ? navigator.setAppBadge(toRead) : navigator.clearAppBadge()).catch(function () {});
  }

  /* ---- service worker ---- */
  // Resolves with a registration that is active. navigator.serviceWorker.ready is not used:
  // it never resolves on a page outside the scope (admin pages have no trailing slash).
  function active(registration) {
    return new Promise(function (resolve, reject) {
      if (registration.active) { resolve(registration); return; }
      var worker = registration.installing || registration.waiting;
      if (!worker) { reject(new Error('no worker')); return; }
      worker.addEventListener('statechange', function () {
        if (worker.state === 'activated') { resolve(registration); }
        if (worker.state === 'redundant') { reject(new Error('worker discarded')); }
      });
    });
  }
  var registration = null;
  if ('serviceWorker' in navigator) {
    registration = navigator.serviceWorker.register(base + '/sw.js', { scope: base })
      // A browser that refuses the wider scope still gets the default one (/admin/).
      .catch(function () { return navigator.serviceWorker.register(base + '/sw.js'); })
      .then(active);
    registration.catch(function () {});
  }
  if (!signedIn) { return; }

  /* ---- talking to the server ---- */
  function post(fields) {
    var data = new URLSearchParams();
    data.append('_token', body.getAttribute('data-token'));
    Object.keys(fields).forEach(function (key) { data.append(key, fields[key]); });
    return fetch(base + '/notifiche', { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (response) { return response.json(); });
  }
  function keyBytes(b64) {
    var text = atob((b64 + '===='.slice(b64.length % 4 || 4)).replace(/-/g, '+').replace(/_/g, '/'));
    var bytes = new Uint8Array(text.length);
    for (var i = 0; i < text.length; i++) { bytes[i] = text.charCodeAt(i); }
    return bytes;
  }
  function encode(buffer) {
    var text = '';
    var bytes = new Uint8Array(buffer);
    for (var i = 0; i < bytes.length; i++) { text += String.fromCharCode(bytes[i]); }
    return btoa(text).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function subscription() {
    if (!canPush || !registration) { return Promise.resolve(null); }
    return registration.then(function (reg) { return reg.pushManager.getSubscription(); }).catch(function () { return null; });
  }
  /* on = this browser is subscribed AND the server knows it (a permission alone is not enough) */
  function state() {
    // iPhone first: outside the installed app nothing else matters, whatever the browser reports.
    if (isIos && !installed) { return Promise.resolve({ name: 'ios-install' }); }
    if (!canPush) { return Promise.resolve({ name: 'unsupported' }); }
    if (Notification.permission === 'denied') { return Promise.resolve({ name: 'blocked' }); }
    return subscription().then(function (sub) {
      if (!sub) { return { name: 'off' }; }
      return post({ azione: 'stato', endpoint: sub.endpoint }).then(function (answer) {
        return { name: answer.known ? 'on' : 'off', id: answer.id, sub: sub };
      });
    }).catch(function () { return { name: 'off' }; });
  }
  function showError(text) {
    each('[data-push-error]', function (node) { node.textContent = text; node.hidden = !text; });
  }
  function turnOn() {
    showError('');
    return Notification.requestPermission().then(function (permission) {
      if (permission !== 'granted') { throw new Error(permission === 'denied' ? 'Le notifiche sono bloccate per questo sito: consentile dalle impostazioni del browser e riprova.' : 'Per attivarle devi consentire le notifiche quando il telefono lo chiede.'); }
      return registration;
    }).then(function (reg) {
      return reg.pushManager.getSubscription().then(function (old) {
        return old || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(body.getAttribute('data-vapid')) });
      });
    }).then(function (sub) {
      var json = sub.toJSON ? sub.toJSON() : {};
      var keys = json.keys || { p256dh: encode(sub.getKey('p256dh')), auth: encode(sub.getKey('auth')) };
      return post({ azione: 'iscrivi', endpoint: sub.endpoint, p256dh: keys.p256dh, auth: keys.auth });
    }).then(function (answer) {
      if (!answer.ok) { throw new Error(answer.error || 'Il sito non ha accettato questo dispositivo.'); }
      window.location.reload();
    }).catch(function (error) {
      showError(error && error.message ? error.message : 'Non sono riuscito ad attivare le notifiche. Riprova.');
    });
  }
  function turnOff() {
    return subscription().then(function (sub) {
      if (!sub) { return null; }
      return post({ azione: 'disattiva', endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); });
    }).then(function () { window.location.reload(); });
  }
  each('[data-push-on]', function (button) { button.addEventListener('click', turnOn); });
  each('[data-push-off]', function (button) { button.addEventListener('click', turnOff); });

  var TEXTS = {
    'on': 'Attive: questo dispositivo riceve le notifiche.',
    'off': 'Non attive su questo dispositivo.',
    'blocked': 'Bloccate: le notifiche per questo sito sono state rifiutate su questo dispositivo. Consentile dalle impostazioni del browser (o dell’app) e ricarica la pagina.',
    'ios-install': 'Su iPhone le notifiche funzionano solo nell’app installata. Tocca Condividi → Aggiungi alla schermata Home, apri la gestione dalla nuova icona e torna in questa pagina.',
    'unsupported': 'Non possibile: questo browser non riceve notifiche dai siti.'
  };
  var session = store('sessionStorage');
  state().then(function (current) {
    // account page
    var line = document.querySelector('[data-push-state]');
    if (line) {
      line.textContent = TEXTS[current.name];
      line.setAttribute('data-state', current.name);
      each('.card [data-push-on]', function (button) { button.hidden = current.name !== 'off'; });
      each('.card [data-push-off]', function (button) { button.hidden = current.name !== 'on'; });
      if (current.id) {
        each('[data-device="' + current.id + '"] [data-this-device]', function (node) { node.hidden = false; });
      }
    }
    // in the installed app: invite to turn notifications on while this device is not subscribed
    var invite = document.getElementById('notify-banner');
    if (invite && installed && current.name === 'off' && !line && !(session && session.getItem('ara_notify_later'))) {
      invite.hidden = false;
      invite.querySelector('[data-notify-later]').addEventListener('click', function () {
        invite.hidden = true;
        if (session) { session.setItem('ara_notify_later', '1'); }
      });
    }
  });

  /* ---- install banner: phones only, after login, not inside the installed app ---- */
  var banner = document.getElementById('install-banner');
  var local = store('localStorage');
  var later = local ? parseInt(local.getItem('ara_install_later'), 10) || 0 : 0;
  var phone = /Android|iPhone|iPad|iPod/.test(ua) || isIos;
  if (banner && phone && !installed && Date.now() > later) {
    var show = function (kind) {
      banner.querySelector('[data-install="' + kind + '"]').hidden = false;
      banner.hidden = false;
    };
    each('[data-install-later]', function (button) {
      button.addEventListener('click', function () {
        banner.hidden = true;
        if (local) { local.setItem('ara_install_later', String(Date.now() + 14 * 24 * 3600 * 1000)); } // 14 days, on this device
      });
    });
    if (isIos) {
      show('ios');
    } else {
      // Chrome on Android says when the page can be installed and lets us ask at the right moment.
      window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        show('android');
        banner.querySelector('[data-install-go]').addEventListener('click', function () {
          banner.hidden = true;
          event.prompt();
        });
      });
    }
  }
})();

/* ---- images and texts editors ---- */
(function () {
  'use strict';

  /* Point of interest: the two crops follow the sliders, with the same classes the site uses. */
  var crops = document.querySelector('[data-focal-preview]');
  if (crops) {
    var sliders = document.querySelectorAll('[data-focal]');
    var frame = function () {
      var classes = [];
      Array.prototype.forEach.call(sliders, function (slider) {
        if (slider.value !== '50') { classes.push(slider.getAttribute('data-focal') + '-' + slider.value); }
      });
      Array.prototype.forEach.call(crops.querySelectorAll('img'), function (img) { img.className = classes.join(' '); });
    };
    Array.prototype.forEach.call(sliders, function (slider) { slider.addEventListener('input', frame); });
  }

  /* Texts: show in the page, inside the frame, the sentence being edited, and change it while typing. */
  var preview = document.querySelector('[data-preview]');
  if (!preview) { return; }
  var status = document.querySelector('[data-preview-status]');
  var marked = null;
  var active = null;
  var squeeze = function (text) { return text.replace(/\s+/g, ' ').trim(); };
  // The site fills ":name" and turns "[words|page]" into a link, so the page never holds the sentence
  // exactly as written: look for its longest stretch of plain words.
  var stretch = function (text) {
    var best = '';
    text.replace(/\[([^|\]]+)\|\w+\]/g, '\u0000$1\u0000').split(/\u0000|:[a-z_]+\b/).forEach(function (part) {
      part = squeeze(part);
      if (part.length > best.length) { best = part; }
    });
    return best;
  };
  var say = function (text) { if (status) { status.textContent = text; } };
  var unmark = function () {
    if (marked) { marked.style.outline = ''; marked.style.outlineOffset = ''; marked = null; }
  };
  var visible = function (element) { return element.getClientRects().length > 0; };
  var find = function (doc, wanted) {
    var walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT, null);
    var node, hidden = null;
    while ((node = walker.nextNode())) {
      var parent = node.parentElement;
      if (!parent || /^(SCRIPT|STYLE|NOSCRIPT)$/.test(parent.tagName) || squeeze(node.nodeValue).indexOf(wanted) === -1) { continue; }
      if (visible(parent)) { return { node: node, element: parent }; }
      hidden = hidden || { node: node, element: parent };
    }
    if (hidden) { return hidden; }
    // Split over several pieces (a link in the middle, letters animated one by one): take the smallest box that holds it all.
    var boxes = doc.body.querySelectorAll('*'), best = null;
    for (var i = 0; i < boxes.length; i++) {
      if (!/^(SCRIPT|STYLE|NOSCRIPT)$/.test(boxes[i].tagName) && squeeze(boxes[i].textContent).indexOf(wanted) !== -1) { best = boxes[i]; }
    }
    return best ? { node: null, element: best } : null;
  };
  var show = function (field) {
    var doc;
    try { doc = preview.contentDocument; } catch (e) { doc = null; }
    unmark();
    if (!doc || !doc.body) { return; }
    var shown = field.previewText === undefined ? field.getAttribute('data-shown') : field.previewText;
    var wanted = stretch(shown);
    var hit = wanted.length > 1 ? find(doc, wanted) : null;
    field.previewNode = null;
    if (!hit) {
      say('Questa frase non si vede in questa pagina così com’è: compare solo in certi momenti (per esempio dopo l’invio di un modulo) o in un’altra pagina.');
      return;
    }
    marked = hit.element;
    marked.style.outline = '3px solid #e3692b';
    marked.style.outlineOffset = '4px';
    marked.scrollIntoView({ block: 'center' });
    // Only a sentence that sits whole in one piece of text can follow the typing.
    if (hit.node && squeeze(hit.node.nodeValue) === squeeze(shown)) {
      field.previewNode = hit.node;
      say(visible(marked) ? 'Evidenziata nella pagina: cambia mentre scrivi.' : 'Trovata, ma in una parte della pagina ora chiusa (per esempio il menu).');
    } else {
      say('Evidenziata nella pagina. Contiene parti che il sito riempie da solo: la vedrai cambiata dopo il salvataggio.');
    }
  };
  Array.prototype.forEach.call(document.querySelectorAll('[data-text]'), function (field) {
    field.addEventListener('focus', function () { active = field; show(field); });
    field.addEventListener('input', function () {
      if (field.previewNode && field.value.trim() !== '') {
        field.previewNode.nodeValue = field.value;
        field.previewText = field.value;
      }
    });
  });
  preview.addEventListener('load', function () {
    Array.prototype.forEach.call(document.querySelectorAll('[data-text]'), function (field) { field.previewText = undefined; field.previewNode = null; });
    if (active) { show(active); }
  });
})();
