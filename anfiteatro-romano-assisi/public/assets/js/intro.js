/*
 * Runs before the first paint (small, in <head>, not deferred) and only decides which opening the page gets:
 * - "intro": the first public page of a visit shows the brick sheet with the name, then the sheet lifts;
 * - "arrive": a page reached through the scripted page transition starts covered and is uncovered.
 * It must be this early: decided later, the page would flash before the sheet covers it.
 * Nothing is stored but two flags in sessionStorage (this tab only, gone when the tab closes; no cookie).
 * With "reduce motion", or when storage is refused, the page simply appears.
 */
(function () {
  'use strict';
  var root = document.documentElement;
  // The browser drops a page transition when the window changes size half-way (a phone turned, a window resized)
  // and reports it as an error nobody handled. Nothing is wrong: the new page is simply shown at once.
  var quiet = function (event) {
    var t = event.viewTransition;
    if (t) { [t.ready, t.finished, t.updateCallbackDone].forEach(function (p) { if (p && p.catch) { p.catch(function () {}); } }); }
  };
  window.addEventListener('pagereveal', quiet);
  window.addEventListener('pageswap', quiet);
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
  var store;
  try { store = window.sessionStorage; store.getItem('seen'); } catch (e) { return; }
  var entry = window.performance && performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
  var back = entry && entry.type === 'back_forward';
  var drop = function (names, after) {
    window.setTimeout(function () { names.forEach(function (n) { root.classList.remove(n); }); }, after);
  };

  if (store.getItem('veil')) {
    store.removeItem('veil');
    if (!back) { root.classList.add('arrive'); drop(['arrive'], 1000); }
    return;
  }
  if (!store.getItem('seen') && !back) {
    store.setItem('seen', '1');
    // "intro-wait" holds the page's own opening until the sheet starts to lift, so the two are seen in sequence.
    root.classList.add('intro', 'intro-wait');
    drop(['intro-wait'], 1500);
    drop(['intro'], 2700);
  }
})();
