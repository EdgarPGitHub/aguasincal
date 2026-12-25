/* Piezas de dibujo comunes a todos los vídeos (fondo, textos, iones, gota del logo, etiquetas, tuberías). */
(function () {
  'use strict';
  var C = M.C, el = M.el, set = M.set;

  function poner(e, x, y, s, o) {
    var tr = 'translate(' + x.toFixed(2) + ' ' + y.toFixed(2) + ')';
    if (s !== undefined && s !== 1) { tr += ' scale(' + s.toFixed(3) + ')'; }
    e.setAttribute('transform', tr);
    if (o !== undefined) { e.setAttribute('opacity', Math.max(0, Math.min(1, o)).toFixed(3)); }
    return e;
  }

  function texto(g, x, y, t, o) {
    o = o || {};
    return el('text', {
      x: x, y: y, 'text-anchor': o.ancla || 'middle', 'font-size': o.size || 28, 'font-weight': o.peso || 600, fill: o.color || C.tinta
    }, g, t);
  }

  var clips = 0;

  window.Piezas = {
    poner: poner,
    texto: texto,
    fondo: function (g, color) { return el('rect', { x: 0, y: 0, width: 1280, height: 720, fill: color || C.fondo }, g); },

    /* Ion: Ca y Mg en naranja (lo que forma la cal), Na en verde. Con radio ≥ 11 lleva su símbolo. */
    ion: function (g, tipo, r) {
      var grupo = el('g', {}, g);
      var na = tipo === 'Na';
      el('circle', { r: r, fill: na ? C.sodio : C.cal, stroke: na ? C.sodioBorde : C.calBorde, 'stroke-width': Math.max(1.3, r / 7) }, grupo);
      if (r >= 11) {
        el('text', { y: (r * 0.34).toFixed(1), 'text-anchor': 'middle', 'font-size': (r * 0.92).toFixed(1), 'font-weight': 700, fill: '#fff' }, grupo, tipo);
      }
      return grupo;
    },

    /* La gota del logo, centrada en el origen (unos 20 × 27 px a escala 1) */
    gota: function (g) {
      var gg = el('g', {}, g);
      el('path', { d: 'M16 2.5c-.4 0-.8.2-1 .5C11.3 8 6.5 14 6.5 19.5a9.5 9.5 0 0 0 19 0C25.5 14 20.7 8 17 3c-.2-.3-.6-.5-1-.5Z', fill: '#0a84c6', transform: 'translate(-16 -17)' }, gg);
      el('path', { d: 'M11.2 20.4a4.9 4.9 0 0 0 4.9 4.9', fill: 'none', stroke: '#fff', 'stroke-width': 2, 'stroke-linecap': 'round', transform: 'translate(-16 -17)' }, gg);
      return gg;
    },

    /* Etiqueta con fondo redondeado, centrada en (x, y). Empieza invisible salvo con {visible: true}. */
    pastilla: function (g, x, y, t, o) {
      o = o || {};
      var gg = el('g', { opacity: o.visible ? 1 : 0 }, g);
      var fondo = el('rect', { fill: o.fondo || '#fff', stroke: o.borde || C.linea, 'stroke-width': 2 }, gg);
      var tx = texto(gg, 0, 0, t, { size: o.size || 24, peso: o.peso || 700, color: o.color || C.marca });
      var b = tx.getBBox(), px = 18, py = 9;
      // rx sin pasar de media altura: con un valor enorme el navegador dibuja un óvalo, no una pastilla
      set(fondo, { x: b.x - px, y: b.y - py, width: b.width + 2 * px, height: b.height + 2 * py, rx: b.height / 2 + py });
      gg.medio = b.width / 2 + px;
      gg.centro = b.y + b.height / 2;
      poner(gg, x, y);
      return gg;
    },

    /*
     * Escena 3D (ilustraciones/video.py) a pantalla completa o en un recuadro {x, y, w, h, radio}. camara(s, cx, cy) la
     * acerca s veces centrada en el punto (cx, cy) de la imagen (de 0 a 1, sin enseñar los bordes); en(punto) dice dónde
     * cae en pantalla un punto del .json de la escena con la última cámara (window.PUNTOS[escena].puntos).
     */
    foto: function (g, src, o) {
      o = Object.assign({ x: 0, y: 0, w: 1280, h: 720, radio: 0 }, o);
      var gg = el('g', {}, g), id = 'clip-foto-' + (++clips);
      el('rect', { x: o.x, y: o.y, width: o.w, height: o.h, rx: o.radio }, el('clipPath', { id: id }, gg));
      var dentro = el('g', {}, el('g', { 'clip-path': 'url(#' + id + ')' }, gg));
      el('image', { href: src, x: 0, y: 0, width: 1280, height: 720, preserveAspectRatio: 'none' }, dentro);
      var cam = {}, base = Math.max(o.w / 1280, o.h / 720);
      var f = {
        g: gg,
        capa: el('g', {}, dentro), // lo que se dibuja aquí (en 1280 × 720) se mueve con la foto
        camara: function (s, cx, cy) {
          var e = base * s, w = 1280 * e, h = 720 * e;
          cam = { e: e, x: Math.min(o.x, Math.max(o.x + o.w - w, o.x + o.w / 2 - cx * w)), y: Math.min(o.y, Math.max(o.y + o.h - h, o.y + o.h / 2 - cy * h)) };
          dentro.setAttribute('transform', 'translate(' + cam.x.toFixed(3) + ' ' + cam.y.toFixed(3) + ') scale(' + e.toFixed(5) + ')');
        },
        en: function (p) { return [cam.x + p[0] * 1280 * cam.e, cam.y + p[1] * 720 * cam.e]; },
        opacidad: function (v) { gg.setAttribute('opacity', v.toFixed(3)); gg.setAttribute('display', v <= 0 ? 'none' : 'inline'); }
      };
      f.camara(1, 0.5, 0.5);
      return f;
    },

    /* Rótulo unido con una línea a un punto de la foto: poner(xPunto, yPunto, xRótulo, yRótulo, opacidad) */
    senal: function (g, t, o) {
      o = o || {};
      var gg = el('g', { opacity: 0 }, g);
      var halo = el('line', { stroke: '#fff', 'stroke-width': 8, 'stroke-linecap': 'round' }, gg), l = el('line', { stroke: C.marca, 'stroke-width': 3.5, 'stroke-linecap': 'round' }, gg);
      var punto = el('circle', { r: 9, fill: '#fff', stroke: C.marca, 'stroke-width': 5 }, gg);
      var p = window.Piezas.pastilla(gg, 0, 0, t, Object.assign({ visible: true, size: 28, borde: C.marca }, o));
      return {
        poner: function (x, y, lx, ly, op) {
          var borde = lx + (x > lx ? 1 : -1) * Math.min(p.medio - 10, Math.abs(x - lx));
          [halo, l].forEach(function (e) { set(e, { x1: x.toFixed(1), y1: y.toFixed(1), x2: borde.toFixed(1), y2: ly }); });
          set(punto, { cx: x.toFixed(1), cy: y.toFixed(1) });
          poner(p, lx, ly - p.centro);
          gg.setAttribute('opacity', op.toFixed(3));
        }
      };
    },

    /* Lupa: círculo que enseña lo que no se ve, unido a un punto de la foto. abrir(q, x, y) la abre (0..1) desde (x, y) */
    lupa: function (g, cx, cy, r, fondo) {
      var gg = el('g', { opacity: 0 }, g), id = 'clip-lupa-' + (++clips);
      var halo = el('line', { stroke: '#fff', 'stroke-width': 9, 'stroke-linecap': 'round' }, gg), l = el('line', { stroke: C.acento, 'stroke-width': 4, 'stroke-linecap': 'round' }, gg);
      var punto = el('circle', { r: 11, fill: '#fff', stroke: C.acento, 'stroke-width': 5 }, gg);
      var bola = el('g', {}, gg);
      el('circle', { r: r + 9, fill: '#fff' }, bola);
      el('circle', { r: r }, el('clipPath', { id: id }, bola));
      var dentro = el('g', { 'clip-path': 'url(#' + id + ')' }, bola);
      el('circle', { r: r, fill: fondo || C.agua }, dentro);
      el('circle', { r: r, fill: 'none', stroke: C.acento, 'stroke-width': 5 }, bola);
      return {
        g: dentro,
        abrir: function (q, x, y) {
          var px = M.mezcla(x, cx, q), py = M.mezcla(y, cy, q);
          [halo, l].forEach(function (e) { set(e, { x1: x.toFixed(1), y1: y.toFixed(1), x2: px.toFixed(1), y2: py.toFixed(1) }); });
          set(punto, { cx: x.toFixed(1), cy: y.toFixed(1) });
          poner(bola, px, py, Math.max(0.001, q));
          gg.setAttribute('opacity', Math.min(1, q * 4).toFixed(3));
        }
      };
    },

    /* Agua que corre por una manguera de la foto: puntos (0..1) de «caminos» del .json; ver(q) la dibuja y fluir(t) la mueve */
    corriente: function (g, puntos, o) {
      o = o || {};
      var d = 'M' + puntos.map(function (q) { return (q[0] * 1280).toFixed(1) + ' ' + (q[1] * 720).toFixed(1); }).join(' L');
      var comun = { d: d, fill: 'none', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' };
      var a = el('path', Object.assign({ stroke: '#fff', 'stroke-width': 11, opacity: 0.9 }, comun), g), b = el('path', Object.assign({ stroke: o.color || C.acento, 'stroke-width': 7 }, comun), g);
      var c = el('path', Object.assign({ stroke: '#bfe6fb', 'stroke-width': 3, 'stroke-dasharray': '7 13' }, comun), g), L = b.getTotalLength();
      return {
        L: L,
        ver: function (q) {
          [a, b].forEach(function (e) { set(e, { 'stroke-dasharray': L + ' ' + (L + 20), 'stroke-dashoffset': (L * (1 - q)).toFixed(1), display: q > 0 ? 'inline' : 'none' }); });
          c.setAttribute('opacity', q >= 1 ? 1 : 0);
        },
        fluir: function (t) { c.setAttribute('stroke-dashoffset', (-(t * 34) % 20).toFixed(1)); },
        punto: function (s) { return b.getPointAtLength(Math.max(0, Math.min(L, s))); }
      };
    },

    /* Firma final sobre una foto: velo claro a la izquierda, gota, AguaSinCal.es y una nota en dos líneas */
    firma: function (g, n1, n2) {
      var id = 'velo-' + (++clips), gr = el('linearGradient', { id: id }, g);
      [[0, 0.95], [0.46, 0.9], [0.72, 0]].forEach(function (s) { el('stop', { offset: s[0], 'stop-color': '#f3f7fb', 'stop-opacity': s[1] }, gr); });
      el('rect', { width: 1280, height: 720, fill: 'url(#' + id + ')' }, g);
      var logo = window.Piezas.gota(g), m = el('text', { x: 84, y: 392, 'font-size': 76, 'font-weight': 800, fill: C.marca }, g);
      el('tspan', {}, m, 'Agua'); el('tspan', { fill: C.acento }, m, 'SinCal'); el('tspan', { fill: C.tinta2, 'font-weight': 600 }, m, '.es');
      texto(g, 86, 456, n1, { size: 32, peso: 600, color: C.tinta, ancla: 'start' }); texto(g, 86, 500, n2, { size: 32, peso: 600, color: C.tinta, ancla: 'start' });
      return function (t, a) { poner(logo, 122, 262, Math.max(0.001, 3.6 * M.p(t, a, 0.7, M.rebote))); };
    },

    /* Título sobre una foto: velo claro a la izquierda, gota, dos líneas y una nota */
    portada: function (g, a, b, nota) {
      var id = 'velo-' + (++clips), gr = el('linearGradient', { id: id }, g);
      [[0, 0.94], [0.42, 0.86], [0.66, 0]].forEach(function (s) { el('stop', { offset: s[0], 'stop-color': '#f3f7fb', 'stop-opacity': s[1] }, gr); });
      el('rect', { width: 1280, height: 720, fill: 'url(#' + id + ')' }, g);
      var logo = window.Piezas.gota(g);
      var t1 = texto(g, 84, 372, a, { size: 62, peso: 800, color: C.marca, ancla: 'start' }), t2 = texto(g, 84, 446, b, { size: 62, peso: 800, color: C.acento, ancla: 'start' });
      var sub = texto(g, 86, 506, nota, { size: 28, peso: 500, color: C.tinta2, ancla: 'start' });
      return function (t) {
        poner(logo, 122, 250, Math.max(0.001, 3.6 * M.p(t, 0.05, 0.7, M.rebote)));
        [t1, t2].forEach(function (e, i) { var q = M.p(t, 0.25 + i * 0.15, 0.6, M.salida); poner(e, 0, (1 - q) * 24, 1, q); });
        sub.setAttribute('opacity', M.p(t, 1.0, 0.6).toFixed(3));
      };
    },

    /* Marca discreta en la esquina mientras se explica: legible también sobre las fotos */
    marca: function (g) {
      var gg = el('g', { opacity: 0 }, g);
      el('rect', { x: 1084, y: 662, width: 180, height: 42, rx: 21, fill: '#fff', opacity: 0.82 }, gg);
      poner(window.Piezas.gota(gg), 1108, 684, 0.85);
      texto(gg, 1123, 690, 'AguaSinCal.es', { ancla: 'start', size: 19, peso: 700, color: C.marca });
      return gg;
    },

    check: function (g, color) {
      var gg = el('g', {}, g);
      el('circle', { r: 18, fill: color || C.sodio }, gg);
      el('path', { d: 'M-8 0 L-2 6 L9 -6', fill: 'none', stroke: '#fff', 'stroke-width': 4.5, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, gg);
      return gg;
    },

    /* Tubería que se dibuja (dibujar(0..1)) y por la que corre el agua (fluir(t)); punto(s) da la posición a s px */
    tubo: function (g, d, o) {
      o = o || {};
      var gg = el('g', {}, g);
      var comun = { d: d, fill: 'none', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' };
      var ext = el('path', Object.assign({ stroke: '#9fb3c8', 'stroke-width': o.ancho || 26 }, comun), gg);
      var int = el('path', Object.assign({ stroke: C.agua, 'stroke-width': (o.ancho || 26) - 10 }, comun), gg);
      var flujo = el('path', Object.assign({ stroke: '#8cc8ea', 'stroke-width': 4, 'stroke-dasharray': '12 22', opacity: 0 }, comun), gg);
      var L = ext.getTotalLength();
      return {
        g: gg, L: L,
        dibujar: function (pr) {
          [ext, int].forEach(function (e) { set(e, { 'stroke-dasharray': L + ' ' + L, 'stroke-dashoffset': (L * (1 - pr)).toFixed(1) }); });
          gg.setAttribute('opacity', pr > 0 ? 1 : 0);
          flujo.setAttribute('opacity', pr >= 1 ? 1 : 0);
        },
        fluir: function (t, v) { flujo.setAttribute('stroke-dashoffset', (-(t * (v || 70)) % 34).toFixed(1)); },
        punto: function (s) { return ext.getPointAtLength(Math.max(0, Math.min(L, s))); }
      };
    }
  };
})();
