/* 9Y · L'editor del Blog (Amministrazione → Blog). Senza questo file l'editor funziona lo stesso: le due lingue una
   sotto l'altra, i blocchi che ci sono più un paragrafo vuoto in fondo. Con il file: linguette Italiano / English,
   bottoni per aggiungere, spostare e togliere i blocchi, grassetto / corsivo / link, foto caricate al volo nella
   libreria, data della prossima uscita, salvataggio automatico ogni 2 minuti, avviso prima di uscire senza salvare,
   controllo «Prima di pubblicare» e l'assistente (bozza, titoli, riassunto, testi per Google, inglese). */
(function () {
  'use strict';
  var f = document.querySelector('[data-editor-blog]');
  if (!f) return;
  var base = f.getAttribute('data-base') || '';
  var id = parseInt(f.getAttribute('data-id'), 10) || 0;
  var stato = f.getAttribute('data-stato') || 'bozza';
  var nomeSito = f.getAttribute('data-nome-sito') || '';
  var sporco = false, invio = false, sporcoAuto = false, contatore = 0;
  var $ = function (s, r) { return (r || f).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || f).querySelectorAll(s)); };

  // La voce per i lettori di schermo.
  var annuncio = document.createElement('span');
  annuncio.className = 'sr-only'; annuncio.setAttribute('aria-live', 'polite');
  f.appendChild(annuncio);
  function annuncia(t) { annuncio.textContent = ''; setTimeout(function () { annuncio.textContent = t; }, 50); }

  // ------------------------------------------------------------ lingue
  var linguette = $('[data-linguette]');
  var pannelli = $$('[data-pannello-lingua]');
  var linguaAttiva = 'it';
  function mostraLingua(l, fuoco) {
    linguaAttiva = l;
    pannelli.forEach(function (p) { p.hidden = p.getAttribute('data-pannello-lingua') !== l; });
    $$('[data-lingua]', linguette).forEach(function (b) {
      var si = b.getAttribute('data-lingua') === l;
      b.setAttribute('aria-selected', si ? 'true' : 'false'); b.tabIndex = si ? 0 : -1;
      if (si && fuoco) b.focus();
    });
    var ant = $('[data-anteprima]'); if (ant) ant.value = l;
  }
  if (linguette) {
    linguette.hidden = false;
    linguette.addEventListener('click', function (e) { var b = e.target.closest('[data-lingua]'); if (b) mostraLingua(b.getAttribute('data-lingua')); });
    linguette.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault(); mostraLingua(linguaAttiva === 'it' ? 'en' : 'it', true);
    });
    mostraLingua('it');
  }

  // ------------------------------------------------------------ blocchi
  $$('[data-aggiungi-per]').forEach(function (b) { b.hidden = false; });
  // Il paragrafo vuoto in fondo serve solo senza JavaScript: se ci sono altri blocchi, via.
  $$('[data-blocchi]').forEach(function (lista) {
    var b = lista.querySelectorAll('[data-blocco]');
    var ultimo = b[b.length - 1];
    if (b.length > 1 && ultimo && ultimo.getAttribute('data-tipo') === 'paragrafo' && !ultimo.querySelector('textarea').value.trim()) ultimo.remove();
    aggiornaFrecce(lista);
  });
  function aggiornaFrecce(lista) {
    var b = lista.querySelectorAll('[data-blocco]');
    for (var i = 0; i < b.length; i++) {
      b[i].querySelector('[data-su]').disabled = i === 0;
      b[i].querySelector('[data-giu]').disabled = i === b.length - 1;
    }
  }
  function nuovoBlocco(lingua, tipo) {
    var t = document.querySelector('template[data-modello="' + tipo + '"]');
    if (!t) return null;
    var k = 'n' + Date.now().toString(36) + (contatore++);
    var d = document.createElement('div');
    d.innerHTML = t.innerHTML.replace(/__L__/g, lingua).replace(/__K__/g, k);
    var el = d.querySelector('[data-blocco]');
    if (lingua === 'en') el.setAttribute('lang', 'en');
    return el;
  }
  function primoCampo(el) { return el.querySelector('textarea, input:not([type=hidden]):not([type=file]), select'); }
  function vuoto(el) {
    return !$$('textarea, input[type=text]', el).some(function (c) { return c.value.trim() !== ''; }) && !(el.querySelector('select[data-scelta-foto]') || {}).value;
  }
  f.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b || !f.contains(b)) return;
    var bl = b.closest('[data-blocco]');
    var lista = bl ? bl.parentNode : null;
    if (b.hasAttribute('data-aggiungi')) {
      var gruppo = b.closest('[data-aggiungi-per]');
      var l = gruppo.getAttribute('data-aggiungi-per');
      var dove = $('[data-blocchi="' + l + '"]');
      var el = nuovoBlocco(l, b.getAttribute('data-aggiungi'));
      if (!el) return;
      el.classList.add('blocco-blog--nuovo');
      dove.appendChild(el); aggiornaFrecce(dove); preparaBlocco(el);
      var c = primoCampo(el); (c || el.querySelector('[data-togli]')).focus();
      sporco = sporcoAuto = true; controlla();
      annuncia('Aggiunto: ' + b.textContent.trim() + '.');
    } else if (b.hasAttribute('data-su') && bl && bl.previousElementSibling) {
      lista.insertBefore(bl, bl.previousElementSibling); aggiornaFrecce(lista); (b.disabled ? bl.querySelector('[data-giu]') : b).focus();
      sporco = sporcoAuto = true; annuncia('Blocco spostato su.');
    } else if (b.hasAttribute('data-giu') && bl && bl.nextElementSibling) {
      lista.insertBefore(bl.nextElementSibling, bl); aggiornaFrecce(lista); (b.disabled ? bl.querySelector('[data-su]') : b).focus();
      sporco = sporcoAuto = true; annuncia('Blocco spostato giù.');
    } else if (b.hasAttribute('data-togli') && bl) {
      if (!vuoto(bl) && !confirm('Togliere questo blocco con il suo testo?')) return;
      var dopo = bl.nextElementSibling || bl.previousElementSibling;
      var gruppoAgg = $('[data-aggiungi-per="' + (bl.closest('[data-pannello-lingua]') || {}).getAttribute('data-pannello-lingua') + '"]');
      bl.remove(); aggiornaFrecce(lista);
      (dopo ? dopo.querySelector('[data-togli]') : gruppoAgg.querySelector('button')).focus();
      sporco = sporcoAuto = true; controlla(); annuncia('Blocco tolto.');
    } else if (b.hasAttribute('data-f')) {
      formatta(b);
    } else if (b.hasAttribute('data-tag')) {
      var campo = $('[data-tag-campo]'), v = b.getAttribute('data-tag');
      var attuali = campo.value.split(',').map(function (x) { return x.trim().toLowerCase(); });
      if (attuali.indexOf(v.toLowerCase()) < 0) campo.value = (campo.value.trim() ? campo.value.replace(/[\s,]+$/, '') + ', ' : '') + v;
      sporco = sporcoAuto = true; annuncia('Tag aggiunto: ' + v);
    } else if (b.hasAttribute('data-prossima')) {
      $('[data-data]').value = b.getAttribute('data-prossima'); sporco = sporcoAuto = true; etichettaPubblica(); annuncia('Data impostata.');
    } else if (b.hasAttribute('data-ai')) {
      assistente(b);
    }
  });

  // Grassetto, corsivo e link sul testo scelto (o al punto del cursore).
  function formatta(b) {
    var area = document.getElementById(b.closest('[data-formato]').getAttribute('data-formato'));
    if (!area) return;
    var a = area.selectionStart, z = area.selectionEnd, scelto = area.value.slice(a, z), dentro, prima, dopo;
    var tipo = b.getAttribute('data-f');
    if (tipo === 'l') {
      var u = prompt('Indirizzo del link (una pagina del sito come /registrati, oppure https://…):', 'https://');
      if (!u || u === 'https://') { area.focus(); return; }
      prima = '['; dentro = scelto || 'testo del link'; dopo = '](' + u.trim() + ')';
    } else { prima = dopo = tipo === 'g' ? '**' : '*'; dentro = scelto || (tipo === 'g' ? 'grassetto' : 'corsivo'); }
    area.setRangeText(prima + dentro + dopo, a, z, 'end');
    area.focus(); area.setSelectionRange(a + prima.length, a + prima.length + dentro.length);
    area.dispatchEvent(new Event('input', { bubbles: true }));
  }

  // I campi che crescono con il testo.
  function cresci(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
  function preparaBlocco(el) { $$('textarea[data-cresce]', el).forEach(cresci); }
  $$('textarea[data-cresce]').forEach(cresci);

  // ------------------------------------------------------------ foto
  function anteprimaFoto(sel) {
    var dove = sel.closest('[data-blocco]') || sel.closest('.lato-blog');
    var img = dove && dove.querySelector('[data-anteprima-foto]');
    if (!img) return;
    var o = sel.options[sel.selectedIndex];
    var u = o ? o.getAttribute('data-url') : '';
    img.hidden = !u; if (u) img.src = u;
  }
  function aggiungiOpzione(foto) {
    var testo = foto.nome + (foto.alt ? ' — ' + foto.alt.slice(0, 50) : ' — senza testo alternativo');
    var metti = function (sel) {
      var o = document.createElement('option');
      o.value = foto.id; o.textContent = testo; o.setAttribute('data-url', foto.url_piccola); o.setAttribute('data-alt', foto.alt || '');
      sel.insertBefore(o, sel.options[1] || null);
    };
    $$('select[data-scelta-foto]').forEach(metti);
    $$('template[data-modello="immagine"]', document).forEach(function (t) { $$('select[data-scelta-foto]', t.content).forEach(metti); });
  }
  f.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches('select[data-scelta-foto]')) { anteprimaFoto(t); controlla(); }
    if (t.matches('input[data-carica-foto]') && t.files && t.files[0]) quandoPronta(t);
  });
  // foto-leggere.js (nella stessa pagina) riduce le foto grandi prima di caricarle e intanto tiene il conto in
  // f._mhwPreparazioni: si aspetta che abbia finito e si carica una volta sola, la foto già ridotta.
  function quandoPronta(input) {
    if (input._blogAttesa) return;
    input._blogAttesa = true;
    statoCarica(input, 'Preparo la foto…');
    (function prova() {
      if (f._mhwPreparazioni) { setTimeout(prova, 150); return; }
      input._blogAttesa = false;
      if (input.files && input.files[0]) carica(input);
    })();
  }
  function statoCarica(vicino, testo, errore) {
    var s = vicino.parentNode.querySelector('[data-carica-stato]');
    if (!s) { s = document.createElement('span'); s.className = 'tiny'; s.setAttribute('data-carica-stato', ''); s.setAttribute('aria-live', 'polite'); vicino.insertAdjacentElement('afterend', s); }
    s.textContent = testo; s.style.color = errore ? 'var(--alert)' : '';
  }
  function carica(input) {
    var dati = new FormData();
    dati.append('_csrf', $('input[name=_csrf]').value);
    dati.append('foto', input.files[0]);
    statoCarica(input, 'Caricamento…');
    fetch(base + '/admin/blog/foto', { method: 'POST', body: dati, credentials: 'same-origin', headers: { 'X-MHW-Blog': '1' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, errore: 'Il server non ha risposto come previsto (forse la foto è troppo pesante).' }; }); })
      .then(function (j) {
        if (!j.ok) { statoCarica(input, j.errore || 'Foto non caricata.', true); return; }
        aggiungiOpzione(j.foto);
        var dove = input.closest('[data-blocco]') || input.closest('.lato-blog');
        var sel = dove.querySelector('select[data-scelta-foto]');
        sel.value = String(j.foto.id); anteprimaFoto(sel);
        input.value = '';
        statoCarica(input, 'Caricata e scelta. Ricordati il testo alternativo nella libreria.');
        sporco = sporcoAuto = true; controlla();
      })
      .catch(function () { statoCarica(input, 'Connessione interrotta: foto non caricata.', true); });
  }

  // ------------------------------------------------------------ data e bottone principale
  var pubblica = $('[data-pubblica]'), campoData = $('[data-data]');
  // La data del campo è in ora italiana (come la legge il server): si confronta con l'ora di Roma, qualunque sia il fuso del computer.
  function oraRoma() {
    try {
      return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Rome', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false })
        .format(new Date()).replace(' ', 'T');
    } catch (e) { var d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); }
  }
  function futura() { var v = campoData && campoData.value; return v ? v.slice(0, 16) > oraRoma() : false; }
  function etichettaPubblica() {
    if (!pubblica) return;
    if (stato === 'pubblicato') pubblica.textContent = futura() ? 'Aggiorna (esce di nuovo alla data)' : 'Aggiorna';
    else if (stato === 'programmato') pubblica.textContent = futura() ? 'Aggiorna la programmazione' : 'Pubblica adesso';
    else pubblica.textContent = futura() ? 'Programma' : 'Pubblica';
  }
  if (campoData) campoData.addEventListener('input', etichettaPubblica);
  etichettaPubblica();

  // ------------------------------------------------------------ conferme, invio, uscita senza salvare
  f.addEventListener('click', function (e) {
    var b = e.target.closest('[data-conferma]');
    if (b && !confirm(b.getAttribute('data-conferma'))) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  document.addEventListener('click', function (e) {   // i bottoni fuori dal modulo (duplica, cestino)
    var b = e.target.closest('button[form][data-conferma]');
    if (b && !f.contains(b) && !confirm(b.getAttribute('data-conferma'))) e.preventDefault();
  }, true);
  f.addEventListener('submit', function (e) {
    var s = e.submitter;
    if (s && s.formTarget === '_blank') return;   // l'anteprima si apre in un'altra scheda: si resta qui
    invio = true;
  });
  f.addEventListener('input', function () { sporco = sporcoAuto = true; });
  f.addEventListener('change', function () { sporco = sporcoAuto = true; });
  window.addEventListener('beforeunload', function (e) { if (sporco && !invio) { e.preventDefault(); e.returnValue = ''; } });
  $$('[data-ai-bozza] input').forEach(function (c) {
    c.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var b = $('[data-ai="bozza"]'); if (b) b.click(); } });
  });

  // Salvataggio automatico (solo per un articolo già salvato una volta): ogni 2 minuti, se qualcosa è cambiato.
  if (id > 0) setInterval(function () {
    if (!sporcoAuto || invio) return;
    sporcoAuto = false;
    var dati = new FormData(f);
    fetch(base + '/admin/blog/' + id + '/autosalva', { method: 'POST', body: dati, credentials: 'same-origin', headers: { 'X-MHW-Blog': '1' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { var s = $('[data-autosalvato]'); if (s && j.ok) s.textContent = 'Salvato in automatico alle ' + j.ora; else sporcoAuto = true; })
      .catch(function () { sporcoAuto = true; });
  }, 120000);

  // ------------------------------------------------------------ contatori, anteprima su Google, controllo
  function conta() {
    $$('[data-conta-per]').forEach(function (c) {
      var campo = document.getElementById(c.getAttribute('data-conta-per')); if (!campo) return;
      var n = campo.value.trim().length, max = parseInt(c.getAttribute('data-max'), 10);
      c.textContent = n ? n + ' / ' + max : '';
      c.classList.toggle('contatore--oltre', n > max);
    });
    ['it', 'en'].forEach(function (l) {
      var p = $('[data-pannello-lingua="' + l + '"]'), s = $('[data-serp="' + l + '"]');
      if (!p || !s) return;
      var v = function (k) { var c = p.querySelector('[data-campo="' + k + '"]'); return c ? c.value.trim() : ''; };
      var t = v('seo_titolo') || v('titolo');
      if (t && nomeSito && (t + ' | ' + nomeSito).length <= 70) t += ' | ' + nomeSito;
      s.querySelector('[data-serp-titolo]').textContent = t || '(il titolo)';
      s.querySelector('[data-serp-testo]').textContent = v('seo_descrizione') || v('riassunto') || '(la descrizione)';
      s.querySelector('[data-serp-slug]').textContent = v('slug') || slug(v('titolo'));
    });
  }
  function slug(s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80); }
  function testoDi(l) {
    var p = $('[data-blocchi="' + l + '"]'); if (!p) return '';
    return $$('textarea, input[type=text]', p).map(function (c) { return c.value; }).join('\n');
  }
  function parole(t) { var m = t.match(/[\p{L}\p{N}]+/gu); return m ? m.length : 0; }
  var riquadro = $('[data-controllo]'), voci = $('[data-controllo-voci]');
  function controlla() {
    conta();
    if (!riquadro) return;
    riquadro.hidden = false;
    var it = $('[data-pannello-lingua="it"]');
    var v = function (k) { var c = it.querySelector('[data-campo="' + k + '"]'); return c ? c.value.trim() : ''; };
    var testo = testoDi('it'), n = parole(testo);
    var h2 = $$('[data-blocchi="it"] [data-tipo="titolo"]').length;
    var img = $('[data-immagine-evidenza]'), o = img && img.options[img.selectedIndex];
    var daVer = ((testo + testoDi('en')).match(/\[(da verificare|to be checked)/gi) || []).length;
    var descr = v('seo_descrizione') || v('riassunto');
    var r = [
      [v('titolo').length >= 20 && v('titolo').length <= 70 ? 'ok' : '', 'Titolo: ' + v('titolo').length + ' caratteri (tra 20 e 70).'],
      [v('riassunto') ? 'ok' : '', v('riassunto') ? 'Riassunto scritto.' : 'Manca il riassunto (si vede nelle schede e nel feed).'],
      [n >= 300 ? 'ok' : '', n + ' parole' + (n >= 300 ? '.' : ': per Google ne servono almeno 300.')],
      [h2 || n < 500 ? 'ok' : '', h2 ? h2 + (h2 === 1 ? ' titolo di sezione.' : ' titoli di sezione.') : 'Nessun titolo di sezione: aiutano chi legge e Google.'],
      [o && o.value ? (o.getAttribute('data-alt') ? 'ok' : '') : '', o && o.value ? (o.getAttribute('data-alt') ? 'Immagine in evidenza con testo alternativo.' : 'L\'immagine in evidenza non ha il testo alternativo (libreria).') : 'Nessuna immagine in evidenza: il link condiviso userà quella del sito.'],
      [descr.length >= 70 && descr.length <= 160 ? 'ok' : '', 'Descrizione per Google: ' + descr.length + ' caratteri (tra 120 e 155).'],
      [$('[name=categoria_id]').value !== '0' ? 'ok' : '', $('[name=categoria_id]').value !== '0' ? 'Categoria scelta.' : 'Nessuna categoria.'],
      [daVer ? 'no' : 'ok', daVer ? (daVer === 1 ? '1 punto' : daVer + ' punti') + ' «[da verificare]»: senza toglierli non si pubblica.' : 'Nessun punto da verificare.']
    ];
    var en = $('[data-pannello-lingua="en"] [data-campo="titolo"]'), enPub = $('[data-pubblica-en]');
    if (en && en.value.trim()) r.push([enPub && enPub.checked ? 'ok' : '', enPub && enPub.checked ? 'Versione inglese: si pubblica con l\'italiano.' : 'Versione inglese ferma (non si vede).']);
    voci.innerHTML = '';
    r.forEach(function (x) { var li = document.createElement('li'); if (x[0]) li.className = x[0]; li.textContent = x[1]; voci.appendChild(li); });
    var st = $('[data-stato-en]'); if (st && en) st.textContent = en.value.trim() ? (enPub && enPub.checked ? '· pubblicata' : '· ferma') : '· vuota';
  }
  var attesa;
  f.addEventListener('input', function (e) {
    if (e.target.matches('textarea[data-cresce]')) cresci(e.target);
    clearTimeout(attesa); attesa = setTimeout(controlla, 250);
  });
  f.addEventListener('change', function () { clearTimeout(attesa); attesa = setTimeout(controlla, 100); });
  controlla();

  // ------------------------------------------------------------ assistente
  var esito = $('[data-ai-esito]');
  function haTesto(l) {
    var p = $('[data-pannello-lingua="' + l + '"]');
    return !!(p.querySelector('[data-campo="titolo"]').value.trim() || testoDi(l).trim());
  }
  function metti(l, k, v) { var c = $('[data-pannello-lingua="' + l + '"] [data-campo="' + k + '"]'); if (c && typeof v === 'string') { c.value = v; if (c.matches('textarea[data-cresce]')) cresci(c); } }
  function riempiBlocco(el, b) {
    var campo = function (k) { return el.querySelector('[name$="[' + k + ']"]'); };
    ['testo', 'autore', 'didascalia', 'url', 'domanda', 'risposta'].forEach(function (k) { if (typeof b[k] === 'string' && campo(k)) campo(k).value = b[k]; });
    if (b.voci && campo('voci')) campo('voci').value = [].concat(b.voci).join('\n');
    if (campo('livello')) campo('livello').value = String(b.livello === 3 ? 3 : 2);
    if (campo('numerato')) campo('numerato').checked = !!b.numerato;
    if (b.media && campo('media')) { campo('media').value = String(b.media); anteprimaFoto(campo('media')); }
  }
  function mettiBlocchi(l, blocchi) {
    var lista = $('[data-blocchi="' + l + '"]');
    lista.innerHTML = '';
    blocchi.forEach(function (b) { var el = nuovoBlocco(l, b.tipo); if (!el) return; riempiBlocco(el, b); lista.appendChild(el); });
    aggiornaFrecce(lista); preparaBlocco(lista);
  }
  function dice(testo, tono) {
    esito.innerHTML = '';
    var p = document.createElement('p'); p.className = 'small'; p.style.margin = '0';
    if (tono === 'err') p.style.color = 'var(--alert)';
    p.textContent = testo; esito.appendChild(p);
  }
  function assistente(b) {
    var compito = b.getAttribute('data-ai');
    if (compito === 'bozza' && !$('#ai-arg').value.trim()) { $('#ai-arg').focus(); dice('Scrivi l\'argomento o il titolo dell\'articolo.', 'err'); return; }
    if (compito === 'bozza' && haTesto('it') && !confirm('Sostituire titolo e testo in italiano con la bozza dell\'assistente? (Quello di adesso resta nell\'ultima revisione salvata.)')) return;
    if (compito === 'inglese' && haTesto('en') && !confirm('Sostituire la versione inglese con la traduzione dell\'assistente?')) return;
    var dati = new FormData(f);
    dati.append('compito', compito);
    var bottoni = $$('[data-ai]');
    bottoni.forEach(function (x) { x.disabled = true; });
    b.setAttribute('aria-busy', 'true');
    dice(compito === 'bozza' || compito === 'inglese' ? 'L\'assistente scrive… può volerci fino a un minuto.' : 'L\'assistente ci pensa…');
    fetch(base + '/admin/blog/assistente', { method: 'POST', body: dati, credentials: 'same-origin', headers: { 'X-MHW-Blog': '1' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, errore: 'Il server non ha risposto come previsto: riprova tra poco.' }; }); })
      .then(function (j) {
        if (!j.ok) { dice(j.errore || 'L\'assistente non ha risposto.', 'err'); return; }
        var x = j.risultato;
        if (compito === 'bozza') {
          mostraLingua('it');
          ['titolo', 'riassunto', 'seo_titolo', 'seo_descrizione'].forEach(function (k) { metti('it', k, x[k]); });
          mettiBlocchi('it', x.blocchi);
          dice('Bozza inserita: rileggila e correggila prima di salvare.' + (x.da_verificare ? ' Ci sono ' + x.da_verificare + ' punti «[da verificare]» da controllare.' : ''));
          $('[data-pannello-lingua="it"] [data-campo="titolo"]').focus();
        } else if (compito === 'titoli') {
          dice('Scegline uno (sostituisce il titolo in italiano):');
          x.titoli.forEach(function (t) {
            var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'btn btn--ghost btn--sm'; bt.textContent = t;
            bt.addEventListener('click', function () { metti('it', 'titolo', t); sporco = sporcoAuto = true; controlla(); annuncia('Titolo cambiato.'); });
            esito.appendChild(bt);
          });
        } else if (compito === 'riassunto') {
          metti('it', 'riassunto', x.riassunto); dice('Riassunto inserito in italiano.');
        } else if (compito === 'seo') {
          metti('it', 'seo_titolo', x.seo_titolo); metti('it', 'seo_descrizione', x.seo_descrizione);
          var d = $('[data-pannello-lingua="it"] [data-google]'); if (d) d.open = true;
          dice('Titolo e descrizione per Google inseriti (in «Su Google»).');
        } else if (compito === 'inglese') {
          ['titolo', 'riassunto', 'seo_titolo', 'seo_descrizione'].forEach(function (k) { metti('en', k, x[k]); });
          mettiBlocchi('en', x.blocchi);
          mostraLingua('en');
          dice('Versione inglese inserita: rileggila, poi spunta «Pubblica anche la versione inglese» quando è pronta.');
        }
        sporco = sporcoAuto = true; controlla();
      })
      .catch(function () { dice('Connessione interrotta: l\'assistente non ha risposto.', 'err'); })
      .then(function () { bottoni.forEach(function (x) { x.disabled = false; }); b.removeAttribute('aria-busy'); });
  }
})();
