#!/usr/bin/env node
/*
 * Imagen para la prensa de un estudio: los mapas de sus provincias, con título, leyenda y fuente.
 *
 *   php build/build.php --salida=dist && node scripts/estudio-imagen.js agua-dura-girona-tarragona
 *
 * Lee los mapas de la página ya generada y escribe en assets/img/: <nombre>-prensa.jpg (2400×1260, para descargar),
 * <nombre>.jpg (1200×630, para Google y redes) y <nombre>.webp (900×473). Necesita Playwright.
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const nombre = process.argv[2];
  const raiz = path.resolve(__dirname, '..');
  const html = fs.readFileSync(path.join(raiz, 'dist', 'estudios', nombre, 'index.html'), 'utf8');
  const mapas = [...html.matchAll(/<figure class="mapa">\s*(<svg[\s\S]*?<\/svg>)/g)].map((m) => m[1]);
  const titulos = [...html.matchAll(/<h2>([^<:]+): dónde hay/g)].map((m) => m[1]);
  const pct = [...html.matchAll(/dato__valor">([^<]+)<\/span>/g)].map((m) => m[1]);
  const leyenda = [['#5db3e6', 'Blanda'], ['#1f86c4', 'Moderadamente dura'], ['#0b5a94', 'Dura'], ['#0b2947', 'Muy dura'], ['#d3dbe4', 'Sin datos']];
  const navegador = await chromium.launch();
  const pagina = await navegador.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 2 });
  await pagina.setContent(`<style>*{margin:0;box-sizing:border-box}body{width:1200px;height:630px;padding:26px 40px 20px;background:#fff;color:#0f1f33;font-family:"Segoe UI",Roboto,Arial,sans-serif;display:flex;flex-direction:column}
    h1{font-size:34px;line-height:1.15}.m{flex:1;display:grid;grid-template-columns:1fr 1fr;gap:30px;min-height:0;margin-top:10px}.m>div{display:flex;flex-direction:column;min-height:0}
    h2{font-size:19px;white-space:nowrap;font-weight:400}h2 b{font-weight:800}svg{flex:1;min-height:0;width:100%}.l{display:flex;gap:22px;font-size:17px;margin-top:8px}.l i{display:inline-block;width:14px;height:14px;border-radius:50%;margin-right:7px}
    p{font-size:15px;color:#46566c;margin-top:6px}</style>
    <h1>La dureza del agua del grifo, municipio a municipio</h1>
    <div class="m">${mapas.map((m, i) => `<div><h2><b>${titulos[i]}</b> · ${pct[i]} de la población con agua dura o muy dura</h2>${m}</div>`).join('')}</div>
    <div class="l">${leyenda.map(([c, t]) => `<span><i style="background:${c}"></i>${t}</span>`).join('')}</div>
    <p>Fuente: SINAC (Ministerio de Sanidad), diciembre de 2026. Elaborado por AguaSinCal (aguasincal.es)</p>`);
  const png = (await pagina.screenshot()).toString('base64');
  for (const [sufijo, w, h, tipo, q] of [['-prensa.jpg', 2400, 1260, 'image/jpeg', 0.88], ['.jpg', 1200, 630, 'image/jpeg', 0.86], ['.webp', 900, 473, 'image/webp', 0.85]]) {
    const datos = await pagina.evaluate(async ([b64, an, al, t, c]) => {
      const img = new Image();
      img.src = 'data:image/png;base64,' + b64;
      await img.decode();
      const lienzo = Object.assign(document.createElement('canvas'), { width: an, height: al });
      const x = lienzo.getContext('2d');
      x.imageSmoothingQuality = 'high';
      x.drawImage(img, 0, 0, an, al);
      return lienzo.toDataURL(t, c).split(',')[1];
    }, [png, w, h, tipo, q]);
    const destino = path.join(raiz, 'assets', 'img', nombre + sufijo);
    fs.writeFileSync(destino, Buffer.from(datos, 'base64'));
    console.log(nombre + sufijo, Math.round(fs.statSync(destino).size / 1024) + ' KB');
  }
  await navegador.close();
})().catch((e) => { console.error(e); process.exit(1); });
