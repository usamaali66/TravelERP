/* Minimal behaviour for the static Veylix pages: sidebar collapse, mobile drawer, nav groups. */
(function () {
  var shell = document.querySelector('.app-shell');
  if (!shell) return;
  var mobile = window.matchMedia('(max-width: 767px)');

  function setExpanded(btn, v) { btn.setAttribute('aria-expanded', v ? 'true' : 'false'); }

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-nav-toggle]');
    if (t) {
      e.preventDefault();
      var open = t.getAttribute('aria-expanded') !== 'true';
      setExpanded(t, open);
      var panel = document.getElementById(t.getAttribute('aria-controls'));
      if (panel) panel.hidden = !open;
      t.classList.toggle('open', open);
      return;
    }
    var a = e.target.closest('[data-action="toggle-sidebar"]');
    if (a) {
      if (mobile.matches || a.classList.contains('mobile-menu')) {
        var o = !shell.classList.contains('mobile-nav-open');
        shell.classList.toggle('mobile-nav-open', o);
        document.querySelectorAll('.mobile-menu').forEach(function (b) { setExpanded(b, o); });
      } else {
        var c = !shell.classList.contains('collapsed');
        shell.classList.toggle('collapsed', c);
        document.querySelectorAll('.sidebar-collapse').forEach(function (b) {
          setExpanded(b, !c);
          b.setAttribute('aria-label', c ? 'Expand sidebar' : 'Collapse sidebar');
        });
        try { localStorage.setItem('veylix-sidebar', c ? 'collapsed' : 'open'); } catch (_) {}
      }
      return;
    }
    if (e.target.closest('[data-action="close-sidebar"]')) {
      shell.classList.remove('mobile-nav-open');
      document.querySelectorAll('.mobile-menu').forEach(function (b) { setExpanded(b, false); });
    }
  });

  try {
    if (!mobile.matches && localStorage.getItem('veylix-sidebar') === 'collapsed') {
      shell.classList.add('collapsed');
      document.querySelectorAll('.sidebar-collapse').forEach(function (b) {
        setExpanded(b, false);
        b.setAttribute('aria-label', 'Expand sidebar');
      });
    }
  } catch (_) {}
})();
