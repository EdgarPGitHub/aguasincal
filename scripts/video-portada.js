#!/usr/bin/env node
/*
 * Miniatura de un vídeo a partir de videos/<nombre>/portada.html (dibujo de 1280×720 con el título).
 *
 *   node scripts/video-portada.js videos/descalcificador [videos/otro …]
 *
 * Escribe en assets/videos/: <nombre>.jpg (1280×720, para Google y redes) y <nombre>.webp (960×540, la que carga la web).
 * Lo usa también scripts/video-render.js; si el vídeo no tiene portada.html, la miniatura sale de un fotograma.
 */
'use strict';
const fs = require('fs');
const path = require('path');

/** @param {Buffer|null} fotograma PNG que se usa si no hay portada.html */
async function hacerPortada(navegador, carpeta, fotograma) {
  const nombre = path.basename(carpeta);
  const destino = path.resolve(__dirname, '..', 'assets', 'videos', nombre);
  const pagina = await navegador.newPage({ viewport: { width: 1280, height: 720 }, deviceScaleFactor: 1.5 });
  const errores = [];
  pagina.on('pageerror', (e) => errores.push(e.message));
  const dibujo = path.join(carpeta, 'portada.html');
  let png = fotograma;
  if (fs.existsSync(dibujo)) {
    await pagina.goto('file://' + dibujo);
    await pagina.evaluate(() => document.fonts.ready);
    png = await pagina.screenshot();
  }
  if (errores.length || !png) { throw new Error(errores.join('\n') || `${nombre}: falta portada.html`); }
  await pagina.goto('about:blank');
  const imagenes = await pagina.evaluate(async (b64) => {
    const img = new Image();
    img.src = 'data:image/png;base64,' + b64;
    await img.decode();
    const convertir = (ancho, alto, tipo, calidad) => {
      const c = document.createElement('canvas');
      c.width = ancho; c.height = alto;
      const x = c.getContext('2d');
      x.imageSmoothingQuality = 'high';
      x.drawImage(img, 0, 0, ancho, alto);
      return c.toDataURL(tipo, calidad).split(',')[1];
    };
    return { jpg: convertir(1280, 720, 'image/jpeg', 0.85), webp: convertir(960, 540, 'image/webp', 0.82) };
  }, png.toString('base64'));
  await pagina.close();
  for (const [ext, datos] of Object.entries(imagenes)) {
    fs.writeFileSync(`${destino}.${ext}`, Buffer.from(datos, 'base64'));
    console.log(`${nombre}.${ext}: ${Math.round(fs.statSync(`${destino}.${ext}`).size / 1024)} KB`);
  }
}

module.exports = { hacerPortada };

if (require.main === module) {
  (async () => {
    const { chromium } = require('playwright');
    const navegador = await chromium.launch();
    for (const carpeta of process.argv.slice(2)) { await hacerPortada(navegador, path.resolve(carpeta), null); }
    await navegador.close();
  })().catch((e) => { console.error(e); process.exit(1); });
}
