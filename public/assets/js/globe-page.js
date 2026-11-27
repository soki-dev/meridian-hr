// Globus-Seite: lädt Kartendaten und Live-Anwesenheit (alle 30 s), baut Marker, Liste und Details.
(function () {
  'use strict';
  var T = JSON.parse(document.getElementById('globe-i18n').textContent);
  var BASE = document.documentElement.getAttribute('data-base') || '';
  var cs = getComputedStyle(document.documentElement);
  var statusColor = function (s) { return cs.getPropertyValue('--st-' + s).trim() || '#888'; };
  var STATUSES = ['office', 'home', 'client', 'travel', 'break'];
  var canvas = document.getElementById('globe');
  var listEl = document.getElementById('globe-list');
  var detailEl = document.getElementById('globe-detail');
  var filterEl = document.getElementById('globe-filter');
  var data = null, selectedKey = null;
  var layers = { trips: true, jobs: false };

  var globe = new MeridianGlobe(canvas, {
    onSelect: function (m) { selectedKey = m ? m.id : null; renderSide(); }
  });

  // Kleiner DOM-Helfer: Text wird immer als Text gesetzt (kein innerHTML mit Daten)
  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') n.className = attrs[k];
      else if (k === 'text') n.textContent = attrs[k];
      else if (k === 'style') n.setAttribute('style', attrs[k]);
      else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), attrs[k]);
      else n.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return n;
  }
  function pill(status, text) {
    return el('span', { class: 'pill pill--sm pill--' + status }, [el('span', { class: 'dot' }), text]);
  }
  function localTime(tz) {
    try { return new Intl.DateTimeFormat(document.documentElement.lang, { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date()); }
    catch (e) { return ''; }
  }

  function groupsWithMeta() {
    var locById = {};
    data.locations.forEach(function (l) { locById[l.id] = l; });
    var out = data.groups.map(function (g) {
      var loc = g.location_id ? locById[g.location_id] : null;
      return {
        key: g.key, count: g.count, status: g.status, people: g.people,
        lat: loc ? loc.lat : g.lat, lng: loc ? loc.lng : g.lng,
        name: loc ? loc.name : g.city, city: loc ? loc.city : g.city, tz: loc ? loc.timezone : null, country: loc ? loc.country : ''
      };
    });
    // Standorte ohne Anwesende trotzdem zeigen (hohl)
    data.locations.forEach(function (l) {
      if (!out.some(function (g) { return g.key === 'loc:' + l.id; })) {
        out.push({ key: 'loc:' + l.id, count: 0, status: {}, people: [], lat: l.lat, lng: l.lng, name: l.name, city: l.city, tz: l.timezone, country: l.country });
      }
    });
    (data.trips || []).forEach(function (t) {
      if (!out.some(function (g) { return g.city === t.city; })) {
        out.push({ key: 'trip:' + t.city, count: 0, status: {}, people: [], lat: t.lat, lng: t.lng, name: t.city, city: t.city, tz: null, country: '', tripOnly: true });
      }
    });
    out.forEach(function (g) {
      var id = g.key.indexOf('loc:') === 0 ? parseInt(g.key.slice(4), 10) : 0;
      g.jobs = (data.jobs && data.jobs[id]) || null;
      g.trips = (data.trips || []).filter(function (t) { return t.city === g.city; });
    });
    return out;
  }

  function matches(g, q) {
    if (!q) return true;
    if ((g.name + ' ' + g.city + ' ' + g.country).toLowerCase().indexOf(q) >= 0) return true;
    return g.people.some(function (p) { return personMatches(p, q); });
  }
  function personMatches(p, q) {
    return !q || [p.name, p.title, p.task, p.languages].join(' ').toLowerCase().indexOf(q) >= 0;
  }

  function update() {
    var q = filterEl.value.trim().toLowerCase();
    var groups = groupsWithMeta();
    globe.setMarkers(groups.filter(function (g) { return !g.tripOnly || layers.trips; }).map(function (g) {
      return {
        id: g.key, lat: g.lat, lng: g.lng, count: g.count, label: g.name + (g.count ? ' · ' + g.count : ''),
        dim: !matches(g, q), trip: !!g.tripOnly, badge: layers.jobs && g.jobs ? g.jobs.seats : 0,
        segments: STATUSES.filter(function (s) { return g.status[s]; }).map(function (s) { return { color: statusColor(s), value: g.status[s] }; })
      };
    }));
    var byKey = {};
    groups.forEach(function (g) { byKey[g.key] = g; });
    var arcs = data.arcs.map(function (a) {
      var from = byKey['loc:' + a.from], to = byKey[a.to];
      return from && to ? { from: { lat: from.lat, lng: from.lng }, to: { lat: to.lat, lng: to.lng }, count: a.count } : null;
    }).filter(Boolean);
    if (layers.trips) {
      (data.trips || []).forEach(function (t) {
        var from = byKey['loc:' + t.from];
        if (from) arcs.push({ from: { lat: from.lat, lng: from.lng }, to: { lat: t.lat, lng: t.lng }, count: t.count, planned: true });
      });
    }
    globe.setArcs(arcs);
    renderKpis(groups);
    renderLegend(groups);
    renderSide();
  }

  function renderKpis(groups) {
    var total = 0, active = 0, travel = 0, brk = 0;
    groups.forEach(function (g) { total += g.count; if (g.count) active++; travel += g.status.travel || 0; brk += g.status.break || 0; });
    var k = document.getElementById('globe-kpis');
    k.replaceChildren(
      el('div', { class: 'kpi' }, [el('span', { text: T.present }), el('strong', { text: String(total) })]),
      el('div', { class: 'kpi' }, [el('span', { text: T.locations }), el('strong', { text: active + '/' + data.locations.length })]),
      el('div', { class: 'kpi' }, [el('span', { text: T.place.travel }), el('strong', { text: String(travel) })]),
      el('div', { class: 'kpi' }, [el('span', { text: T.place['break'] }), el('strong', { text: String(brk) })])
    );
    var team = document.getElementById('globe-team');
    team.replaceChildren();
    if (data.team && data.team.total) {
      var t = data.team, pct = function (n) { return (n / t.total * 100).toFixed(1) + '%'; };
      team.append(
        el('h3', { text: T.teamTitle + ' (' + t.total + ')' }),
        el('div', { class: 'team-bar', role: 'img', 'aria-label': t.present + ' ' + T.teamPresent + ', ' + t.absent + ' ' + T.teamAbsent + ', ' + t.not_clocked_in + ' ' + T.teamOff }, [
          el('span', { style: 'width:' + pct(t.present) + ';background:var(--st-office)' }),
          el('span', { style: 'width:' + pct(t.absent) + ';background:var(--st-off)' })
        ]),
        el('small', { class: 'muted', text: t.present + ' ' + T.teamPresent + ' · ' + t.absent + ' ' + T.teamAbsent + ' · ' + t.not_clocked_in + ' ' + T.teamOff })
      );
    }
  }

  function renderLegend(groups) {
    var counts = {};
    groups.forEach(function (g) { STATUSES.forEach(function (s) { counts[s] = (counts[s] || 0) + (g.status[s] || 0); }); });
    var legend = document.getElementById('globe-legend');
    legend.replaceChildren.apply(legend, STATUSES.map(function (s) { return pill(s, T.place[s] + ' ' + (counts[s] || 0)); }));
  }

  function renderSide() {
    if (!data) return;
    var q = filterEl.value.trim().toLowerCase();
    var groups = groupsWithMeta();
    var sel = selectedKey && groups.find(function (g) { return g.key === selectedKey; });
    globe.selected = sel ? sel.key : null;
    var title = detailEl.querySelector('h2');
    if (!sel) {
      title.textContent = T.locations;
      var sorted = groups.filter(function (g) { return !g.tripOnly && matches(g, q); }).sort(function (a, b) { return b.count - a.count || a.name.localeCompare(b.name); });
      listEl.replaceChildren.apply(listEl, sorted.map(function (g) {
        var bars = el('span', { class: 'bars' }, STATUSES.filter(function (s) { return g.status[s]; }).map(function (s) {
          return el('span', { style: 'width:' + (g.status[s] / g.count * 100) + '%;background:' + statusColor(s) });
        }));
        return el('li', {}, [el('button', { class: 'loc-item', type: 'button', onclick: function () { selectedKey = g.key; globe.select(g.key); renderSide(); } }, [
          el('span', {}, [el('strong', { text: g.name }), el('br'), el('small', { class: 'muted', text: (g.tz ? localTime(g.tz) + ' · ' : '') + g.city })]),
          el('span', { class: 'count', text: String(g.count) }), bars
        ])]);
      }));
      return;
    }
    title.replaceChildren(
      el('button', { class: 'link', type: 'button', onclick: function () { selectedKey = null; globe.selected = null; renderSide(); } }, ['← ' + T.back])
    );
    var head = el('li', {}, [
      el('strong', { text: sel.name }), ' ',
      el('small', { class: 'muted', text: (sel.tz ? T.localTime + ' ' + localTime(sel.tz) + ' · ' : '') + sel.count + ' ' + T.present })
    ]);
    var items = [head];
    if (!sel.count) items.push(el('li', { class: 'muted', text: T.none }));
    var people = sel.people.filter(function (p) { return personMatches(p, q); });
    people.forEach(function (p) {
      var name = el('div', { class: 'person__name' }, [
        p.profile ? el('a', { href: BASE + '/employees/' + p.id, text: p.name }) : el('span', { text: p.name }),
        p.me ? el('span', { class: 'tag tag--current', text: T.me }) : null,
        pill(p.status, T.place[p.status] || p.status)
      ]);
      items.push(el('li', { class: 'person' }, [
        name,
        p.title ? el('p', { text: p.title }) : null,
        p.task ? el('p', {}, [T.workingOn + ': ', el('strong', { text: p.task })]) : null,
        p.languages ? el('p', { text: T.languages + ': ' + p.languages }) : null
      ]));
    });
    if (sel.jobs) {
      items.push(el('li', {}, [el('span', { class: 'pill pill--sm pill--jobs' }, [el('span', { class: 'dot' }), sel.jobs.seats + ' ' + T.openJobs]), ' ',
        el('a', { href: BASE + '/karriere?location=' + sel.key.slice(4), target: '_blank', rel: 'noopener', text: T.careerLink + ' ↗' })]));
    }
    sel.trips.forEach(function (t) {
      items.push(el('li', {}, [pill('travel', t.count + ' ' + T.tripsToday)].concat(t.people.map(function (p) {
        return el('p', { text: p.name + ' · ' + T.until + ' ' + p.until.split('-').reverse().join('.') });
      }))));
    });
    if (sel.count > sel.people.length) {
      items.push(el('li', { class: 'muted' }, [el('small', { text: (sel.count - sel.people.length) + ' ' + T.people + ' – ' + T.onlyCounts })]));
    }
    listEl.replaceChildren.apply(listEl, items);
  }

  // Steuerung
  document.querySelectorAll('[data-globe]').forEach(function (b) {
    b.addEventListener('click', function () {
      var a = b.getAttribute('data-globe');
      if (a === 'spin') { var on = b.getAttribute('aria-pressed') !== 'true'; b.setAttribute('aria-pressed', on); globe.setSpin(on); }
      if (a === 'zoomin') globe.zoomBy(1.25);
      if (a === 'zoomout') globe.zoomBy(0.8);
    });
  });
  var spinBtn = document.querySelector('[data-globe=spin]');
  if (spinBtn) spinBtn.setAttribute('aria-pressed', String(globe.spin));
  filterEl.addEventListener('input', update);
  document.querySelectorAll('[data-layer]').forEach(function (b) {
    b.addEventListener('click', function () {
      var k = b.getAttribute('data-layer');
      layers[k] = !layers[k];
      b.setAttribute('aria-pressed', String(layers[k]));
      if (data) update();
    });
  });
  document.addEventListener('themechange', function () { cs = getComputedStyle(document.documentElement); if (data) update(); });

  function load() {
    return fetch(BASE + '/api/globe', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) {
        var first = !data;
        data = d;
        update();
        if (first) {
          // Zum eigenen Standort bzw. zum belebtesten Ort drehen
          var groups = groupsWithMeta().sort(function (a, b) { return b.count - a.count; });
          var mine = groups.find(function (g) { return g.people.some(function (p) { return p.me; }); });
          var target = mine || groups[0];
          if (target) globe.focus(target.lat, target.lng);
        }
      })
      .catch(function () { /* nächster Versuch beim nächsten Intervall */ });
  }
  fetch(BASE + '/assets/data/land-110m.json').then(function (r) { return r.json(); }).then(function (rings) { globe.setLand(rings); });
  load();
  setInterval(function () { if (!document.hidden) load(); }, 30000);
})();
