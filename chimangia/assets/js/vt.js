/* ChiMangia — passaggio morbido tra le pagine.
 * Caricato subito (senza «defer») perché l'evento della pagina nuova arriva prima del primo disegno.
 * Se una navigazione veloce interrompe l'animazione il browser lo segnala come errore: qui lo si ignora. */
(function () {
  'use strict';
  var quiet = function (e) {
    var vt = e && e.viewTransition;
    if (!vt) { return; }
    ['ready', 'finished', 'updateCallbackDone'].forEach(function (k) {
      if (vt[k] && typeof vt[k].catch === 'function') { vt[k].catch(function () {}); }
    });
  };
  window.addEventListener('pageswap', quiet);
  window.addEventListener('pagereveal', quiet);
})();
