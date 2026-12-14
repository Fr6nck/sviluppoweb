/* Anfiteatro Romano Assisi — comfort layer. Every page and form works without this file. */
(function () {
  'use strict';

  // Tells the style sheet that scripts run: only then may the header stay fixed (it needs the scroll to change colour).
  document.documentElement.classList.add('js');

  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  /* Header: clear over the opening photograph, solid once the page has moved. */
  var header = $('[data-header]');
  var lastY = window.scrollY;
  var onScroll = function () {
    var y = window.scrollY;
    header.classList.toggle('is-scrolled', y > 60);
    // Away only after a real move down, well past the top; any move up brings it back.
    if (Math.abs(y - lastY) > 6) {
      header.classList.toggle('is-away', y > lastY && y > 320 && !document.documentElement.classList.contains('menu-open'));
      lastY = y;
    }
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* Full-screen menu. <dialog> gives the focus trap, Esc and an inert page for free. */
  var menu = $('[data-menu]');
  var toggle = $('[data-menu-open]');
  if (menu && toggle && menu.showModal) {
    toggle.setAttribute('role', 'button');
    toggle.setAttribute('aria-expanded', 'false');
    var openMenu = function (event) {
      event.preventDefault();
      menu.showModal();
      toggle.setAttribute('aria-expanded', 'true');
      document.documentElement.classList.add('menu-open');
    };
    toggle.addEventListener('click', openMenu);
    toggle.addEventListener('keydown', function (event) { if (event.key === ' ') { openMenu(event); } });
    // Closing is animated: the sheet folds back, then the dialog really closes. Esc stays instant: a keyboard user asked to leave, not to watch.
    var closeMenu = function () {
      if (reduced) { menu.close(); return; }
      menu.classList.add('is-closing');
      window.setTimeout(function () { menu.classList.remove('is-closing'); menu.close(); }, 360);
    };
    $('[data-menu-close]', menu).addEventListener('click', closeMenu);
    menu.addEventListener('close', function () {
      toggle.setAttribute('aria-expanded', 'false');
      document.documentElement.classList.remove('menu-open');
      toggle.focus();
    });
  }

  /* Scroll reveals: only elements still below the fold are hidden, so nothing flashes. */
  if (!reduced && 'IntersectionObserver' in window) {
    var revealer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) { entry.target.classList.add('is-in'); revealer.unobserve(entry.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    var batch = 0;
    var batchTimer = null;
    $$('.reveal').forEach(function (el) {
      if (el.getBoundingClientRect().top > window.innerHeight) {
        el.classList.add('will-reveal');
        // A photograph is uncovered instead of faded: only blocks that are nothing but a picture.
        if (el.querySelector('img') && !el.textContent.replace(/\s/g, '')) { el.classList.add('will-curtain'); }
        revealer.observe(el);
      }
    });
    // Elements that arrive together do not move together: each one starts a little after the one before.
    var stagger = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        entry.target.style.setProperty('--stagger', (Math.min(batch, 6) * 0.08) + 's');
        batch++;
        stagger.unobserve(entry.target);
      });
      window.clearTimeout(batchTimer);
      batchTimer = window.setTimeout(function () { batch = 0; }, 120);
    }, { rootMargin: '0px 0px -2% 0px' });
    $$('.will-reveal').forEach(function (el) { stagger.observe(el); });
  }

  /* Booking bar: departure can never be earlier than arrival + minimum stay. */
  $$('[data-booking-bar]').forEach(function (bar) {
    var arrival = $('[data-arrival]', bar);
    var departure = $('[data-departure]', bar);
    var sync = function () {
      if (!arrival.value) { return; }
      var min = new Date(arrival.value + 'T00:00:00Z');
      min.setUTCDate(min.getUTCDate() + parseInt(arrival.getAttribute('data-min-nights'), 10));
      var iso = min.toISOString().slice(0, 10);
      departure.min = iso;
      if (departure.value && departure.value < iso) { departure.value = iso; }
    };
    arrival.addEventListener('change', sync);
    sync();
  });

  /* Sticky "Book · Write to us" pill on phones, once the booking bar has left the screen. */
  var pill = $('[data-sticky-pill]');
  var firstBar = $('[data-booking-bar]');
  if (pill && 'IntersectionObserver' in window) {
    if (firstBar) {
      new IntersectionObserver(function (entries) {
        // Only once the bar has been scrolled past, not while it is still below.
        pill.hidden = entries[0].isIntersecting || entries[0].boundingClientRect.top > 0;
      }).observe(firstBar);
    } else {
      pill.hidden = false;
    }
  }

  /* Gallery lightbox: keyboard (arrows, Esc), buttons and swipe. Without JS the links open the photo. */
  var lightbox = $('[data-lightbox]');
  var links = $$('[data-gallery] a');
  if (lightbox && lightbox.showModal && links.length) {
    var img = $('[data-lightbox-img]', lightbox);
    var caption = $('[data-lightbox-caption]', lightbox);
    var count = $('[data-lightbox-count]', lightbox);
    var index = 0;
    var show = function (i, direction) {
      index = (i + links.length) % links.length;
      img.classList.remove('is-next', 'is-prev');
      if (direction && !reduced) {
        void img.offsetWidth; // restart the animation for the new photograph
        img.classList.add(direction > 0 ? 'is-next' : 'is-prev');
      }
      img.src = links[index].href;
      img.alt = links[index].getAttribute('data-caption');
      caption.textContent = img.alt;
      count.textContent = (index + 1) + ' / ' + links.length;
    };
    links.forEach(function (link, i) {
      link.addEventListener('click', function (event) { event.preventDefault(); show(i); lightbox.showModal(); });
    });
    $('[data-lightbox-prev]', lightbox).addEventListener('click', function () { show(index - 1, -1); });
    $('[data-lightbox-next]', lightbox).addEventListener('click', function () { show(index + 1, 1); });
    var closeBox = function () {
      if (reduced) { lightbox.close(); return; }
      lightbox.classList.add('is-closing');
      window.setTimeout(function () { lightbox.classList.remove('is-closing'); lightbox.close(); }, 360);
    };
    $('[data-lightbox-close]', lightbox).addEventListener('click', closeBox);
    lightbox.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowLeft') { show(index - 1, -1); }
      if (event.key === 'ArrowRight') { show(index + 1, 1); }
    });
    lightbox.addEventListener('close', function () { links[index].focus(); });
    var startX = null;
    lightbox.addEventListener('touchstart', function (event) { startX = event.touches[0].clientX; }, { passive: true });
    lightbox.addEventListener('touchend', function (event) {
      if (startX === null) { return; }
      var dx = event.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 50) { show(index + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1); }
      startX = null;
    });
  }

  /* Questions: the answer opens and closes by height instead of snapping. Without this, <details> works as usual. */
  if (!reduced && 'animate' in document.documentElement) {
    $$('.faq details').forEach(function (details) {
      var summary = $('summary', details);
      var running = null;
      summary.addEventListener('click', function (event) {
        event.preventDefault();
        if (running) { running.cancel(); }
        var opening = !details.open;
        var from = details.offsetHeight;
        if (opening) { details.open = true; }
        var to = opening ? details.offsetHeight : summary.offsetHeight + 1;
        details.style.overflow = 'hidden';
        running = details.animate({ height: [from + 'px', to + 'px'] }, { duration: 520, easing: 'cubic-bezier(0.23, 1, 0.32, 1)' });
        running.onfinish = running.oncancel = function () {
          if (!opening) { details.open = false; }
          details.style.overflow = '';
          running = null;
        };
      });
    });
  }

  /* Depth: the opening photograph moves slower than the page, the name a little faster. Transform only, one frame at a time. */
  if (!reduced) {
    var layers = $$('[data-parallax] picture').map(function (el) { return { el: el, speed: 0.22 }; })
      .concat($$('[data-drift]').map(function (el) { return { el: el, speed: -0.08 }; }));
    if (layers.length) {
      var ticking = false;
      var drift = function () {
        var y = window.scrollY;
        if (y < window.innerHeight * 1.2) {
          layers.forEach(function (layer) { layer.el.style.transform = 'translate3d(0,' + (y * layer.speed).toFixed(1) + 'px,0)'; });
        }
        ticking = false;
      };
      window.addEventListener('scroll', function () {
        if (!ticking) { ticking = true; window.requestAnimationFrame(drift); }
      }, { passive: true });
      drift();
    }
  }

  /* Page changes where the browser has no view transitions of its own: the brick sheet rises, then the next page
     (see intro.js) starts covered and is uncovered. Only plain clicks on our own pages; anything else is left alone. */
  if (!reduced && !('CSSViewTransitionRule' in window)) {
    var root = document.documentElement;
    document.addEventListener('click', function (event) {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
      var link = event.target.closest ? event.target.closest('a[href]') : null;
      if (!link || link.target || link.hasAttribute('download') || link.origin !== window.location.origin) { return; }
      if (link.pathname === window.location.pathname && link.search === window.location.search) { return; } // same page: anchors
      if (/^\/admin|\.[a-z0-9]{2,5}$/i.test(link.pathname)) { return; } // owner area and files have no sheet waiting
      try { window.sessionStorage.setItem('veil', '1'); } catch (e) { return; }
      event.preventDefault();
      root.classList.add('leaving');
      window.setTimeout(function () { window.location.href = link.href; }, 440);
    });
    // Coming back with the browser's Back button restores the page as it was left: take the sheet off again.
    window.addEventListener('pageshow', function (event) {
      if (event.persisted) {
        root.classList.remove('leaving');
        try { window.sessionStorage.removeItem('veil'); } catch (e) { /* nothing to clean */ }
      }
    });
  }

  /* Pointer-only extras: any-side fill, magnetic button, cursor label. Never on touch, never with reduced motion. */
  if (finePointer && !reduced) {
    $$('[data-fill]').forEach(function (button) {
      button.addEventListener('pointerenter', function (event) {
        var box = button.getBoundingClientRect();
        button.style.setProperty('--x', (event.clientX - box.left) + 'px');
        button.style.setProperty('--y', (event.clientY - box.top) + 'px');
      });
    });
    $$('[data-magnetic]').forEach(function (button) {
      button.addEventListener('pointermove', function (event) {
        var box = button.getBoundingClientRect();
        var dx = (event.clientX - box.left - box.width / 2) * 0.18;
        var dy = (event.clientY - box.top - box.height / 2) * 0.28;
        button.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
      });
      button.addEventListener('pointerleave', function () { button.style.transform = ''; });
    });
    var cursor = document.createElement('div');
    cursor.className = 'cursor';
    cursor.setAttribute('aria-hidden', 'true');
    document.body.appendChild(cursor);
    var cx = 0, cy = 0, tx = 0, ty = 0, following = false;
    var follow = function () {
      cx += (tx - cx) * 0.2; cy += (ty - cy) * 0.2;
      cursor.style.transform = 'translate(' + cx.toFixed(1) + 'px,' + cy.toFixed(1) + 'px)';
      if (Math.abs(tx - cx) + Math.abs(ty - cy) > 0.3) { window.requestAnimationFrame(follow); } else { following = false; }
    };
    document.addEventListener('pointermove', function (event) {
      tx = event.clientX; ty = event.clientY;
      if (!following) { following = true; window.requestAnimationFrame(follow); }
      var target = event.target.closest ? event.target.closest('[data-cursor]') : null;
      if (target) { cursor.textContent = target.getAttribute('data-cursor'); }
      cursor.classList.toggle('is-on', !!target);
    }, { passive: true });
  }
})();
