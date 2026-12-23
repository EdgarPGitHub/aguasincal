#!/usr/bin/env node
/*
 * Pasa a assets/img/ las imágenes que genera ilustraciones/web.py: <nombre>.jpg (1200×630, para Google y redes) y
 * <nombre>.webp (900×473, la que se ve en la página).
 *
 *   python ilustraciones/web.py 1200 32 0 [nombre…]   # genera los PNG en ilustraciones/out/ (necesita: pip install bpy)
 *   node scripts/ilustraciones.js [nombre…]           # los convierte; sin nombres, todos los que haya
 *
 * El nombre es el último tramo de la URL de la página (app/src/Imagenes.php). Necesita Playwright con Chromium.
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const raiz = path.resolve(__dirname, '..');
  const origen = path.join(raiz, 'ilustraciones', 'out');
  const pedidas = process.argv.slice(2);
  const nombres = pedidas.length ? pedidas : fs.readdirSync(origen).filter((f) => f.endsWith('.png')).map((f) => f.slice(0, -4));
  const navegador = await chromium.launch();
  const pagina = await navegador.newPage();
  let total = 0;
  for (const nombre of nombres) {
    const png = fs.readFileSync(path.join(origen, `${nombre}.png`)).toString('base64');
    const archivos = await pagina.evaluate(async (b64) => {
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
      return { jpg: a(1200, 630, 'image/jpeg', 0.86), webp: a(900, 473, 'image/webp', 0.8) };
    }, png);
    for (const [ext, datos] of Object.entries(archivos)) {
      const b = Buffer.from(datos, 'base64');
      fs.writeFileSync(path.join(raiz, 'assets', 'img', `${nombre}.${ext}`), b);
      total += b.length;
    }
  }
  console.log(`${nombres.length} imágenes, ${Math.round(total / 1024)} KB en total`);
  await navegador.close();
})().catch((e) => { console.error(e); process.exit(1); });
