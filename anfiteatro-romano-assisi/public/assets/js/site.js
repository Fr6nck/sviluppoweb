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
  var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 60); };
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
    $('[data-menu-close]', menu).addEventListener('click', function () { menu.close(); });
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
    $$('.reveal').forEach(function (el) {
      if (el.getBoundingClientRect().top > window.innerHeight) {
        el.classList.add('will-reveal');
        revealer.observe(el);
      }
    });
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
    var show = function (i) {
      index = (i + links.length) % links.length;
      img.src = links[index].href;
      img.alt = links[index].getAttribute('data-caption');
      caption.textContent = img.alt;
      count.textContent = (index + 1) + ' / ' + links.length;
    };
    links.forEach(function (link, i) {
      link.addEventListener('click', function (event) { event.preventDefault(); show(i); lightbox.showModal(); });
    });
    $('[data-lightbox-prev]', lightbox).addEventListener('click', function () { show(index - 1); });
    $('[data-lightbox-next]', lightbox).addEventListener('click', function () { show(index + 1); });
    $('[data-lightbox-close]', lightbox).addEventListener('click', function () { lightbox.close(); });
    lightbox.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowLeft') { show(index - 1); }
      if (event.key === 'ArrowRight') { show(index + 1); }
    });
    lightbox.addEventListener('close', function () { links[index].focus(); });
    var startX = null;
    lightbox.addEventListener('touchstart', function (event) { startX = event.touches[0].clientX; }, { passive: true });
    lightbox.addEventListener('touchend', function (event) {
      if (startX === null) { return; }
      var dx = event.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 50) { show(index + (dx < 0 ? 1 : -1)); }
      startX = null;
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
    document.addEventListener('pointermove', function (event) {
      cursor.style.transform = 'translate(' + event.clientX + 'px,' + event.clientY + 'px)';
      var target = event.target.closest ? event.target.closest('[data-cursor]') : null;
      if (target) { cursor.textContent = target.getAttribute('data-cursor'); }
      cursor.classList.toggle('is-on', !!target);
    }, { passive: true });
  }
})();
