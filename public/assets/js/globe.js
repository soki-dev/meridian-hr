/*
 * MeridianGlobe – leichter Canvas-Globus (orthografische Projektion), ohne Abhängigkeiten.
 * Tag/Nacht-Schattierung, Standort-Marker mit Statusring, Reisebögen, Drehen/Zoomen per Maus & Touch.
 *
 * Schnittstelle (bewusst klein, damit er sich später gegen den Soko-World-Globus tauschen lässt):
 *   const g = new MeridianGlobe(canvas, { onSelect(marker|null) {} });
 *   g.setLand(rings)        // [[[lng,lat], ...], ...]
 *   g.setMarkers(list)      // [{ id, lat, lng, count, label, segments:[{color,value}], dim }]
 *   g.setArcs(list)         // [{ from:{lat,lng}, to:{lat,lng}, count }]
 *   g.focus(lat, lng)  g.setSpin(bool)  g.zoomBy(factor)  g.select(id)
 */
(function (global) {
  'use strict';
  var RAD = Math.PI / 180;

  function MeridianGlobe(canvas, opts) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.opts = opts || {};
    this.land = [];
    this.markers = [];
    this.arcs = [];
    this.lambda = -10;       // Längengrad in der Bildmitte
    this.phi = 30;           // Breitengrad in der Bildmitte
    this.zoom = 1;
    this.spin = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.velocity = { x: 0, y: 0 };
    this.selected = null;
    this.hover = null;
    this.target = null;
    this.lastInteraction = 0;
    this.nightCanvas = document.createElement('canvas');
    this.nightSize = 140;
    this.nightCanvas.width = this.nightCanvas.height = this.nightSize;
    this.readColors();
    this.bind();
    this.resize();
    var self = this;
    this._loop = function (t) { self.frame(t); self._raf = requestAnimationFrame(self._loop); };
    this._raf = requestAnimationFrame(this._loop);
  }

  MeridianGlobe.prototype.readColors = function () {
    var cs = getComputedStyle(document.documentElement);
    var v = function (n) { return cs.getPropertyValue(n).trim(); };
    this.colors = {
      ocean: v('--g-ocean'), oceanEdge: v('--g-ocean-edge'), land: v('--g-land'), landStroke: v('--g-land-stroke'),
      grid: v('--g-grid'), night: v('--g-night') || '0,0,0', nightAlpha: parseFloat(v('--g-night-alpha')) || 0.45, glow: v('--g-glow'), label: v('--g-label'),
      accent: v('--accent'), travel: v('--st-travel'), jobs: v('--st-jobs') || '#d6457a', panel: v('--panel-solid'), muted: v('--muted')
    };
  };

  MeridianGlobe.prototype.bind = function () {
    var self = this, c = this.canvas, drag = null, moved = 0;
    var pointers = {};
    var pinchStart = null;
    c.addEventListener('pointerdown', function (e) {
      c.setPointerCapture(e.pointerId);
      pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
      if (Object.keys(pointers).length === 2) {
        var p = Object.values(pointers);
        pinchStart = { d: Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y), z: self.zoom };
        drag = null;
        return;
      }
      drag = { x: e.clientX, y: e.clientY, t: performance.now() };
      moved = 0;
      self.target = null;
      self.velocity.x = self.velocity.y = 0;
      self.lastInteraction = performance.now();
    });
    c.addEventListener('pointermove', function (e) {
      if (pointers[e.pointerId]) pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
      if (pinchStart && Object.keys(pointers).length === 2) {
        var p = Object.values(pointers);
        self.setZoom(pinchStart.z * Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) / pinchStart.d);
        return;
      }
      if (!drag) {
        var hit = self.hitTest(e.clientX, e.clientY);
        self.hover = hit ? hit.id : null;
        c.style.cursor = hit ? 'pointer' : '';
        return;
      }
      var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      moved += Math.abs(dx) + Math.abs(dy);
      var k = 0.25 / self.zoom;
      self.lambda -= dx * k;
      self.phi = Math.max(-85, Math.min(85, self.phi + dy * k));
      self.velocity.x = -dx * k; self.velocity.y = dy * k;
      drag.x = e.clientX; drag.y = e.clientY;
      c.classList.add('is-dragging');
      self.lastInteraction = performance.now();
    });
    var end = function (e) {
      delete pointers[e.pointerId];
      if (Object.keys(pointers).length < 2) pinchStart = null;
      if (!drag) return;
      c.classList.remove('is-dragging');
      if (moved < 6) {
        var hit = self.hitTest(e.clientX, e.clientY);
        self.select(hit ? hit.id : null, true);
      }
      drag = null;
      self.lastInteraction = performance.now();
    };
    c.addEventListener('pointerup', end);
    c.addEventListener('pointercancel', end);
    c.addEventListener('pointerleave', function () { self.hover = null; });
    c.addEventListener('wheel', function (e) {
      e.preventDefault();
      self.setZoom(self.zoom * Math.exp(-e.deltaY * 0.0015));
      self.lastInteraction = performance.now();
    }, { passive: false });
    window.addEventListener('resize', function () { self.resize(); });
    document.addEventListener('themechange', function () { self.readColors(); });
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { self.readColors(); });
  };

  MeridianGlobe.prototype.resize = function () {
    var r = this.canvas.getBoundingClientRect();
    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.w = Math.max(1, r.width); this.h = Math.max(1, r.height); this.dpr = dpr;
    this.canvas.width = Math.round(this.w * dpr);
    this.canvas.height = Math.round(this.h * dpr);
  };

  MeridianGlobe.prototype.setLand = function (rings) { this.land = rings || []; };
  MeridianGlobe.prototype.setMarkers = function (m) { this.markers = m || []; };
  MeridianGlobe.prototype.setArcs = function (a) { this.arcs = a || []; };
  MeridianGlobe.prototype.setSpin = function (on) { this.spin = !!on; };
  MeridianGlobe.prototype.setZoom = function (z) { this.zoom = Math.max(0.7, Math.min(4, z)); };
  MeridianGlobe.prototype.zoomBy = function (f) { this.setZoom(this.zoom * f); this.lastInteraction = performance.now(); };
  MeridianGlobe.prototype.focus = function (lat, lng) {
    this.target = { lambda: lng, phi: Math.max(-70, Math.min(70, lat)) };
    this.lastInteraction = performance.now();
  };
  MeridianGlobe.prototype.select = function (id, fromUser) {
    this.selected = id;
    var m = this.markers.find(function (x) { return x.id === id; });
    if (m) this.focus(m.lat, m.lng);
    if (fromUser && this.opts.onSelect) this.opts.onSelect(m || null);
  };

  // Orthografische Projektion → {x, y, z} im Einheitskreis (z > 0 = Vorderseite)
  MeridianGlobe.prototype.project = function (lat, lng) {
    var p = lat * RAD, l = (lng - this.lambda) * RAD, p0 = this.phi * RAD;
    var cp = Math.cos(p);
    return {
      x: cp * Math.sin(l),
      y: Math.cos(p0) * Math.sin(p) - Math.sin(p0) * cp * Math.cos(l),
      z: Math.sin(p0) * Math.sin(p) + Math.cos(p0) * cp * Math.cos(l)
    };
  };

  MeridianGlobe.prototype.geometry = function () {
    var R = Math.min(this.w, this.h) * 0.42 * this.zoom;
    return { cx: this.w / 2, cy: this.h / 2, R: R };
  };

  MeridianGlobe.prototype.hitTest = function (clientX, clientY) {
    var rect = this.canvas.getBoundingClientRect();
    var mx = clientX - rect.left, my = clientY - rect.top, g = this.geometry();
    var best = null, bestD = Infinity;
    for (var i = 0; i < this.markers.length; i++) {
      var m = this.markers[i], p = this.project(m.lat, m.lng);
      if (p.z < 0.02) continue;
      var sx = g.cx + p.x * g.R, sy = g.cy - p.y * g.R;
      var d = Math.hypot(mx - sx, my - sy);
      if (d < Math.max(14, this.markerRadius(m) + 6) && d < bestD) { best = m; bestD = d; }
    }
    return best;
  };

  MeridianGlobe.prototype.markerRadius = function (m) {
    return m.count ? 7 + Math.sqrt(m.count) * 3.2 : 4.5;
  };

  MeridianGlobe.prototype.frame = function (t) {
    var now = performance.now();
    // Bewegung: Zielanflug, Trägheit, langsames Drehen im Leerlauf
    if (this.target) {
      var dl = ((this.target.lambda - this.lambda + 540) % 360) - 180;
      var dp = this.target.phi - this.phi;
      this.lambda += dl * 0.08; this.phi += dp * 0.08;
      if (Math.abs(dl) < 0.05 && Math.abs(dp) < 0.05) this.target = null;
    } else if (Math.abs(this.velocity.x) > 0.001 || Math.abs(this.velocity.y) > 0.001) {
      this.lambda += this.velocity.x; this.phi = Math.max(-85, Math.min(85, this.phi + this.velocity.y));
      this.velocity.x *= 0.92; this.velocity.y *= 0.92;
    } else if (this.spin && now - this.lastInteraction > 4000 && this.selected === null) {
      this.lambda += 0.04;
    }
    this.draw(t || now);
  };

  MeridianGlobe.prototype.draw = function (t) {
    var ctx = this.ctx, g = this.geometry(), C = this.colors, self = this;
    ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
    ctx.clearRect(0, 0, this.w, this.h);

    // Leuchten & Ozean
    var glow = ctx.createRadialGradient(g.cx, g.cy, g.R * 0.9, g.cx, g.cy, g.R * 1.25);
    glow.addColorStop(0, C.glow); glow.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = glow;
    ctx.beginPath(); ctx.arc(g.cx, g.cy, g.R * 1.25, 0, Math.PI * 2); ctx.fill();
    var ocean = ctx.createRadialGradient(g.cx - g.R * 0.35, g.cy - g.R * 0.4, g.R * 0.1, g.cx, g.cy, g.R);
    ocean.addColorStop(0, C.ocean); ocean.addColorStop(1, C.oceanEdge);
    ctx.fillStyle = ocean;
    ctx.beginPath(); ctx.arc(g.cx, g.cy, g.R, 0, Math.PI * 2); ctx.fill();

    ctx.save();
    ctx.beginPath(); ctx.arc(g.cx, g.cy, g.R, 0, Math.PI * 2); ctx.clip();

    // Gradnetz
    ctx.strokeStyle = C.grid; ctx.lineWidth = 1;
    var lat, lng;
    for (lng = -180; lng < 180; lng += 30) this.polyline(function (k) { return [-90 + k * 3, lng]; }, 61, g);
    for (lat = -60; lat <= 60; lat += 30) this.polyline(function (k) { return [lat, -180 + k * 6]; }, 61, g);

    // Land: Punkte auf der Rückseite werden auf den Horizont gelegt
    ctx.fillStyle = C.land; ctx.strokeStyle = C.landStroke; ctx.lineWidth = 0.6;
    ctx.beginPath();
    for (var i = 0; i < this.land.length; i++) {
      var ring = this.land[i], anyFront = false, pts = [];
      for (var j = 0; j < ring.length; j++) {
        var p = this.project(ring[j][1], ring[j][0]);
        if (p.z >= 0) anyFront = true;
        else { var n = Math.hypot(p.x, p.y) || 1; p = { x: p.x / n, y: p.y / n }; }
        pts.push(p);
      }
      if (!anyFront) continue;
      ctx.moveTo(g.cx + pts[0].x * g.R, g.cy - pts[0].y * g.R);
      for (j = 1; j < pts.length; j++) ctx.lineTo(g.cx + pts[j].x * g.R, g.cy - pts[j].y * g.R);
      ctx.closePath();
    }
    ctx.fill(); ctx.stroke();

    // Nacht
    this.drawNight(g);
    ctx.restore();

    // Rand
    ctx.strokeStyle = C.oceanEdge; ctx.lineWidth = 1;
    ctx.beginPath(); ctx.arc(g.cx, g.cy, g.R, 0, Math.PI * 2); ctx.stroke();

    // Reisebögen (gestrichelt, wandern langsam)
    ctx.lineWidth = 1.8; ctx.strokeStyle = C.travel; ctx.setLineDash([5, 5]); ctx.lineDashOffset = -(t / 60) % 10;
    this.arcs.forEach(function (a) { self.drawArc(a, g); });
    ctx.setLineDash([]);

    // Marker (hinten zuerst)
    var visible = [];
    this.markers.forEach(function (m) {
      var p = self.project(m.lat, m.lng);
      if (p.z > 0.02) visible.push({ m: m, p: p });
    });
    visible.sort(function (a, b) { return a.p.z - b.p.z; });
    var labels = [];
    visible.forEach(function (v) { var l = self.drawMarker(v.m, v.p, g, t); if (l) labels.push(l); });
    this.drawLabels(labels);
  };

  // Beschriftungen nach Wichtigkeit setzen, überlappende auslassen
  MeridianGlobe.prototype.drawLabels = function (labels) {
    var ctx = this.ctx, C = this.colors, placed = [];
    ctx.font = '600 12px system-ui, sans-serif'; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
    labels.sort(function (a, b) { return b.prio - a.prio; });
    labels.forEach(function (l) {
      var w = ctx.measureText(l.text).width + 12, box = { x: l.x, y: l.y - 10, w: w, h: 20 };
      var hit = placed.some(function (b) { return box.x < b.x + b.w + 2 && b.x < box.x + box.w + 2 && box.y < b.y + b.h + 2 && b.y < box.y + box.h + 2; });
      if (hit && l.prio < 1e6) return;
      placed.push(box);
      ctx.globalAlpha = l.dim ? 0.3 : 0.9;
      ctx.fillStyle = C.panel;
      ctx.beginPath();
      if (ctx.roundRect) ctx.roundRect(box.x, box.y, box.w, box.h, 6); else ctx.rect(box.x, box.y, box.w, box.h);
      ctx.fill();
      ctx.globalAlpha = l.dim ? 0.3 : 1;
      ctx.fillStyle = C.label; ctx.fillText(l.text, box.x + 6, l.y + 0.5);
    });
    ctx.globalAlpha = 1;
  };

  MeridianGlobe.prototype.polyline = function (fn, n, g) {
    var ctx = this.ctx, open = false;
    ctx.beginPath();
    for (var k = 0; k < n; k++) {
      var ll = fn(k), p = this.project(ll[0], ll[1]);
      if (p.z < 0) { open = false; continue; }
      var x = this.geometry().cx + p.x * g.R, y = g.cy - p.y * g.R;
      if (!open) { ctx.moveTo(x, y); open = true; } else ctx.lineTo(x, y);
    }
    ctx.stroke();
  };

  // Tag/Nacht: kleine Pixelmaske, weich skaliert
  MeridianGlobe.prototype.drawNight = function (g) {
    var now = new Date();
    var start = Date.UTC(now.getUTCFullYear(), 0, 0);
    var doy = (now - start) / 86400000;
    var decl = -23.44 * Math.cos(2 * Math.PI * (doy + 10) / 365);
    var hours = now.getUTCHours() + now.getUTCMinutes() / 60;
    var sun = this.project(decl, (12 - hours) * 15);
    var N = this.nightSize, nctx = this.nightCanvas.getContext('2d');
    var img = nctx.createImageData(N, N), d = img.data;
    var alphaMax = this.colors.nightAlpha;
    var rgb = this.colors.night.split(',').map(function (s) { return parseInt(s, 10) || 0; });
    for (var py = 0; py < N; py++) {
      var v = 1 - (py + 0.5) / N * 2;
      for (var px = 0; px < N; px++) {
        var u = (px + 0.5) / N * 2 - 1, rr = u * u + v * v, idx = (py * N + px) * 4;
        if (rr > 1.02) { d[idx + 3] = 0; continue; }
        var w = Math.sqrt(Math.max(0, 1 - rr));
        var dot = u * sun.x + v * sun.y + w * sun.z;
        var a = Math.min(1, Math.max(0, (0.08 - dot) / 0.25));
        d[idx] = rgb[0]; d[idx + 1] = rgb[1]; d[idx + 2] = rgb[2];
        d[idx + 3] = Math.round(a * a * (3 - 2 * a) * 255 * alphaMax);
      }
    }
    nctx.putImageData(img, 0, 0);
    this.ctx.imageSmoothingEnabled = true;
    this.ctx.drawImage(this.nightCanvas, g.cx - g.R, g.cy - g.R, g.R * 2, g.R * 2);
  };

  MeridianGlobe.prototype.drawArc = function (a, g) {
    var toVec = function (lat, lng) {
      var p = lat * RAD, l = lng * RAD;
      return [Math.cos(p) * Math.cos(l), Math.cos(p) * Math.sin(l), Math.sin(p)];
    };
    var A = toVec(a.from.lat, a.from.lng), B = toVec(a.to.lat, a.to.lng);
    var omega = Math.acos(Math.max(-1, Math.min(1, A[0] * B[0] + A[1] * B[1] + A[2] * B[2])));
    if (omega < 0.001) return;
    var ctx = this.ctx, open = false, steps = 48, lift = 0.08 + omega * 0.12;
    ctx.beginPath();
    for (var k = 0; k <= steps; k++) {
      var s = k / steps, sa = Math.sin((1 - s) * omega) / Math.sin(omega), sb = Math.sin(s * omega) / Math.sin(omega);
      var x = sa * A[0] + sb * B[0], y = sa * A[1] + sb * B[1], z = sa * A[2] + sb * B[2];
      var lat = Math.asin(Math.max(-1, Math.min(1, z))) / RAD, lng = Math.atan2(y, x) / RAD;
      var p = this.project(lat, lng), h = 1 + lift * Math.sin(Math.PI * s);
      var vis = p.z >= 0 || (p.x * p.x + p.y * p.y) * h * h > 1;
      if (!vis) { open = false; continue; }
      var sx = g.cx + p.x * g.R * h, sy = g.cy - p.y * g.R * h;
      if (!open) { ctx.moveTo(sx, sy); open = true; } else ctx.lineTo(sx, sy);
    }
    ctx.stroke();
  };

  MeridianGlobe.prototype.drawMarker = function (m, p, g, t) {
    var ctx = this.ctx, C = this.colors;
    var x = g.cx + p.x * g.R, y = g.cy - p.y * g.R;
    var r = this.markerRadius(m) * (0.6 + 0.4 * p.z);
    var isSel = this.selected === m.id, isHover = this.hover === m.id;
    ctx.globalAlpha = m.dim ? 0.3 : 1;
    if (m.count) {
      // Puls für belegte Standorte
      var pulse = (t / 2200 + (m.id.length % 7) / 7) % 1;
      ctx.strokeStyle = C.accent; ctx.lineWidth = 1.5;
      ctx.globalAlpha = (m.dim ? 0.15 : 0.45) * (1 - pulse);
      ctx.beginPath(); ctx.arc(x, y, r + pulse * 14, 0, Math.PI * 2); ctx.stroke();
      ctx.globalAlpha = m.dim ? 0.3 : 1;
      // Ring nach Status
      var total = m.segments.reduce(function (s, x) { return s + x.value; }, 0) || 1, a0 = -Math.PI / 2;
      ctx.lineWidth = 3.5;
      m.segments.forEach(function (sgm) {
        var a1 = a0 + Math.PI * 2 * sgm.value / total;
        ctx.strokeStyle = sgm.color; ctx.beginPath(); ctx.arc(x, y, r, a0, a1); ctx.stroke(); a0 = a1;
      });
      ctx.fillStyle = C.panel; ctx.beginPath(); ctx.arc(x, y, r - 2, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = C.label; ctx.font = '700 ' + Math.max(10, Math.round(r * 0.9)) + 'px system-ui, sans-serif';
      ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(String(m.count), x, y + 0.5);
    } else {
      ctx.strokeStyle = m.trip ? C.travel : C.muted; ctx.lineWidth = m.trip ? 2.5 : 1.5; ctx.fillStyle = C.panel;
      ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
    }
    if (m.badge) {
      // Ebene „Offene Stellen“: kleines Abzeichen oben rechts
      var bx = x + r * 0.8, by = y - r * 0.8;
      ctx.fillStyle = C.jobs; ctx.beginPath(); ctx.arc(bx, by, 7, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.font = '700 9px system-ui, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(String(m.badge), bx, by + 0.5);
    }
    if (isSel || isHover) {
      ctx.strokeStyle = C.accent; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.arc(x, y, r + 5, 0, Math.PI * 2); ctx.stroke();
    }
    ctx.globalAlpha = 1;
    if (((m.count || m.trip) && p.z > 0.35) || isSel || isHover) {
      return { text: m.label, x: x + r + 6, y: y, dim: m.dim, prio: (isSel || isHover ? 1e6 : 0) + m.count * 10 + p.z };
    }
    return null;
  };

  global.MeridianGlobe = MeridianGlobe;
})(window);
