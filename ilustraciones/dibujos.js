/*
 * Ilustraciones de las páginas (1200×630), para Google, redes y la propia web. Las exporta scripts/ilustraciones.js.
 * Sin texto encima (Google lo desaconseja) y con lo importante en el centro: en los resultados se recortan en cuadrado.
 */
(function () {
  'use strict';
  var C = Object.assign({}, M.C, { cielo: '#cfe8f7', naranja: '#fbdcc0', verde: '#d3eedf', crema: '#fbeecb', gris: '#8fa3b8', metal: '#c9d5e1', metalOsc: '#8a9db2', aguaViva: '#4aa8dc' });
  var el = M.el, P = window.Piezas, LINEA = 9;

  function grupo(g, x, y, s, giro) { return el('g', { transform: 'translate(' + x + ' ' + y + ') scale(' + (s || 1) + ')' + (giro ? ' rotate(' + giro + ')' : '') }, g); }
  function caja(g, x, y, w, h, r, relleno, borde, grosor) { return el('rect', { x: x, y: y, width: w, height: h, rx: r, fill: relleno, stroke: borde === null ? 'none' : borde || C.marca, 'stroke-width': grosor || LINEA }, g); }
  function circulo(g, x, y, r, relleno, borde, grosor) { return el('circle', { cx: x, cy: y, r: r, fill: relleno, stroke: borde || 'none', 'stroke-width': grosor || LINEA }, g); }
  function trazo(g, d, color, grosor, relleno) { return el('path', { d: d, fill: relleno || 'none', stroke: color || C.marca, 'stroke-width': grosor || LINEA, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, g); }

  /* Fondo de color con un círculo claro que centra la mirada */
  function fondo(g, color) {
    el('rect', { width: 1200, height: 630, fill: color }, g);
    circulo(g, 600, 315, 290, 'rgba(255,255,255,.62)');
    [[110, 120, 26], [1090, 520, 34], [190, 520, 16], [1030, 110, 18], [70, 340, 12], [1140, 300, 12]].forEach(function (c) { circulo(g, c[0], c[1], c[2], 'rgba(255,255,255,.6)'); });
  }
  function suelo(g, x1, x2, y) { trazo(g, 'M' + x1 + ' ' + y + ' H' + x2, C.marca, LINEA); }
  function gota(g, x, y, s, color) {
    var e = grupo(g, x, y, s);
    el('path', { d: 'M0 -34 C-10 -18 -24 -2 -24 14 A24 24 0 0 0 24 14 C24 -2 10 -18 0 -34Z', fill: color || C.aguaViva }, e);
    trazo(e, 'M-12 15 A12 12 0 0 0 -1 26', 'rgba(255,255,255,.85)', 5);
  }
  /* Descalcificador de armario: base en (0, 0), 200 de ancho y 380 de alto */
  function descalcificador(g, x, y, s) {
    var e = grupo(g, x, y, s);
    caja(e, -100, -330, 200, 330, 24, '#fff');
    caja(e, -100, -385, 200, 90, 24, C.marca);
    caja(e, -52, -362, 104, 42, 8, '#9fe0c0', null);
    trazo(e, 'M-36 -341 H4 M16 -341 H36', C.sodioBorde, 7);
    caja(e, -62, -262, 124, 214, 20, C.agua, C.acento, 7);
    var az = M.azar(3);
    for (var f = 0; f < 5; f++) { for (var c = 0; c < 4; c++) { circulo(e, -44 + c * 28 + (f % 2 ? 7 : 0) - 2 + az() * 3, -72 - f * 26, 12, C.resina, C.resinaBorde, 3); } }
    return e;
  }
  function grifo(g, x, y, s, conCal) {
    var e = grupo(g, x, y, s);
    trazo(e, 'M-150 0 H-20 C50 0 70 30 70 96', C.marca, 74); trazo(e, 'M-150 0 H-20 C50 0 70 30 70 96', C.metal, 56);
    trazo(e, 'M-135 -12 H-20 C28 -12 46 2 56 30', '#fff', 9);
    caja(e, -186, -62, 42, 124, 12, C.metalOsc);
    caja(e, -78, -92, 34, 62, 6, C.metalOsc); caja(e, -128, -122, 134, 38, 19, C.acento);
    caja(e, 26, 92, 88, 30, 9, C.metalOsc);
    if (conCal) {
      [[32, 124, 17], [58, 132, 21], [88, 128, 18], [108, 116, 13], [28, 104, 11], [-10, 36, 13], [16, 48, 16], [-34, 34, 9]].forEach(function (c) { circulo(e, c[0], c[1], c[2], '#fffdf7', '#d9c9a4', 4); });
    }
  }
  function vaso(g, x, y, s) {
    var e = grupo(g, x, y, s);
    el('path', { d: 'M-52 -70 L-42 70 Q-41 80 -30 80 H30 Q41 80 42 70 L52 -70Z', fill: C.aguaViva }, e);
    el('path', { d: 'M-62 -130 L-46 72 Q-45 84 -32 84 H32 Q45 84 46 72 L62 -130', fill: 'rgba(255,255,255,.35)', stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e);
    trazo(e, 'M-30 -40 L-24 40', 'rgba(255,255,255,.8)', 8);
  }
  function filtro(g, x, y, s, color) {
    var e = grupo(g, x, y, s);
    caja(e, -46, -110, 92, 230, 30, color || '#fff'); caja(e, -58, -150, 116, 54, 14, C.marca);
    for (var i = 0; i < 5; i++) { trazo(e, 'M-24 ' + (-66 + i * 36) + ' H24', color ? 'rgba(255,255,255,.75)' : C.acento, 9); }
  }
  /* Equipo de ósmosis: tres filtros y la membrana encima */
  function osmosis(g, x, y, s) {
    var e = grupo(g, x, y, s);
    caja(e, -190, -230, 380, 70, 32, '#fff'); caja(e, 130, -244, 50, 98, 14, C.acento); trazo(e, 'M-150 -195 H100', C.aguaViva, 14);
    filtro(e, -126, 20, 1); filtro(e, 0, 20, 1, C.acento); filtro(e, 126, 20, 1);
    trazo(e, 'M-68 -104 H-58 M58 -104 H68', C.marca, 18);
  }
  function fuente(g, x, y, s) {
    var e = grupo(g, x, y, s);
    el('path', { d: 'M-62 -300 L-62 -420 Q-62 -452 -32 -452 H32 Q62 -452 62 -420 L62 -300Z', fill: C.aguaViva, stroke: C.marca, 'stroke-width': LINEA }, e);
    trazo(e, 'M-36 -418 V-330', 'rgba(255,255,255,.8)', 10); circulo(e, 18, -370, 9, 'rgba(255,255,255,.7)'); circulo(e, 32, -400, 6, 'rgba(255,255,255,.7)');
    caja(e, -92, -310, 184, 310, 22, '#fff'); caja(e, -62, -272, 124, 116, 12, C.agua, C.acento, 7);
    caja(e, -38, -272, 22, 34, 5, C.acento, null); caja(e, 16, -272, 22, 34, 5, C.calor, null);
    el('path', { d: 'M-46 -206 L-40 -162 H-14 L-8 -206Z', fill: '#fff', stroke: C.marca, 'stroke-width': 6, 'stroke-linejoin': 'round' }, e);
    trazo(e, 'M-52 -96 H52 M-52 -66 H52', C.metal, 9);
  }
  function llave(g, x, y, s, giro) {
    var e = grupo(g, x, y, s, giro);
    el('path', { d: 'M-24 -40 V130 A24 24 0 0 0 24 130 V-40 A64 64 0 0 0 40 -146 V-92 L0 -72 L-40 -92 V-146 A64 64 0 0 0 -24 -40Z', fill: C.metal, stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e);
    circulo(e, 0, 124, 9, C.marca);
  }
  function euro(g, x, y, s) {
    var e = grupo(g, x, y, s);
    circulo(e, 0, 0, 72, '#f5c244', C.marca); circulo(e, 0, 0, 54, 'none', '#d79b1c', 5);
    trazo(e, 'M28 -26 A34 34 0 1 0 28 26 M-46 -9 H10 M-46 9 H6', C.marca, 11);
  }
  function calendario(g, x, y, s, marcas) {
    var e = grupo(g, x, y, s);
    caja(e, -100, -90, 200, 190, 20, '#fff'); el('path', { d: 'M-100 -40 V-70 Q-100 -90 -80 -90 H80 Q100 -90 100 -70 V-40Z', fill: C.calor, stroke: C.marca, 'stroke-width': LINEA }, e);
    trazo(e, 'M-52 -112 V-72 M52 -112 V-72', C.marca, 14);
    for (var i = 0; i < 12; i++) { caja(e, -78 + (i % 4) * 43, -20 + Math.floor(i / 4) * 38, 26, 22, 5, i === (marcas || 6) ? C.sodio : C.linea, null); }
  }
  function bien(g, x, y, s) { var e = grupo(g, x, y, s); circulo(e, 0, 0, 50, C.sodio, '#fff', 8); trazo(e, 'M-22 2 L-6 18 L24 -16', '#fff', 13); }
  function aviso(g, x, y, s) { var e = grupo(g, x, y, s); el('path', { d: 'M0 -56 L62 50 H-62Z', fill: '#f5c244', stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e); trazo(e, 'M0 -18 V14 M0 32 V33', C.marca, 13); }
  function charco(g, x, y, s) { var e = grupo(g, x, y, s); el('path', { d: 'M-170 0 C-170 -26 -90 -30 -50 -24 C10 -40 120 -34 160 -12 C200 14 120 30 60 26 C0 40 -170 34 -170 0Z', fill: C.aguaViva }, e); trazo(e, 'M-110 -2 H-30 M40 6 H90', 'rgba(255,255,255,.8)', 7); }
  function saco(g, x, y, s) {
    var e = grupo(g, x, y, s);
    el('path', { d: 'M-80 0 Q-96 -90 -72 -176 H72 Q96 -90 80 0Z', fill: '#fff', stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e);
    caja(e, -84, -204, 168, 36, 10, C.acento); [[-30, -100], [0, -120], [30, -98], [-14, -70], [18, -66]].forEach(function (c) { el('rect', { x: c[0] - 11, y: c[1] - 11, width: 22, height: 22, rx: 4, fill: C.agua, stroke: C.acento, 'stroke-width': 5, transform: 'rotate(18 ' + c[0] + ' ' + c[1] + ')' }, e); });
  }
  function casa(g, x, y, s) {
    var e = grupo(g, x, y, s);
    caja(e, -150, -170, 300, 170, 8, '#fff'); el('path', { d: 'M-186 -160 L0 -310 L186 -160Z', fill: C.calor, stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e);
    caja(e, -36, -104, 72, 104, 8, C.acento); caja(e, -118, -120, 54, 54, 8, C.agua, C.marca, 7); caja(e, 64, -120, 54, 54, 8, C.agua, C.marca, 7);
  }
  function pin(g, x, y, s, color) { var e = grupo(g, x, y, s); el('path', { d: 'M0 0 C-22 -44 -62 -70 -62 -118 A62 62 0 0 1 62 -118 C62 -70 22 -44 0 0Z', fill: color || C.calor, stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e); circulo(e, 0, -118, 24, '#fff'); }
  function taza(g, x, y, s) {
    var e = grupo(g, x, y, s);
    trazo(e, 'M70 -74 H92 A30 30 0 0 1 92 -14 H60', C.marca, 24); trazo(e, 'M70 -74 H92 A30 30 0 0 1 92 -14 H60', '#fff', 8);
    el('path', { d: 'M-80 -100 H80 V-50 A60 60 0 0 1 20 10 H-20 A60 60 0 0 1 -80 -50Z', fill: '#fff', stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, e);
    el('path', { d: 'M-66 -88 H66 V-72 H-66Z', fill: '#7a4a24' }, e); caja(e, -104, 12, 208, 20, 10, C.metal); trazo(e, 'M-30 -124 q14 -20 0 -40 q-14 -20 0 -40 M26 -124 q14 -20 0 -40 q-14 -20 0 -40', C.gris, 9);
  }
  /* Indicador de dureza: de verde (blanda) a rojo (muy dura), con la aguja en el nivel 0-3 */
  function indicador(g, x, y, s, nivel) {
    var e = grupo(g, x, y, s), col = [C.blanda, '#e3b32d', '#e5822b', C.muyDura], R = 170;
    var pt = function (a, r) { return (-r * Math.cos(a)).toFixed(1) + ' ' + (-r * Math.sin(a)).toFixed(1); };
    trazo(e, 'M' + pt(0, R) + ' A' + R + ' ' + R + ' 0 0 1 ' + pt(Math.PI, R), C.marca, 72);
    col.forEach(function (c, i) { el('path', { d: 'M' + pt(Math.PI * (i / 4) + 0.02, R) + ' A' + R + ' ' + R + ' 0 0 1 ' + pt(Math.PI * ((i + 1) / 4) - 0.02, R), fill: 'none', stroke: c, 'stroke-width': 54 }, e); });
    var a = Math.PI * (nivel + 0.5) / 4;
    el('path', { d: 'M' + pt(a - Math.PI / 2, 15) + ' L' + pt(a, 150) + ' L' + pt(a + Math.PI / 2, 15) + 'Z', fill: C.marca, stroke: C.marca, 'stroke-width': 6, 'stroke-linejoin': 'round' }, e); circulo(e, 0, 0, 26, C.marca); circulo(e, 0, 0, 9, '#fff');
  }
  function flecha(g, d, color) { trazo(g, d, color || C.acento, 14); }

  var nivel = function (n, color) {
    return function (g) {
      fondo(g, color); indicador(g, 600, 330, 1.12, n); gota(g, 600, 470, 2.1);
      for (var i = 0, p = [[470, 440], [730, 440], [440, 510], [760, 510], [500, 555], [700, 555]]; i < n * 2; i++) { P.poner(P.ion(g, i % 2 ? 'Mg' : 'Ca', 27), p[i][0], p[i][1]); }
    };
  };

  window.DIBUJOS = {
    'inicio': function (g) { fondo(g, C.cielo); suelo(g, 250, 950, 545); casa(g, 555, 541, 1.25); descalcificador(g, 850, 541, 0.62); gota(g, 385, 165, 1.1); gota(g, 790, 150, 1.5); bien(g, 745, 300, 0.85); },
    'descalcificadores': function (g) { fondo(g, C.cielo); suelo(g, 290, 910, 560); descalcificador(g, 600, 556, 1.22); [[345, 220, 'Ca'], [420, 290, 'Mg'], [335, 350, 'Ca']].forEach(function (i) { P.poner(P.ion(g, i[2], 32), i[0], i[1]); }); flecha(g, 'M380 440 H450 M428 416 L452 440 L428 464'); gota(g, 830, 250, 1.5); gota(g, 880, 370, 1.1); flecha(g, 'M750 440 H820 M798 416 L822 440 L798 464', C.sodio); },
    'osmosis-inversa': function (g) { fondo(g, C.cielo); osmosis(g, 530, 380, 1.12); vaso(g, 845, 430, 1.05); gota(g, 845, 210, 1.3); },
    'filtros-agua': function (g) { fondo(g, C.verde); filtro(g, 480, 340, 1.5); filtro(g, 680, 340, 1.5, C.acento); gota(g, 850, 300, 1.7); flecha(g, 'M310 300 H380 M356 274 L382 300 L356 326'); },
    'fuentes-agua-empresas': function (g) { fondo(g, C.cielo); suelo(g, 300, 900, 570); fuente(g, 560, 566, 1.13); vaso(g, 790, 482, 0.95); gota(g, 790, 260, 1.4); },
    'mantenimiento-reparacion': function (g) { fondo(g, C.crema); suelo(g, 290, 910, 560); descalcificador(g, 520, 556, 1.18); llave(g, 770, 350, 1.35, 28); bien(g, 850, 170, 0.9); },
    'osmosis-hosteleria': function (g) { fondo(g, C.crema); suelo(g, 260, 940, 520); taza(g, 510, 480, 1.7); vaso(g, 800, 428, 1.08); gota(g, 800, 190, 1.2); },
    'calculadora-descalcificador': function (g) { fondo(g, C.verde); suelo(g, 290, 920, 560); caja(g, 340, 110, 270, 400, 30, C.marca); caja(g, 372, 145, 206, 80, 12, '#9fe0c0', null); trazo(g, 'M400 198 H470', C.sodioBorde, 12); for (var i = 0; i < 12; i++) { caja(g, 374 + (i % 3) * 72, 252 + Math.floor(i / 3) * 60, 56, 44, 10, i === 11 ? C.calor : '#fff', null); } descalcificador(g, 770, 556, 1.05); },
    'dureza-agua': function (g) { fondo(g, C.cielo); indicador(g, 600, 400, 1.25, 2); gota(g, 600, 510, 1.7); pin(g, 330, 230, 0.8); pin(g, 880, 240, 0.8, C.sodio); },
    'dureza-blanda': nivel(0, C.verde),
    'dureza-media': nivel(1, C.crema),
    'dureza-dura': nivel(2, C.naranja),
    'dureza-muy-dura': nivel(3, '#f6cabd'),
    'empresas': function (g) {
      fondo(g, C.cielo); suelo(g, 280, 920, 550);
      caja(g, 380, 290, 440, 258, 10, '#fff'); for (var i = 0; i < 6; i++) { el('path', { d: 'M' + (362 + i * 79.5) + ' 210 h79.5 v80 a39.75 39.75 0 0 1 -79.5 0Z', fill: i % 2 ? '#fff' : C.acento, stroke: C.marca, 'stroke-width': LINEA, 'stroke-linejoin': 'round' }, g); }
      caja(g, 425, 370, 200, 120, 10, C.agua, C.marca, 7); gota(g, 525, 434, 1.2); caja(g, 675, 370, 100, 178, 8, C.marca); circulo(g, 755, 460, 7, '#fff'); pin(g, 600, 190, 1.0); llave(g, 885, 400, 0.85, 24);
    },
    'agua-dura-que-es': function (g) { fondo(g, C.naranja); grifo(g, 590, 222, 1.5, true); P.poner(P.ion(g, 'Ca', 36), 700, 455); P.poner(P.ion(g, 'Mg', 32), 640, 535); P.poner(P.ion(g, 'Ca', 30), 765, 540); gota(g, 480, 480, 1.8); },
    'alquiler-o-compra-osmosis': function (g) { fondo(g, C.verde); calendario(g, 420, 330, 1.2); euro(g, 785, 325, 1.75); flecha(g, 'M560 290 H640 M616 264 L642 290 L616 316'); flecha(g, 'M640 370 H560 M584 344 L558 370 L584 396', C.sodio); },
    'cada-cuanto-cambiar-filtros-osmosis': function (g) { fondo(g, C.cielo); filtro(g, 440, 335, 1.55, C.acento); calendario(g, 740, 350, 1.45, 5); bien(g, 890, 190, 0.95); },
    'descalcificador-no-gasta-sal': function (g) { fondo(g, C.naranja); suelo(g, 290, 920, 555); descalcificador(g, 490, 551, 1.18); saco(g, 780, 551, 1.4); aviso(g, 780, 185, 1.05); },
    'descalcificador-o-osmosis': function (g) { fondo(g, C.cielo); el('path', { d: 'M600 0 H1200 V630 H600Z', fill: C.verde }, g); circulo(g, 600, 315, 290, 'rgba(255,255,255,.62)'); descalcificador(g, 440, 540, 1.1); osmosis(g, 775, 380, 0.88); trazo(g, 'M600 70 V560', C.marca, 7).setAttribute('stroke-dasharray', '4 22'); },
    'descalcificador-pierde-agua': function (g) { fondo(g, C.naranja); suelo(g, 270, 930, 535); charco(g, 670, 548, 1.6); descalcificador(g, 560, 531, 1.15); gota(g, 740, 330, 1.1); gota(g, 760, 440, 1.4); aviso(g, 830, 190, 1.05); },
    'fuente-agua-oficina-alquiler': function (g) { fondo(g, C.verde); suelo(g, 290, 910, 570); fuente(g, 500, 566, 1.13); calendario(g, 780, 220, 0.95); euro(g, 780, 465, 1.1); },
    'mantenimiento-descalcificador': function (g) { fondo(g, C.verde); suelo(g, 270, 930, 555); descalcificador(g, 600, 551, 1.2); saco(g, 385, 551, 1.0); llave(g, 825, 380, 1.15, 24); bien(g, 745, 130, 0.95); },
    'osmosis-no-para-de-tirar-agua': function (g) { fondo(g, C.naranja); osmosis(g, 560, 320, 1.08); trazo(g, 'M766 170 H850 V400', C.marca, 38); trazo(g, 'M766 170 H850 V400', C.metal, 20); gota(g, 850, 455, 1.2); gota(g, 850, 530, 0.9); charco(g, 780, 588, 0.95); aviso(g, 370, 535, 0.75); },
    'precio-descalcificador': function (g) { fondo(g, C.crema); suelo(g, 290, 910, 560); descalcificador(g, 500, 556, 1.2); euro(g, 780, 215, 1.35); euro(g, 730, 470, 0.95); euro(g, 860, 480, 0.8); }
  };
  window.dibujar = function (nombre) { var l = document.getElementById('lienzo'); l.textContent = ''; window.DIBUJOS[nombre](el('g', {}, l)); };
})();
