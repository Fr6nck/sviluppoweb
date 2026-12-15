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

  /* Photos on their way. Until a file arrives, its blurred stand-in (a few hundred bytes written in the page) shows
     behind it instead of an empty block; set through the CSSOM, which the CSP allows. And files start loading about
     a screen and a half before they are reached: Safari and Firefox wait until a lazy photo is almost on screen. */
  $$('img[data-lqip]').forEach(function (img) {
    if (img.complete && img.naturalWidth) { return; }
    img.style.backgroundImage = 'url("' + img.getAttribute('data-lqip') + '")';
    img.classList.add('has-lqip');
  });
  if ('IntersectionObserver' in window) {
    var early = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) { entry.target.loading = 'eager'; early.unobserve(entry.target); }
      });
    }, { rootMargin: '150% 0px' });
    // The opening photos load one ahead with the slider; the menu photos when the menu opens.
    $$('img[loading="lazy"]').forEach(function (img) { if (!img.closest('.slide, .menu')) { early.observe(img); } });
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
        // A photograph is not faded (it stays visible and only settles): only blocks that are nothing but a picture.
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

  /* Opening slider. The photos change by themselves every few seconds (never under "reduce motion"), stop while
     the keyboard is on the controls, while the opening is off screen or the tab is hidden, and can be paused
     for good with the round button (WCAG 2.2.2). A new photo is laid over the old one in stepped bands, like the
     tiers of the amphitheatre: next comes in from the right, back from the left, as the arrows and the swipe say. */
  var slider = $('[data-slider]');
  var sliderNav = $('[data-slider-nav]');
  if (slider && sliderNav) {
    var hero = slider.closest('section');
    var slides = $$('.slide', slider);
    var caption = $('[data-slider-caption]', sliderNav);
    var nowLine = $('.slider__now', sliderNav);
    var number = $('[data-slider-n]', sliderNav);
    var dots = $$('[data-slide-to]', sliderNav);
    var playButton = $('[data-slider-toggle]', sliderNav);
    var playLabel = $('[data-label-pause]', playButton);
    var SHOW = 7000;
    var MOVE = reduced ? 0 : 1600;
    var current = 0;
    var playing = !reduced;
    var holds = {};
    var timer = null;
    var cleanup = null;
    var startedAt = 0;
    var left = SHOW;
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };

    sliderNav.hidden = false;
    hero.classList.add('has-slider');
    hero.style.setProperty('--slide-time', SHOW + 'ms');
    slides.forEach(function (slide, i) { if (i) { slide.setAttribute('aria-hidden', 'true'); } });
    // The other photos are lazy in the page. Only the next one is fetched ahead (after the page has loaded, then at
    // each change): fetching all five at once took a phone's bandwidth away from the photos further down the page.
    // A jump with the dots to one not fetched yet shows its blurred stand-in for a moment.
    var warm = function (i) {
      var slide = slides[(i + slides.length) % slides.length];
      var img = $('img', slide);
      slide.classList.add('is-ready');
      if (img && img.loading !== 'eager') { img.loading = 'eager'; }
    };
    window.addEventListener('load', function () { warm(1); });

    // The bands: a clip-path polygon with one step per band. Each band starts a little after the one above and
    // eases on its own, which no single CSS timing can do, so the frames are worked out here (40 are smooth enough).
    var easeBand = function (p) { return p < 0.5 ? 8 * p * p * p * p : 1 - Math.pow(2 - 2 * p, 4) / 2; };
    var tiers = function (slide, back) {
      if (!slide.animate) { return null; } // very old browsers: the photo just changes
      var bands = window.innerWidth < 600 ? 4 : 5;
      var lag = 0.09;
      var span = 1 - lag * (bands - 1);
      var frames = [];
      for (var f = 0; f <= 40; f++) {
        var points = [back ? '0% 0%' : '100% 0%'];
        for (var k = 0; k < bands; k++) {
          var done = easeBand(Math.min(1, Math.max(0, (f / 40 - k * lag) / span)));
          var edge = (back ? 100 * done : 100 - 100 * done).toFixed(2) + '% ';
          points.push(edge + (100 * k / bands).toFixed(2) + '%', edge + (100 * (k + 1) / bands).toFixed(2) + '%');
        }
        points.push(back ? '0% 100%' : '100% 100%');
        frames.push({ clipPath: 'polygon(' + points.join(', ') + ')' });
      }
      return slide.animate(frames, { duration: MOVE, easing: 'linear', fill: 'both' });
    };

    var held = function () { return Object.keys(holds).some(function (k) { return holds[k]; }); };
    var restartDot = function () {
      hero.classList.remove('is-playing');
      void hero.offsetWidth; // restart the fill of the current line from zero
      hero.classList.toggle('is-playing', playing);
    };
    var tick = function () {
      clearTimeout(timer);
      if (!playing || held()) { return; }
      startedAt = Date.now();
      timer = setTimeout(function () { go(current + 1, 1); }, left);
    };
    var update = function () {
      caption.textContent = slides[current].getAttribute('data-caption') || '';
      number.textContent = pad(current + 1);
      dots.forEach(function (dot, i) {
        if (i === current) { dot.setAttribute('aria-current', 'true'); } else { dot.removeAttribute('aria-current'); }
        dot.classList.toggle('is-done', i < current);
      });
    };
    var go = function (next, dir) {
      next = (next + slides.length) % slides.length;
      if (next === current) { return; }
      var from = slides[current];
      var to = slides[next];
      if (cleanup) { cleanup(); }
      from.classList.remove('is-active');
      from.classList.add('is-leaving');
      from.setAttribute('aria-hidden', 'true');
      to.removeAttribute('aria-hidden');
      to.classList.add('is-active');
      var bandsMove = null;
      if (MOVE) {
        slider.classList.toggle('is-back', dir < 0);
        to.classList.add('is-entering');
        bandsMove = tiers(to, dir < 0);
      }
      cleanup = function () {
        clearTimeout(cleanTimer);
        if (bandsMove) { bandsMove.cancel(); } // a click mid-way: this photo is shown whole before the next one comes
        from.classList.remove('is-leaving');
        to.classList.remove('is-entering');
        cleanup = null;
      };
      // Wait for the slower drift of the photo underneath (1.9s in the style sheet) before clearing the classes.
      var cleanTimer = setTimeout(cleanup, MOVE + 400);
      current = next;
      update();
      warm(next + (dir < 0 ? -1 : 1));
      if (MOVE) {
        nowLine.classList.remove('is-new');
        void nowLine.offsetWidth; // restart the rise of the name and number
        nowLine.classList.add('is-new');
      }
      left = SHOW;
      restartDot();
      tick();
    };
    var setPlaying = function (on) {
      playing = on;
      hero.classList.toggle('is-paused', !on);
      playLabel.textContent = playLabel.getAttribute(on ? 'data-label-pause' : 'data-label-play');
      // Announce the photo name only when it changes because someone asked.
      caption.setAttribute('aria-live', on ? 'off' : 'polite');
      left = SHOW;
      restartDot();
      tick();
    };
    var hold = function (why, on) {
      if (!!holds[why] === on) { return; }
      var wasHeld = held();
      holds[why] = on;
      if (!wasHeld && held()) {
        clearTimeout(timer);
        left = Math.max(400, left - (Date.now() - startedAt));
        hero.classList.add('is-held');
      } else if (wasHeld && !held()) {
        hero.classList.remove('is-held');
        tick();
      }
    };

    $('[data-slider-prev]', sliderNav).addEventListener('click', function () { go(current - 1, -1); });
    $('[data-slider-next]', sliderNav).addEventListener('click', function () { go(current + 1, 1); });
    playButton.addEventListener('click', function () { setPlaying(!playing); });
    dots.forEach(function (dot, i) {
      dot.addEventListener('click', function () { go(i, i < current ? -1 : 1); });
    });
    // Arrow keys while the focus is on the controls.
    sliderNav.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowRight') { go(current + 1, 1); } else if (event.key === 'ArrowLeft') { go(current - 1, -1); }
    });
    hero.addEventListener('focusin', function (event) { hold('focus', !!event.target.closest('[data-slider-nav]')); });
    hero.addEventListener('focusout', function (event) { if (!hero.contains(event.relatedTarget)) { hold('focus', false); } });
    document.addEventListener('visibilitychange', function () { hold('tab', document.hidden); });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) { hold('away', !entries[0].isIntersecting); }, { threshold: 0.15 }).observe(slider);
    }
    // Swipe: a clear sideways move on the opening changes the photo; vertical moves keep scrolling the page.
    var downX = null;
    var downY = 0;
    hero.addEventListener('pointerdown', function (event) {
      downX = event.target.closest('a, button, input') ? null : event.clientX;
      downY = event.clientY;
    });
    hero.addEventListener('pointerup', function (event) {
      if (downX === null) { return; }
      var dx = event.clientX - downX;
      var dy = event.clientY - downY;
      downX = null;
      if (Math.abs(dx) > 44 && Math.abs(dx) > Math.abs(dy) * 1.4) { go(current + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1); }
    });
    hero.addEventListener('pointercancel', function () { downX = null; });

    setPlaying(playing);
  }

  /* Map: on narrow screens it keeps its size and scrolls sideways; start with the house in the middle.
     The pins drop in once the map is on screen. */
  var map = $('[data-map]');
  if (map) {
    var mapScroll = $('.map__scroll', map);
    var centre = function () {
      var focus = parseFloat(mapScroll.getAttribute('data-focus'));
      if (focus && mapScroll.scrollWidth > mapScroll.clientWidth) {
        mapScroll.scrollLeft = mapScroll.scrollWidth * focus - mapScroll.clientWidth / 2;
      }
    };
    centre();
    window.addEventListener('load', centre);
    if ('IntersectionObserver' in window) {
      var seen = new IntersectionObserver(function (entries) {
        if (entries[0].isIntersecting) { map.classList.add('is-in'); seen.disconnect(); }
      }, { threshold: 0.3 });
      seen.observe(map);
    } else {
      map.classList.add('is-in');
    }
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
