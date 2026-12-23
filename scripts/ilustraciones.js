#!/usr/bin/env node
/*
 * Exporta las ilustraciones de ilustraciones/dibujos.js a assets/img/: <nombre>.jpg (1200×630, para Google y redes)
 * y <nombre>.webp (900×473, la que se ve en la página).
 *
 *   node scripts/ilustraciones.js            # todas
 *   node scripts/ilustraciones.js empresas   # solo esa
 *
 * El nombre es el último tramo de la URL de la página (app/src/Imagenes.php). Necesita Playwright con Chromium.
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const raiz = path.resolve(__dirname, '..');
  const navegador = await chromium.launch();
  const pagina = await navegador.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1.5 });
  pagina.on('pageerror', (e) => { throw e; });
  await pagina.goto('file://' + path.join(raiz, 'ilustraciones', 'index.html'));
  const pedidas = process.argv.slice(2);
  const nombres = pedidas.length ? pedidas : await pagina.evaluate(() => Object.keys(window.DIBUJOS));
  const conversor = await navegador.newPage();
  let total = 0;
  for (const nombre of nombres) {
    await pagina.evaluate((n) => window.dibujar(n), nombre);
    const png = (await pagina.screenshot()).toString('base64');
    const archivos = await conversor.evaluate(async (b64) => {
      const img = new Image();
      img.src = 'data:image/png;base64,' + b64;
      await img.decode();
      const a = (w, h, tipo, q) => {
        const c = document.createElement('canvas');
        c.width = w; c.height = h;
        const x = c.getContext('2d');
        x.imageSmoothingQuality = 'high';
        x.drawImage(img, 0, 0, w, h);
        return c.toDataURL(tipo, q).split(',')[1];
      };
      return { jpg: a(1200, 630, 'image/jpeg', 0.84), webp: a(900, 473, 'image/webp', 0.8) };
    }, png);
    for (const [ext, datos] of Object.entries(archivos)) {
      const b = Buffer.from(datos, 'base64');
      fs.writeFileSync(path.join(raiz, 'assets', 'img', `${nombre}.${ext}`), b);
      total += b.length;
    }
  }
  console.log(`${nombres.length} ilustraciones, ${Math.round(total / 1024)} KB en total`);
  await navegador.close();
})().catch((e) => { console.error(e); process.exit(1); });
