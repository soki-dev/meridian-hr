// Kleine Helfer für alle Seiten. Kein Framework, kein Build-Schritt.
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // Hell/Dunkel
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var root = document.documentElement;
      var current = root.getAttribute('data-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      var next = current === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('meridian-theme', next); } catch (e) {}
      document.dispatchEvent(new CustomEvent('themechange'));
    });
  });

  // Mobile Navigation
  $$('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () { $('#sidebar').classList.toggle('is-open'); });
  });

  // Uhr und laufende Arbeitszeit
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  function tick() {
    var now = new Date();
    $$('[data-clock]').forEach(function (el) { el.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()); });
    $$('[data-elapsed]').forEach(function (el) {
      var mins = Math.max(0, Math.floor((now - new Date(el.getAttribute('data-elapsed'))) / 60000));
      el.textContent = Math.floor(mins / 60) + ':' + pad(mins % 60) + ' h';
    });
  }
  tick();
  setInterval(tick, 15000);

  // Formulare automatisch absenden (Filter, Status)
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { el.form && el.form.submit(); });
  });

  // Bestätigungen
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) { if (!confirm(f.getAttribute('data-confirm'))) ev.preventDefault(); });
  });

  // Bestätigung für einzelne Knöpfe
  $$('[data-confirm-btn]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) { if (!confirm(btn.getAttribute('data-confirm-btn'))) ev.preventDefault(); });
  });

  // Platzhalter in Vorlagen einfügen
  $$('[data-insert]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var ta = $('#tpl-body');
      if (!ta) return;
      var v = chip.getAttribute('data-insert'), s = ta.selectionStart, e = ta.selectionEnd;
      ta.value = ta.value.slice(0, s) + v + ta.value.slice(e);
      ta.focus(); ta.selectionStart = ta.selectionEnd = s + v.length;
    });
  });

  $$('[data-select-all]').forEach(function (i) { i.addEventListener('focus', function () { i.select(); }); });

  // Geschützte Werte erst auf Klick zeigen
  $$('[data-reveal]').forEach(function (b) {
    b.addEventListener('click', function () {
      var s = b.previousElementSibling;
      if (s && s.hasAttribute('data-secret')) { s.textContent = s.getAttribute('data-secret'); b.remove(); }
    });
  });

  // Einstempeln: Felder je Arbeitsort ein-/ausblenden, Stadt optional teilen
  var cf = $('#clockin-form');
  if (cf) {
    var sync = function () {
      var place = (cf.querySelector('input[name=place]:checked') || {}).value;
      $$('[data-show-for]', cf).forEach(function (el) {
        el.hidden = el.getAttribute('data-show-for').split(' ').indexOf(place) === -1;
      });
    };
    $$('input[name=place]', cf).forEach(function (r) { r.addEventListener('change', sync); });
    sync();
    var share = $('#share-city');
    if (share) {
      share.addEventListener('change', function () {
        var lat = cf.querySelector('[name=approx_lat]'), lng = cf.querySelector('[name=approx_lng]');
        lat.value = lng.value = '';
        if (!share.checked || !navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(function (p) {
          // Schon im Browser grob runden (~10 km); der Server rundet weiter auf die nächste Stadt
          lat.value = p.coords.latitude.toFixed(1);
          lng.value = p.coords.longitude.toFixed(1);
        }, function () { share.checked = false; }, { maximumAge: 600000, timeout: 10000, enableHighAccuracy: false });
      });
    }
  }

  // Abwesenheit: Hinweis bei sensiblen Arten, Notizfeld ausblenden
  var at = $('#absence-type');
  if (at) {
    var syncType = function () {
      var sensitive = at.selectedOptions[0] && at.selectedOptions[0].getAttribute('data-sensitive') === '1';
      var hint = $('[data-sensitive-hint]'), note = $('[data-note]');
      if (hint) hint.hidden = !sensitive;
      if (note) note.hidden = sensitive;
    };
    at.addEventListener('change', syncType);
    syncType();
  }

  // Korrektur aus der Tabelle vorbelegen
  $$('[data-correct]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = JSON.parse(b.getAttribute('data-correct'));
      var f = $('#correction-form');
      f.entry_id.value = d.entry; f.date.value = d.date; f.start.value = d.start; f.end.value = d.end;
      f.reason.focus();
      $('#correction').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });
})();
