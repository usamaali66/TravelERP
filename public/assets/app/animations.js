/*
 * Your Flight Hub Ltd animation helpers. No dependencies.
 *
 * Declarative API (see docs/ANIMATIONS.md):
 *   data-anim="fade-up|fade-in|slide-left|slide-right|zoom-in|pop|draw|float|pulse|shake|fly-in"
 *   data-anim-delay="1..10"      each step is 60 ms
 *   data-anim-stagger            on a parent: cascades its children
 *   data-count-to="1248"         count-up (data-decimals, data-prefix, data-suffix)
 *   data-draw                    SVG stroke draws itself
 *   data-parallax="0.2"          moves slower than the scroll
 *   data-grow="x|y"              bar grows from its baseline
 *
 * Imperative API: window.YF.anim.{ ripple, countTo, tick, flip, routeBar, confetti, sparkle, ghost, pulseOnce, refresh }
 */
(function () {
  'use strict';

  var root = document.documentElement;
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  var planeSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.5 3.2c-.7-.7-2.2-.4-3.2.6l-3.4 3.4L5.2 5.1 3.7 6.6l7.7 4.3-3.6 3.6-2.6-.4-1.3 1.3 3.4 1.6 1.6 3.4 1.3-1.3-.4-2.6 3.6-3.6 4.3 7.7 1.5-1.5-2.1-9.7 3.4-3.4c1-1 1.3-2.5.6-3.2z"/></svg>';

  function isOff() {
    return reduced.matches || (document.body && document.body.classList.contains('anim-off'));
  }

  /* ---------- Reveal on scroll (once) ---------- */
  var revealer = null;
  var waiting = new Map(); // watched element -> everything revealed when it comes into view

  function reveal(el) {
    el.classList.add('is-in');
    if (el.hasAttribute('data-count-to')) { countTo(el); }
  }

  function prepare(scope) {
    scope = scope || document;

    scope.querySelectorAll('[data-anim-stagger]').forEach(function (parent) {
      var kind = parent.getAttribute('data-anim-stagger') || 'fade-up';
      Array.prototype.forEach.call(parent.children, function (child, i) {
        if (!child.hasAttribute('data-anim')) { child.setAttribute('data-anim', kind); }
        child.style.setProperty('--anim-step', Math.min(i, 14));
      });
    });

    scope.querySelectorAll('tbody.stagger-rows > tr, .header-notification-list > *').forEach(function (row) {
      var i = Array.prototype.indexOf.call(row.parentNode.children, row);
      row.style.setProperty('--i', Math.min(i, 20));
    });

    scope.querySelectorAll('[data-draw]').forEach(function (path) {
      if (path.getTotalLength) {
        try { path.style.setProperty('--len', Math.ceil(path.getTotalLength())); } catch (e) { /* not rendered yet */ }
      }
    });

    var targets = scope.querySelectorAll('[data-anim]:not(.is-in), [data-draw]:not(.is-in), [data-count-to]:not(.is-in), .progress-fill:not(.is-in), [data-grow]:not(.is-in)');
    if (!('IntersectionObserver' in window) || isOff()) {
      targets.forEach(reveal);
      return;
    }
    if (!revealer) {
      revealer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            (waiting.get(entry.target) || [entry.target]).forEach(reveal);
            waiting.delete(entry.target);
            revealer.unobserve(entry.target);
          }
        });
      // threshold 0: reveal as soon as any part is on screen. A ratio threshold never fires for blocks
      // much taller than the screen (a long bookings table), which then stayed invisible until scrolled.
      }, { threshold: 0, rootMargin: '0px 0px -4% 0px' });
    }
    // A bar that has not grown yet has no width or height, and the observer can miss it (it did at
    // half-pixel positions, leaving the bar empty), so for bars the track around it is watched.
    targets.forEach(function (el) {
      var seen = el.matches('.progress-fill, [data-grow]') ? el.parentNode : el;
      var list = waiting.get(seen) || [];
      if (list.indexOf(el) === -1) { list.push(el); }
      waiting.set(seen, list);
      revealer.observe(seen);
    });
  }

  /* ---------- Count-up and odometer tick ---------- */
  function format(value, el) {
    var decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
    var text = Number(value).toLocaleString('en-GB', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    return (el.getAttribute('data-prefix') || '') + text + (el.getAttribute('data-suffix') || '');
  }

  function countTo(el, target) {
    var end = parseFloat(target !== undefined ? target : el.getAttribute('data-count-to'));
    if (isNaN(end)) { return; }
    var start = parseFloat(el.getAttribute('data-count-from') || '0');
    if (isOff()) { el.textContent = format(end, el); return; }
    var duration = 900;
    var began = null;
    function frame(now) {
      if (began === null) { began = now; }
      var p = Math.min(1, (now - began) / duration);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = format(start + (end - start) * eased, el);
      if (p < 1) { requestAnimationFrame(frame); } else { el.setAttribute('data-count-from', end); }
    }
    requestAnimationFrame(frame);
  }

  function restart(el, className) {
    if (isOff()) { return; }
    el.classList.remove(className);
    void el.offsetWidth;
    el.classList.add(className);
  }

  /** Change a number/text with an odometer-style tick. */
  function tick(el, text) {
    if (el.textContent === String(text)) { return; }
    el.textContent = text;
    restart(el, 'is-tick');
  }

  /** Change a value with a departure-board split-flap flip. */
  function flip(el, text) {
    if (el.textContent === String(text)) { return; }
    if (isOff()) { el.textContent = text; return; }
    restart(el, 'is-flip');
    setTimeout(function () { el.textContent = text; }, 190);
  }

  function pulseOnce(el, className) { restart(el, className || 'is-pop'); }

  /* ---------- Ripple ---------- */
  function ripple(event) {
    if (isOff()) { return; }
    var btn = event.target.closest('.primary-button, .secondary-button, .danger-button, .nav-link, .icon-button');
    if (!btn || btn.disabled) { return; }
    var rect = btn.getBoundingClientRect();
    var dot = document.createElement('span');
    dot.className = 'yf-ripple';
    dot.style.left = (event.clientX - rect.left) + 'px';
    dot.style.top = (event.clientY - rect.top) + 'px';
    if (getComputedStyle(btn).position === 'static') { btn.style.position = 'relative'; }
    btn.appendChild(dot);
    setTimeout(function () { dot.remove(); }, 560);
  }

  /* ---------- Route progress bar ---------- */
  var bar = null;
  var barTimer = null;

  function barParts() {
    if (!bar) { bar = document.querySelector('.route-bar'); }
    if (!bar) { return null; }
    return { fill: bar.querySelector('.route-bar-fill'), plane: bar.querySelector('.route-bar-plane') };
  }

  function setBar(fraction) {
    var parts = barParts();
    if (!parts) { return; }
    parts.fill.style.transform = 'scaleX(' + fraction + ')';
    parts.plane.style.transform = 'translateX(' + (window.innerWidth * fraction - 10) + 'px)';
  }

  var routeBar = {
    start: function () {
      if (!barParts()) { return; }
      clearInterval(barTimer);
      bar.classList.add('is-active');
      var progress = 0.08;
      setBar(progress);
      barTimer = setInterval(function () {
        progress += (0.9 - progress) * 0.12;
        setBar(progress);
      }, 220);
    },
    done: function () {
      if (!barParts()) { return; }
      clearInterval(barTimer);
      setBar(1);
      setTimeout(function () { bar.classList.remove('is-active'); setBar(0); }, 380);
    }
  };

  /* ---------- Bursts ---------- */
  function burst(className, count, x, y, spread) {
    if (isOff()) { return; }
    for (var i = 0; i < count; i++) {
      var el = document.createElement('span');
      el.className = className;
      el.innerHTML = planeSvg;
      el.style.left = x + 'px';
      el.style.top = y + 'px';
      var angle = (Math.PI * 2 * i) / count + Math.random() * 0.6;
      var distance = spread * (0.6 + Math.random() * 0.6);
      el.style.setProperty('--dx', Math.cos(angle) * distance + 'px');
      el.style.setProperty('--dy', (Math.sin(angle) * distance - spread * 0.5) + 'px');
      el.style.setProperty('--rot', (Math.random() * 360 - 180) + 'deg');
      el.style.animationDelay = (i * 22) + 'ms';
      document.body.appendChild(el);
      (function (node) { setTimeout(function () { node.remove(); }, 1500); })(el);
    }
  }

  /** A small confetti of paper planes from the centre of an element (or the viewport). */
  function confetti(origin) {
    var rect = origin ? origin.getBoundingClientRect() : { left: window.innerWidth / 2, top: window.innerHeight / 3, width: 0, height: 0 };
    burst('confetti-plane', 14, rect.left + rect.width / 2, rect.top + rect.height / 2, 150);
  }

  function sparkle(origin) {
    if (isOff() || !origin) { return; }
    if (getComputedStyle(origin).position === 'static') { origin.style.position = 'relative'; }
    for (var i = 0; i < 8; i++) {
      var s = document.createElement('span');
      s.className = 'sparkle';
      s.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.2 7.8L22 12l-7.8 2.2L12 22l-2.2-7.8L2 12l7.8-2.2z"/></svg>';
      s.style.left = (Math.random() * 100) + '%';
      s.style.top = (Math.random() * 100) + '%';
      s.style.animationDelay = (i * 70) + 'ms';
      origin.appendChild(s);
      (function (node) { setTimeout(function () { node.remove(); }, 1700); })(s);
    }
  }

  /** Ghost copy that slides out of an element (used by Duplicate file). */
  function ghost(origin, done) {
    if (isOff() || !origin) { if (done) { done(); } return; }
    if (getComputedStyle(origin).position === 'static') { origin.style.position = 'relative'; }
    var g = document.createElement('span');
    g.className = 'ghost-clone';
    origin.appendChild(g);
    setTimeout(function () { g.remove(); if (done) { done(); } }, 480);
  }

  /* ---------- Parallax (desktop only) ---------- */
  function parallax() {
    var items = document.querySelectorAll('[data-parallax]');
    if (!items.length || isOff() || window.matchMedia('(max-width: 767px)').matches) { return; }
    var ticking = false;
    window.addEventListener('scroll', function () {
      if (ticking) { return; }
      ticking = true;
      requestAnimationFrame(function () {
        var y = window.scrollY;
        items.forEach(function (el) {
          var speed = parseFloat(el.getAttribute('data-parallax')) || 0.15;
          el.style.transform = 'translate3d(0,' + (y * speed * -1) + 'px,0)';
        });
        ticking = false;
      });
    }, { passive: true });
  }

  /* ---------- Pause looping scenes when off screen / tab hidden ---------- */
  function pauseOffscreen() {
    var scenes = document.querySelectorAll('.scene');
    if ('IntersectionObserver' in window) {
      var watcher = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) { entry.target.classList.toggle('anim-paused', !entry.isIntersecting); });
      });
      scenes.forEach(function (scene) { watcher.observe(scene); });
    }
    document.addEventListener('visibilitychange', function () {
      document.body.classList.toggle('tab-hidden', document.hidden);
    });
  }

  /* ---------- Sidebar: gliding active pill, once-per-session slide in ---------- */
  function sidebar() {
    var side = document.querySelector('.sidebar');
    if (!side) { return; }
    try {
      if (!sessionStorage.getItem('yf-sidebar-seen')) {
        side.classList.add('sidebar-enter');
        sessionStorage.setItem('yf-sidebar-seen', '1');
      }
    } catch (e) { /* storage blocked */ }

    var nav = side.querySelector('.navigation');
    var active = nav && nav.querySelector('.nav-link.active');
    if (!nav || !active || isOff()) { return; }
    var previous = null;
    try { previous = parseFloat(sessionStorage.getItem('yf-nav-top')); } catch (e) { /* ignore */ }
    var top = active.getBoundingClientRect().top - nav.getBoundingClientRect().top + nav.scrollTop;
    try { sessionStorage.setItem('yf-nav-top', String(top)); } catch (e) { /* ignore */ }
    if (previous === null || isNaN(previous) || Math.abs(previous - top) < 2) { return; }
    active.animate(
      [{ transform: 'translateY(' + (previous - top) + 'px)' }, { transform: 'translateY(0)' }],
      { duration: 320, easing: 'cubic-bezier(.22,1,.36,1)' }
    );
  }

  /* ---------- Boot ---------- */
  function boot() {
    prepare(document);
    parallax();
    pauseOffscreen();
    sidebar();
    document.addEventListener('pointerdown', ripple, { passive: true });

    // Route bar on navigation and on form submit.
    document.addEventListener('click', function (e) {
      var link = e.target.closest('a[href]');
      if (!link || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) { return; }
      var href = link.getAttribute('href');
      if (!href || href.charAt(0) === '#' || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-bar')) { return; }
      if (link.origin !== window.location.origin) { return; }
      routeBar.start();
    });
    document.addEventListener('submit', function (e) {
      if (!e.defaultPrevented && !e.target.hasAttribute('data-no-bar')) { routeBar.start(); }
    });
    window.addEventListener('pageshow', function () { routeBar.done(); });
  }

  window.YF = window.YF || {};
  window.YF.anim = {
    isOff: isOff,
    refresh: prepare,
    countTo: countTo,
    tick: tick,
    flip: flip,
    pulseOnce: pulseOnce,
    restart: restart,
    routeBar: routeBar,
    confetti: confetti,
    sparkle: sparkle,
    ghost: ghost,
    planeSvg: planeSvg
  };

  root.classList.add('js-anim');
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
