/*
 * Your Flight Hub Ltd page behaviour (no dependencies): toasts, header menus, dialogs, tabs,
 * the live clock, the flight-reminder badge, the notification bell and form states.
 * Animations live in animations.js; this file only calls its helpers.
 */
(function () {
  'use strict';

  var YF = window.YF = window.YF || {};
  var anim = YF.anim || { isOff: function () { return true; }, tick: function (el, t) { el.textContent = t; }, flip: function (el, t) { el.textContent = t; }, pulseOnce: function () {}, restart: function () {}, planeSvg: '' };
  var meta = function (name) { var el = document.querySelector('meta[name="' + name + '"]'); return el ? el.getAttribute('content') : ''; };
  var csrf = meta('csrf-token');

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
  }

  /* ---------- Toasts ---------- */
  var checkSvg = '<svg class="check-draw" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>';
  var crossSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

  function toast(message, type) {
    var stack = document.querySelector('.toast-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'toast-stack';
      stack.setAttribute('role', 'status');
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    var isError = type === 'error';
    var el = document.createElement('div');
    el.className = 'toast' + (isError ? ' is-error' : '');
    el.innerHTML =
      '<span class="icon toast-state">' + (isError ? crossSvg : checkSvg) + '</span>' +
      '<span class="toast-text">' + escapeHtml(message) + '</span>' +
      '<span class="icon toast-plane">' + (anim.planeSvg || '') + '</span>' +
      '<button type="button" class="toast-close" aria-label="Dismiss">&times;</button>';
    stack.appendChild(el);

    function dismiss() {
      if (el.classList.contains('is-leaving')) { return; }
      el.classList.add('is-leaving');
      setTimeout(function () { el.remove(); }, 540);
    }
    el.querySelector('.toast-close').addEventListener('click', dismiss);
    setTimeout(dismiss, isError ? 7000 : 4500);
    return el;
  }
  YF.toast = toast;

  /* ---------- fetch helper (JSON, CSRF, 403 pop-up) ---------- */
  YF.request = function (url, options) {
    options = options || {};
    var headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }, options.headers || {});
    if (options.body && !(options.body instanceof FormData) && typeof options.body !== 'string') {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(options.body);
    }
    return fetch(url, Object.assign({ credentials: 'same-origin' }, options, { headers: headers })).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (response.status === 403) { toast(data.message || "You can't perform this operation", 'error'); }
        if (response.status === 401 || response.status === 419) { window.location.reload(); }
        return { ok: response.ok, status: response.status, data: data };
      });
    });
  };

  /* ---------- Header menus (bell, profile) ---------- */
  function closeMenus(except) {
    document.querySelectorAll('.header-popover').forEach(function (pop) {
      if (pop !== except) { pop.hidden = true; }
    });
    document.querySelectorAll('[data-header-menu]').forEach(function (btn) {
      var pop = document.getElementById(btn.getAttribute('aria-controls'));
      btn.setAttribute('aria-expanded', pop && !pop.hidden ? 'true' : 'false');
    });
  }

  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-header-menu]');
    if (trigger) {
      var pop = document.getElementById(trigger.getAttribute('aria-controls'));
      if (pop) {
        var open = pop.hidden;
        closeMenus(open ? pop : null);
        pop.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
      return;
    }
    if (!e.target.closest('.header-popover')) { closeMenus(null); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMenus(null); } });

  /* ---------- Dialogs: data-dialog-open="#id", data-dialog-close ---------- */
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-dialog-open]');
    if (opener) {
      var dialog = document.querySelector(opener.getAttribute('data-dialog-open'));
      if (dialog && dialog.showModal) {
        e.preventDefault();
        dialog.showModal();
        document.dispatchEvent(new CustomEvent('yf:dialog-open', { detail: { dialog: dialog, opener: opener } }));
      }
      return;
    }
    var closer = e.target.closest('[data-dialog-close]');
    if (closer) {
      var parent = closer.closest('dialog');
      if (parent) { parent.close(); }
      return;
    }
    // Click on the backdrop closes the dialog.
    if (e.target.tagName === 'DIALOG' && e.target.open) {
      var rect = e.target.getBoundingClientRect();
      if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) { e.target.close(); }
    }
  });

  /* ---------- Tabs with a sliding underline ---------- */
  function initTabs(root) {
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var line = root.querySelector('.tabs-underline');
    var scope = root.closest('[data-tabs-scope]') || document;

    function select(tab, focus, initial) {
      tabs.forEach(function (t) {
        var on = t === tab;
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
        var panel = scope.querySelector('#' + t.getAttribute('aria-controls'));
        if (panel) { panel.hidden = !on; panel.classList.toggle('is-active', on); }
      });
      if (line) {
        line.style.width = tab.offsetWidth + 'px';
        line.style.transform = 'translateX(' + tab.offsetLeft + 'px)';
      }
      if (focus) { tab.focus(); }
      // Only a tab the user picks goes into the address. Writing the hash while the page loads makes the
      // browser jump to the tab panel on load, hiding the top of the page.
      if (!initial && root.hasAttribute('data-tabs-hash') && history.replaceState) { history.replaceState(null, '', '#' + tab.getAttribute('aria-controls')); }
      if (YF.anim && YF.anim.refresh) { YF.anim.refresh(scope); }
      window.dispatchEvent(new Event('resize'));
    }

    tabs.forEach(function (tab, i) {
      tab.addEventListener('click', function () { select(tab, false); });
      tab.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight') { select(tabs[(i + 1) % tabs.length], true); }
        if (e.key === 'ArrowLeft') { select(tabs[(i - 1 + tabs.length) % tabs.length], true); }
      });
    });

    var initial = tabs.filter(function (t) { return '#' + t.getAttribute('aria-controls') === window.location.hash; })[0]
      || tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
    if (initial) { select(initial, false, true); }
    window.addEventListener('resize', function () {
      var current = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0];
      if (current && line) { line.style.width = current.offsetWidth + 'px'; line.style.transform = 'translateX(' + current.offsetLeft + 'px)'; }
    });
  }

  /* ---------- Links that open a tab on the same page (e.g. "All notes" under the booking) ---------- */
  document.addEventListener('click', function (e) {
    var link = e.target.closest('[data-open-tab]');
    if (!link) { return; }
    var id = link.getAttribute('data-open-tab');
    var tab = document.querySelector('[role="tab"][aria-controls="' + id + '"]');
    if (!tab) { return; }
    e.preventDefault();
    tab.click();
    tab.scrollIntoView({ block: 'start', behavior: anim.isOff() ? 'auto' : 'smooth' });
    var field = document.querySelector('#' + id + ' textarea');
    if (field) { field.focus({ preventScroll: true }); }
  });

  /* ---------- Live clock in the company time zone ---------- */
  function initClock() {
    var clock = document.querySelector('[data-clock]');
    if (!clock) { return; }
    var zone = clock.getAttribute('data-clock') || 'UTC';
    var dateEl = clock.querySelector('[data-clock-date]');
    var digits = clock.querySelectorAll('.clock-digit');
    var dateFmt, timeFmt;
    try {
      dateFmt = new Intl.DateTimeFormat('en-GB', { timeZone: zone, day: '2-digit', month: 'short', year: 'numeric' });
      timeFmt = new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
    } catch (e) {
      dateFmt = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
      timeFmt = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
    }
    function update() {
      var now = new Date();
      if (dateEl) { dateEl.textContent = dateFmt.format(now); }
      var chars = timeFmt.format(now).replace(/[^0-9]/g, '').split('');
      digits.forEach(function (digit, i) {
        var next = chars[i] || '0';
        if (digit.textContent !== next) {
          digit.textContent = next;
          anim.restart(digit, 'is-flip');
        }
      });
    }
    update();
    setInterval(update, 1000);
  }

  /* ---------- Flight-reminder badge + notification bell (every 60 s) ---------- */
  function setCount(el, count) {
    var before = parseInt(el.textContent || '0', 10) || 0;
    el.textContent = count;
    el.hidden = count <= 0;
    el.classList.toggle('pulse-soft', count > 0 && el.hasAttribute('data-pulse'));
    if (count !== before) { anim.pulseOnce(el, 'is-pop'); }
    return count > before;
  }

  var skeletonRow = '<div class="header-notification" aria-hidden="true"><span class="icon-tile skeleton"></span>' +
    '<span><strong class="skeleton">Loading notification</strong><small class="skeleton">Loading the latest notifications</small></span></div>';

  /** Load the bell feed; with showSkeleton, shimmer rows stand in while it loads. */
  function loadFeed(showSkeleton) {
    var feedUrl = meta('yf-feed-url');
    if (!feedUrl) { return; }
    var list = document.querySelector('[data-notification-list]');
    if (list && showSkeleton) {
      list.setAttribute('aria-busy', 'true');
      list.innerHTML = skeletonRow + skeletonRow + skeletonRow;
    }
    YF.request(feedUrl).then(function (res) {
      if (list) { list.removeAttribute('aria-busy'); }
      if (!res.ok) { return; }
      var bell = document.querySelector('.bell');
      document.querySelectorAll('[data-unread-count]').forEach(function (el) {
        if (setCount(el, res.data.unread || 0) && bell) { anim.restart(bell, 'is-ringing'); }
      });
      if (list && typeof res.data.html === 'string') { list.innerHTML = res.data.html; if (YF.anim.refresh) { YF.anim.refresh(list); } }
    });
  }

  function initPolling() {
    var badgeUrl = meta('yf-badge-url');
    if (!badgeUrl && !meta('yf-feed-url')) { return; }

    function poll() {
      if (document.hidden) { return; }
      if (badgeUrl) {
        YF.request(badgeUrl).then(function (res) {
          if (!res.ok) { return; }
          document.querySelectorAll('[data-reminder-count]').forEach(function (el) { setCount(el, res.data.count || 0); });
          document.querySelectorAll('[data-chip="reminders"]').forEach(function (el) { anim.flip(el, String(res.data.count || 0)); });
        });
      }
      loadFeed(false);
    }
    setInterval(poll, 60000);

    // Opening the bell always shows the latest notifications.
    document.addEventListener('click', function (e) {
      var bell = e.target.closest('.bell[data-header-menu]');
      if (bell && bell.getAttribute('aria-expanded') === 'true') { loadFeed(true); }
    });
  }

  /* ---------- Booking list: move a stage in place (badge cross-fade, row sweep) ---------- */
  var badgeClass = { success: 'green', green: 'green', info: 'blue', blue: 'blue', primary: 'blue', warning: 'amber', amber: 'amber', yellow: 'amber', danger: 'red', red: 'red' };
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('form[data-stage-inline]');
    if (!form || e.defaultPrevented) { return; }
    e.preventDefault();
    if (form.dataset.busy === '1') { return; }
    form.dataset.busy = '1';
    var button = form.querySelector('[data-stage-label]');
    if (button) { button.disabled = true; }

    YF.request(form.action, { method: 'POST', body: new FormData(form) }).then(function (res) {
      form.dataset.busy = '';
      if (button) { button.disabled = false; }
      if (!res.ok) {
        if (res.status !== 403) { toast((res.data && res.data.message) || 'The stage could not be changed.', 'error'); }
        return;
      }
      var row = form.closest('tr');
      var badge = row && row.querySelector('[data-stage-badge]');
      if (badge) {
        badge.textContent = res.data.label;
        badge.className = badge.className.replace(/\b(green|blue|amber|red|grey)\b/g, '').trim() + ' ' + (badgeClass[res.data.badge] || 'grey');
        anim.restart(badge, 'is-swap');
      }
      if (row) { anim.restart(row, 'row-sweep'); }
      if (res.data.next) {
        form.querySelector('[name="stage"]').value = res.data.next;
        if (button) { button.textContent = 'To ' + res.data.next_label; }
      } else {
        form.remove();
      }
      toast(res.data.message, 'success');
    });
  }, true);

  /* ---------- Forms: double-submit guard, loader, confirm hold ---------- */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || form.hasAttribute('data-no-guard')) { return; }
    if (form.dataset.submitted === '1') { e.preventDefault(); return; }
    form.dataset.submitted = '1';
    var button = e.submitter || form.querySelector('[type="submit"]');
    if (button) {
      button.classList.add('is-submitting');
      button.setAttribute('aria-busy', 'true');
      // Disable on the next tick so the button's own name/value is still submitted.
      setTimeout(function () { button.disabled = true; }, 0);
    }
  });
  // Coming back with the browser Back button must re-enable the form.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-submitted="1"]').forEach(function (form) {
      form.dataset.submitted = '';
      form.querySelectorAll('.is-submitting').forEach(function (b) { b.classList.remove('is-submitting'); b.disabled = false; b.removeAttribute('aria-busy'); });
    });
  });

  // Press-and-hold delete: the button submits only after a 900 ms hold (keyboard: Enter/Space works at once).
  document.addEventListener('pointerdown', function (e) {
    var btn = e.target.closest('.hold-button');
    if (!btn || btn.disabled || anim.isOff()) { return; }
    btn.dataset.held = '';
    btn.classList.add('is-holding');
    var timer = setTimeout(function () {
      btn.dataset.held = '1';
      btn.classList.remove('is-holding');
      btn.click();
    }, 900);
    function cancel() {
      clearTimeout(timer);
      btn.classList.remove('is-holding');
      btn.removeEventListener('pointerup', cancel);
      btn.removeEventListener('pointerleave', cancel);
    }
    btn.addEventListener('pointerup', cancel);
    btn.addEventListener('pointerleave', cancel);
  });
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.hold-button');
    if (!btn || anim.isOff()) { return; }
    // e.detail === 0 means the click came from the keyboard.
    if (btn.dataset.held !== '1' && e.detail !== 0) {
      e.preventDefault();
      var hint = btn.querySelector('.hold-hint');
      if (hint) { hint.hidden = false; }
    }
  });

  /* ---------- Small helpers ---------- */
  // data-toggle-target="#id": show/hide a block from a checkbox, radio or select (data-toggle-value).
  function applyToggle(control) {
    var target = document.querySelector(control.getAttribute('data-toggle-target'));
    if (!target) { return; }
    var wanted = control.getAttribute('data-toggle-value');
    var show;
    if (control.type === 'checkbox') { show = control.checked; }
    else if (control.type === 'radio') { if (!control.checked) { return; } show = wanted === null ? true : control.value === wanted; }
    else { show = wanted === null ? control.value !== '' : wanted.split('|').indexOf(control.value) !== -1; }
    var wasHidden = target.hidden;
    target.hidden = !show;
    target.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !show; });
    if (show && wasHidden) { anim.restart(target, 'expand-in'); }
  }
  document.addEventListener('change', function (e) {
    var control = e.target.closest('[data-toggle-target]');
    if (control) { applyToggle(control); }
    var auto = e.target.closest('[data-auto-submit]');
    if (auto && auto.form) { auto.form.requestSubmit ? auto.form.requestSubmit() : auto.form.submit(); }
  });

  // data-copy="text": copy to the clipboard.
  document.addEventListener('click', function (e) {
    var copy = e.target.closest('[data-copy]');
    if (copy && navigator.clipboard) {
      navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () { toast('Copied'); });
    }
  });

  function boot() {
    document.querySelectorAll('[data-tabs]').forEach(initTabs);
    document.querySelectorAll('[data-toggle-target]').forEach(applyToggle);
    initClock();
    initPolling();

    // Server-rendered toasts (session flash) are shown by the same function.
    document.querySelectorAll('[data-flash]').forEach(function (node) {
      toast(node.getAttribute('data-flash'), node.getAttribute('data-flash-type') || 'success');
      node.remove();
    });

    // Validation errors: bring the first one into view.
    var firstError = document.querySelector('.c-field.has-error');
    if (firstError) { firstError.scrollIntoView({ block: 'center', behavior: anim.isOff() ? 'auto' : 'smooth' }); }
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
