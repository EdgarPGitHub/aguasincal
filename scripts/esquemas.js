#!/usr/bin/env node
/*
 * Prepara los esquemas con partes numeradas de las guías (data/esquemas.json) a partir de las escenas 3D:
 *
 *   python ilustraciones/video.py 1920 32 0 descalcificador-partes osmosis-abierta
 *   node scripts/esquemas.js
 *
 * Recorta cada escena y escribe assets/img/esquema-<clave>.webp y .jpg, y en data/esquemas.json el tamaño de la imagen y
 * la posición (x, y en % de la imagen) de cada parte; «mover» la aparta un poco para que el número no tape la pieza. Los
 * números los pone la plantilla (components/esquema.twig), así una misma imagen sirve para resaltar partes distintas en
 * cada guía. Necesita Playwright con Chromium.
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const raiz = path.resolve(__dirname, '..'), datos = path.join(raiz, 'data', 'esquemas.json');
  const texto = fs.readFileSync(datos, 'utf8'), esquemas = JSON.parse(texto);
  const navegador = await chromium.launch(), pagina = await navegador.newPage();
  for (const [clave, e] of Object.entries(esquemas)) {
    const base = path.join(raiz, 'ilustraciones', 'out', 'video', e.escena), puntos = JSON.parse(fs.readFileSync(base + '.json', 'utf8')).puntos;
    const [x, y, w, h] = e.recorte;
    const r = await pagina.evaluate(async ([b64, x, y, w, h]) => {
      const img = new Image();
      img.src = 'data:image/png;base64,' + b64;
      await img.decode();
      const c = document.createElement('canvas'), escala = Math.min(1, 1000 / (w * img.width));
      c.width = Math.round(w * img.width * escala); c.height = Math.round(h * img.height * escala);
      const k = c.getContext('2d');
      k.imageSmoothingQuality = 'high';
      k.drawImage(img, x * img.width, y * img.height, w * img.width, h * img.height, 0, 0, c.width, c.height);
      return { ancho: c.width, alto: c.height, jpg: c.toDataURL('image/jpeg', 0.86).split(',')[1], webp: c.toDataURL('image/webp', 0.82).split(',')[1] };
    }, [fs.readFileSync(base + '.png').toString('base64'), x, y, w, h]);
    for (const ext of ['jpg', 'webp']) { fs.writeFileSync(path.join(raiz, 'assets', 'img', `esquema-${clave}.${ext}`), Buffer.from(r[ext], 'base64')); }
    e.ancho = r.ancho; e.alto = r.alto;
    for (const p of e.partes) {
      const [dx, dy] = p.mover || [0, 0], q = [puntos[p.punto][0] + dx, puntos[p.punto][1] + dy];
      p.x = Math.round((q[0] - x) / w * 1000) / 10; p.y = Math.round((q[1] - y) / h * 1000) / 10;
      if (p.x < 3 || p.x > 97 || p.y < 3 || p.y > 97) { throw new Error(`${clave}: la parte ${p.id} queda fuera del recorte (${p.x}, ${p.y})`); }
    }
    console.log(`${clave}: ${r.ancho}×${r.alto}, ${Math.round(r.webp.length * 0.75 / 1024)} KB, ${e.partes.length} partes`);
  }
  const salida = JSON.stringify(esquemas, null, 2) + '\n';
  fs.writeFileSync(datos, texto.includes('\r\n') ? salida.replace(/\n/g, '\r\n') : salida);
  await navegador.close();
})().catch((e) => { console.error(e); process.exit(1); });
