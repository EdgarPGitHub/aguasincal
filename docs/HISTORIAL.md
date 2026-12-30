# Historial y decisiones (sesión en la nube, oct–nov 2026)

Resumen de lo hablado que no está en el código ni en [PLAN.md](PLAN.md) / [PASOS.md](PASOS.md), para retomar el trabajo
en local sin la conversación original. Lo más reciente manda sobre lo anterior.

## Cómo quiere trabajar Edgar

- **Simplicidad, fiabilidad y seguridad por encima de todo.** «Es mejor algo sencillo que funcione que algo demasiado
  complejo que, al fallar, dejemos de atender». Cuanto menos tenga que estar encima, mejor: que todo funcione solo.
- Prioridades: SEO, experiencia de usuario, utilidad. Diseño sobrio que **no parezca hecho con IA**; Claude se centra en
  funcionalidad y utilidad.
- Las preguntas, al principio o al final de cada bloque de trabajo, no en medio.
- **Nunca contraseñas, claves ni tokens por el chat**: van a los Secrets de GitHub o a los ajustes del entorno.
- Trabajo en local: `C:\Users\Dager\Documents\GitHub\aguasincal` (clonado con GitHub Desktop, Windows).
- Rama de trabajo de la sesión en la nube: `claude/bold-turing-l5nm4x` (igual que `main`). En local se puede trabajar
  directamente en `main`.

## Estado a 24-nov-2026

- **Lanzada el 24-nov-2026:** web indexable (`INDEXAR=si`) y publicación automática al cambiar `main`
  (`DESPLIEGUE_ACTIVO=si`). Los cuatro secretos del panel y del correo están creados; el panel funciona con 2FA y las
  solicitudes de presupuesto llegan a info@aguasincal.es.
- **Search Console** (cuenta de Edgar): propiedad `https://aguasincal.es/` verificada con archivo HTML (`config/site.php`
  → `verificacion_google`, no quitarlo) y sitemap enviado: «Correcto», 1.395 páginas descubiertas el 24-nov.
- **IndexNow** (desde el 30-nov): cada despliegue avisa a Bing, Yandex y demás buscadores que lo usan de las páginas
  del sitemap que han cambiado (`scripts/indexnow.php`, paso final de `deploy.yml`; solo con `INDEXAR=si` y sin parar
  el despliegue si falla). La clave está en `config/site.php` (`indexnow_clave`) y se publica en `/<clave>.txt`.
  Google no usa IndexNow: allí la indexación se pide a mano en Search Console (la lleva otra conversación de Edgar).
- **Bing Webmaster Tools** (cuenta de Google de Edgar, la misma de sus otras webs): el sitio ya estaba
  verificado; sitemap enviado el 17-dic. Allí se ven los avisos de IndexNow (797 páginas el 14-dic).
- **Dependencias:** Dependabot abre cada semana una PR contra `claude/bold-turing-l5nm4x` con las versiones que llevan al menos
  5 días publicadas. `seguridad.yml` pasa `composer audit` cada día: si falla, GitHub avisa por email; el primer paso es lo que
  está en el servidor (urgente) y el segundo, lo que solo se usa para probar y generar. El 30-dic: fuera la librería de QR
  (el panel enseña la clave y un enlace para el móvil); en el servidor quedan PHPMailer, Twig (con tres auxiliares) y TwoFactorAuth.
  PHPMailer 7.5.3, CommonMark 2.12.2 y nette/utils 4.1.7. La acción setup-php va fijada a una versión exacta. El 17-dic: acciones de GitHub a checkout v7, upload-artifact v7 y download-artifact v8;
  PHPMailer 7.5.0 (avisos de seguridad en versiones < 7.4.0) y CommonMark 2.10.10. Tras fusionar, subir también a `main`.
- **Revisión del 30-dic (seguridad, errores, fiabilidad y velocidad):** los correos de una solicitud salen después de contestar al
  navegador y, si falla el servidor de correo, se reintentan cada 10 minutos durante 3 días (`Entregas`, columna `leads.avisado`);
  la misma solicitud enviada dos veces en una hora se guarda una; máximo 3 confirmaciones al día al mismo email; nombre sin enlaces;
  intentos del código del panel también por usuario; tareas diarias independientes y un correo al titular si hay errores nuevos en
  `logs/php-error.log`; cambios de la base de datos protegidos frente a visitas simultáneas y subidos antes que el código.
- **Ataques probados el 30-dic contra la web real** (inyecciones, archivos internos, enlaces falsificados, robots): ninguno funciona.
  Añadido: cada formulario sirve una vez, mensajes sin enlaces y freno si llegan más de 20 solicitudes en una hora (`Entregas`).
- **Estudio para la prensa (30-dic):** `/estudios/agua-dura-girona-tarragona/`, con los datos fijados en `data/estudios/` para que
  las cifras citadas no cambien. Para otra provincia: `scripts/estudio.php`, una página en `content/paginas/` (clave «estudio») y
  `scripts/estudio-imagen.js`. Las notas de prensa y los medios están solo en local (`var/prensa/`); cada envío lo aprueba Edgar.
  Al prepararlo se corrigió la dureza de 10 municipios (análisis más nuevos que no se usaban, o cálculos sin magnesio).
- Batería de pruebas del 24-nov: sin fallos críticos ni importantes; corregidos los menores (redirecciones en un salto,
  405, sin X-Powered-By, robots, títulos). Pendientes menores: og:image, HSTS con includeSubDomains (revisar antes
  que todos los subdominios del hosting van por HTTPS), registro CAA en el DNS y token del formulario de un solo uso.
- 1.429 municipios con datos del SINAC (1.299 páginas de municipio indexables), 62 empresas en el directorio
  (`data/empresas.csv`), 10 guías, 6 servicios, 2 vídeos. Los datos del SINAC se actualizan y publican solos cada lunes.
- **Reclamar una ficha:** con un correo del dominio exacto de la web de la ficha se hace sola (llega el enlace y la ficha
  cambia al confirmarlo desde ese buzón, no antes). Con otro correo, si la ficha ya está confirmada o si su «web» es un
  perfil en Facebook o similar, la revisa Edgar por email.
- **Despliegue incremental:** solo se suben los archivos que cambian (huellas en `aguasincal-data/subida-*.sha1`): ~1–2 min
  en vez de ~12. Con más de 400 cambios, o con «Subir toda la web» al lanzarlo a mano, se sube todo. Cambiar el CSS o el JS
  toca todas las páginas; una imagen, no (cada una lleva su versión, desde el 24-dic). Cada archivo se sube con otro nombre y
  se cambia de golpe: el 24-dic, tras una subida, el panel respondió 200 en vez de 303 hasta la siguiente (lo más probable,
  un archivo PHP leído a medias; sin confirmar).
- Hosting Raiola: `FTP_HOST = com1014.raiolanetworks.es` (el nombre del certificado; `ftp.aguasincal.es` no vale).
  DNS en Raiola. Correo del dominio bien configurado (MX, SPF, DKIM y DMARC con `p=quarantine`). «Comprobar servidor»
  envía además un email de prueba por SMTP y muestra los últimos errores de correo de la web.
- **Ojo con el buzón info@:** en cPanel → Cuentas de correo → Administrar, «Iniciando sesión» debe estar en **Permitir**.
  Con «Suspender» la web no puede enviar («Login denied» / «Could not authenticate»). Pasó el 24-nov.
- **Trabajo en local (Windows):** Claude maneja GitHub con `gh` (portátil, en `%LOCALAPPDATA%\aguasincal-herramientas`,
  autorizado una vez); Edgar no entra en GitHub. Los secretos los escribe él: `gh secret set NOMBRE --body (Get-Clipboard).Trim()`
  en la terminal, con el valor copiado.

## Pendiente, en este orden

1. ~~Las 4 destacadas propias~~ Hecho el 24-dic: publicadas, destacadas y verificadas; SAT, de suplente en `08,17,25,43`.
2. ~~Cobertura y solicitudes de prueba~~ Hecho el 24-dic: hay empresa asignada en 08, 17, 25, 43 y 29 para todos los servicios menos comunidades. Envío automático a sus buzones (campos en la ficha del panel), con copia oculta a leads@aguasincal.es. Desde el 30-dic, al responder escriben directamente al cliente (si no dejó email, a leads@). El email y explicar qué necesita (mínimo 3 palabras) son obligatorios desde ese día, también al dar de alta una solicitud a mano en el panel. Panel → Facturación: leads enviados por mes y empresa, confirmar o anular, total sin IVA y descarga para Excel.
3. ~~Vídeos~~ Hechos el 25-dic los dos, con escenas 3D y la voz nueva. Publicados.
   Sección de ósmosis de flujo directo (`docs/plan-flujo-directo.md`): hecha el 25-dic con página, guía, esquema y vídeo de 41 s.
   Falta pedir la indexación y mirar los resultados a las ocho semanas.
4. Avisar por correo (sin llamadas) a las empresas del directorio y pedirles que confirmen el suyo para recibir solicitudes:
   borrador en `plantilla-email-empresas.md`. Hecho el 24-dic: el visitante elige si la empresa no ha confirmado
   (`Presupuesto::resolver`, `Esperas`), apartado del directorio en privacidad y, al confirmar, formulario corto para completar la ficha. Plan completo, solo en local: `var/plan-empresas.html`.
5. Guías nuevas según [ideas-webs-referencia.md](ideas-webs-referencia.md) y el estudio de keywords. Hecha el 24-dic: «descalcificador sin sal o magnético» (sin nombrar marcas; OCU, WateReuse y Waterloo) y «jarra con filtro, filtro de grifo u ósmosis» (OCU, CDC y EPA). También «sal para descalcificador» (880 búsquedas/mes; precios de 4 tiendas vistos en dic-2026: revisarlos cada año).
6. ~~Mapas de dureza~~ Hecho el 24-dic: `/mapa-dureza-agua/` (SVG descargable, reparto de población y provincias más duras y más blandas) y un mapa en cada provincia con 5 municipios o más. Se rehacen solos en cada publicación (`build/src/Mapa.php`). 13 municipios muy pequeños no salen: el IGN simplificado no trae sus límites y no tienen coordenadas en `data/municipios.csv`. Quedan los esquemas para las guías.
7. Precio y alcance de la ficha destacada (sin decidir; propuesta abajo).

## Decisiones tomadas

- **Vista previa:** publicar sin contraseña pero con noindex hasta que lleguen los leads.
- **Autoría:** «Equipo AguaSinCal» (sin técnico con nombre de momento).
- **Noticias automáticas:** aplazadas.
- **Enfoque de guías y artículos (24-dic, Edgar):** la web informa y el servicio lo dan las empresas. Los textos son realistas,
  con fuentes e inconvenientes, pero explican bien en qué ganan el descalcificador y la ósmosis, salvo que otra solución
  sea claramente mejor. Toda guía lleva las dos salidas, pedir presupuesto y ver empresas cercanas: caja a mitad de texto
  (`components/accesos.twig`, sale sola), formulario final con enlace al directorio y barra fija en el móvil.
- **Directorio:**
  - Cuatro tipos de ficha con el mismo recorrido y alta: automática (añadida por nosotros), creada por la empresa,
    patrocinada (destacada) y las propias de Edgar (también se da de alta como profesional).
  - Coordenadas por municipio; al buscar una población salen las de ese municipio y luego las cercanas por distancia.
  - Fichas automáticas: **algunas empresas intermedias** (no las mejores) en las poblaciones importantes; el resto de
    poblaciones, vacías salvo los profesionales propios. Se les avisará por correo (ver punto 4 de lo pendiente).
  - **Destacadas (propuesta, sin cerrar):** aparecen arriba dentro de su radio de servicio; precio mensual fijo, cobro
    manual y caducidad por fecha (`destacada_hasta`), que ya funciona.
  - **Primeras destacadas (17-dic):** las webs de captación de Edgar, cuyos trabajos atienden empresas con las que
    tiene acuerdo: descalcificadoresprom.es (Martorell y alrededores), descalcificadoresterrassa.es (Terrassa),
    descalcificadoresviladecans.es (Viladecans) y satdescalcificadores.es (resto de Cataluña y huecos).
  - **Respaldo por provincias:** en el panel, «Provincias donde es suplente» (p. ej. `08,17,25,43`). Una destacada
    con provincias sale en todos sus municipios: destacada donde no llega otra y, en los demás, como una más de la lista
    (24-dic); no cuenta para indexar la página del municipio. En cada municipio se destacan **2 como máximo**, las más
    cercanas (`Directorio::MAX_DESTACADAS`); las demás salen por distancia, sin la etiqueta pero con teléfono, web y reseñas (`contacto`). El email de cada lead indica la destacada de la zona del cliente.
  - **Transparencia discreta:** «Quiénes somos» y las condiciones del directorio dicen, en una frase, que algunas
    destacadas son servicios del propio equipo atendidos por instaladores de cada zona. Etiqueta «Destacada», nunca
    «Recomendada».
  - **Pasos del alta (23-dic):** 1 datos, 2 confirmar email, 3 revisión y publicación, visibles en el alta y al abrir
    el enlace. El email se confirma con el botón «Confirmar mi email» o guardando la ficha; abrir el enlace no basta
    (los antivirus abren enlaces solos).
  - **Revisión de fichas (23-dic):** siempre a mano, también si el email es del dominio de la web: eso prueba que
    controlan el dominio, no que sean una empresa del sector. La página del enlace enseña todos los datos y señales
    automáticas (`app/src/Revision.php`): dominio, spam, enlaces, duplicados. También salen en el email y en el panel. En el panel,
    «Revisar y publicar» lo hace en una pantalla, con destacar, radio y web propia.
- **Listados por servicio y ciudad (24-dic):** Edgar quiere salir en «empresas de [servicio] en [población]». Decidido tras estudiarlo:
  no crear una página por cada servicio y municipio (unas 1.500 casi iguales: Google lo penaliza), sino:
  1. **Páginas de municipio:** título según lo que ofrecen sus empresas («Empresas de descalcificadores y ósmosis en X») y empresas
     agrupadas por servicio, cada una en un solo grupo (`Directorio::agrupar`). El sitemap añade a las sedes los municipios de 50.000
     habitantes o más y los que Google ya muestra (`config/listados.php`), siempre con 3 empresas o más.
  2. **Piloto de ósmosis:** `/empresas/barcelona/{ciudad}/osmosis-inversa/` en Barcelona, L'Hospitalet, Terrassa, Sabadell y Badalona.
     Mínimo 5 empresas; si no llega, redirige a la general. Lo propio de cada una es el agua para beber (`datos/agua-beber.json`, del SINAC),
     y dice también cuándo basta un filtro. En esas ciudades la general da solo los nombres de las de ósmosis, para no repetir la lista.
  - **Medir hacia el 18-feb-2027 antes de ampliar.** Punto de partida en Search Console (25-nov a 22-dic): `/empresas/` 1 clic, 2.620
    apariciones, posición media 62,4. «osmosis inversa hospitalet» 33 apariciones, posición 22; «empresa osmosis inversa barcelona» 8, posición 22;
    «osmosis sabadell» 7, posición 39. Los presupuestos pedidos desde esas páginas guardan su ruta como página de origen.
  - **Mantenimiento, aún no:** faltan empresas que confirmen que lo ofrecen.
  - **Buscador de empresas en toda la web (30-dic):** portada (antes buscaba la dureza), menú, botón fijo en ordenador y barra en móvil, que abren una
    ventana (`components/buscador-empresas.twig`); nunca se abre sola, porque Google penaliza las ventanas que tapan la página. Sugiere
    nombres parecidos si se escribe mal o en castellano (`Municipios::parecidos`). Panel → Clics cuenta cuántas veces se abre («buscador»).
  - **Páginas de población (30-dic):** añaden qué conviene con el agua de allí y poblaciones cercanas. Se indexan con 3 empresas o más y algo propio: sede
    allí, búsquedas reales o, desde 10.000 habitantes, datos del agua. **No crear más combinaciones de servicio y población** hasta medir.
  - **Lo que se busca (30-dic, Google Ads de noviembre, sugerencias de Google y Search Console):** sobre todo «osmosis + ciudad»: Barcelona 480 al mes, Terrassa 210,
    Girona 90, Reus 40, Málaga 30, Mataró 20, Tarragona 20. «Descalcificadores + ciudad»: Terrassa 30, Barcelona 20. En pueblos, casi nada medible.
    Search Console, `/empresas/` del 1 al 28-dic: 2 clics, 2.990 apariciones, posición 60,5. Mejores: «empresa osmosis mataró» 6,6,
    «empresa osmosis el prat» 12,8, «descalcificador sabadell» 20,8, «osmosis inversa hospitalet» 20,7.
    **Faltaban empresas** en Girona y Tarragona: añadidas 16 (Google Maps y la web de cada una). Descartadas: cerradas, sin web que funcione, nota
    por debajo de 4, fontanerías y duplicadas. Siguen flojas Palafrugell, Palamós, Figueres, Olot, Vic, Tortosa, Lleida y Vilanova.
  - **Ósmosis en Girona, Reus y Tarragona:** añadidas al piloto porque tienen búsquedas medidas. La de Girona no se abre hasta tener 5 empresas de
    ósmosis (hay 4). Ojo: «osmosis girona» es también el nombre de una empresa.
- **Imágenes para compartir y para Google (23-dic):** todas las páginas llevan `og:image` (antes, 4 de 1.379). Son escenas 3D
  propias, con los equipos en uso (Edgar descartó los iconos planos, los cortes y la cal en costra): `ilustraciones/web.py` (Blender,
  `pip install bpy`) y `node scripts/ilustraciones.js`; reparto y textos alternativos en `app/src/Imagenes.php`. Los municipios usan
  el mismo grifo con más o menos cal según su dureza. Sin texto y con lo importante en el centro, porque Google recorta en
  cuadrado. Guías y servicios sin vídeo la enseñan en la página. Una guía nueva necesita su escena, con el último tramo de su URL.
- **Miniaturas de vídeo (23-dic):** `videos/<nombre>/portada.html` + `node scripts/video-portada.js videos/<nombre>` generan la
  JPG (Google y redes) y la WebP de unos 30 KB que carga la web (antes, un fotograma de 146 KB). El vídeo no se descarga hasta
  pulsar; la etiqueta `<video>` se mantiene en el HTML para que Google la vea. Las páginas de /videos/ llevan datos de vídeo en
  `sitemap-guias.xml`.
- **Reseñas de Google (23-dic):** las destacadas muestran un botón «Reseñas en Google» con el enlace al perfil (campo
  `google_url`). La nota no se copia ni se guarda: las condiciones de Google Maps no lo permiten. Enseñar las estrellas
  exigiría pedirlas a su API en cada visita (clave, tarjeta; 1.000 consultas gratis al mes y luego unos 20 $ por 1.000).
- **Plantillas en el servidor (23-dic):** la copia compilada de Twig depende del contenido (`Vista::cargador`). Antes solo del
  nombre: las plantillas PHP cambiadas no se veían hasta que cambiaba la versión de Twig.
- **Correo:** un solo buzón, info@aguasincal.es, para todo (envío de la web y contacto). Sin envíos masivos: escribir (solo si lo han pedido) a
  empresas en tandas pequeñas y personalizadas (10–20 al día). Si algún día se escribe a cientos, usar otra dirección.
- **Menú móvil:** pantalla completa sin scroll de página, opciones arriba, botón de presupuesto abajo, icono X y texto
  «Cerrar» (como webcamscostarica.com). Hecho.

## Vídeos

- Proceso en el README («Vídeos explicativos»): `scripts/video-voz.py` (voz y tiempos) y `scripts/video-render.js`
  (fotogramas con Playwright → MP4 con ffmpeg, portada, subtítulos y `video.json`). Todo gratis y en local.
- **Formato SEO:** MP4 H.264 + AAC alojado en el propio dominio, página propia por vídeo (Google solo muestra miniatura
  de vídeo cuando el vídeo es lo principal de la página), datos VideoObject, portada, subtítulos y transcripción.
  También se incrusta en la página del servicio (`video: <nombre>` en el front matter). YouTube, opcional más adelante.
- **Imágenes:** para dibujos, esquemas y la imagen al compartir, formato raster (WebP en página, JPG para og:image);
  SVG solo para iconos y logo.
- **Escenas 3D en los vídeos y esquemas (24-dic):** los dos vídeos pasan del dibujo plano a las mismas escenas 3D de la web
  (`ilustraciones/video.py`), con rótulos encima; el esquema queda solo para lo que no se ve (membrana, resina). Se corrigieron
  los rótulos (salían como óvalos) y las escenas que se pisaban al cambiar. Nuevos esquemas con partes numeradas en siete
  páginas (README, «Esquemas con partes numeradas»), que resaltan en cada avería la pieza que falla.
- **Grifo de ósmosis (25-dic, pedido por Edgar):** va siempre junto a la pica, con el caño sobre el seno, para que el agua caiga
  al desagüe. Está en `ilustraciones/casa.py` (`GOX`, `GOY`), que comparten el vídeo, el esquema y cuatro imágenes de la web.
  El vídeo de la ósmosis nombra también los equipos de flujo directo, que tienen su propio vídeo (`videos/osmosis-flujo-directo/`).
- **Voz actual (desde el 29-nov):** VoiceStudio (app de escritorio local, gratis) con el motor **VoxCPM2** (Apache-2.0,
  uso comercial; se cita en la página). Perfil «Narrador AguaSinCal (5 Madrid)»: clon de una muestra aprobada por Edgar
  (`var/videos/voces/narrador-5-espana-es.wav`, no está en git). En el guion: `"motor": "voicestudio"`, `"voz"` (id del
  perfil), `"velocidad": 0.92`, `"pausa_frases": 0.7`. En CPU tarda ~2 min por frase. Pide unos 14 GB de memoria: el 24-dic, con
  otros programas abiertos, llenó el disco C durante unos minutos; ahora el script lo comprueba antes de empezar.
  - **Versión ligera (25-dic):** el mismo modelo a 8 bits con audio.cpp, 4 GB. Tres frases comparadas con las aprobadas: misma
    voz (parecido 0,88-0,89; entre las aprobadas, 0,79-0,87), mismo ritmo y volumen.
  - **Siempre un perfil clonado.** Un perfil «diseñado» (creado con una descripción) inventa una voz distinta en cada
    frase: el primer montaje salió con cinco voces. Y sin `"instruccion"`: el clon copia tono y acento de la muestra;
    con instrucciones sale más teatral.
  - **Acento:** las voces de VoxCPM2 tienen un deje sutil sudamericano. La muestra elegida se generó pidiendo «locutor
    nativo de Madrid, acento castellano peninsular…» y el clon conserva ese acento.
  - Edgar quiere voz masculina joven, tranquila pero con energía, sin euforia; y vídeos con frases cortas, sin prisa.
  - **Voz serena (25-dic, pedido por Edgar):** la voz sonaba demasiado expresiva, sobre todo al decir el dominio. La voz copia el
    tono de la muestra, y la original es animada. Desde el vídeo de flujo directo se usa `var/videos/voces/narrador-5-sereno.wav`:
    la misma voz, hecha con tres frases tranquilas de los vídeos. `video-voz.py` mide cuánto sube y baja el tono en cada frase y
    repite las que pasan de 14 semitonos. Aprobada por Edgar; el 30-dic se rehicieron con ella los otros dos vídeos. El programa baja además las frases que suenan más fuertes que el resto.
  - **No usar** OmniVoice (motor por defecto de VoiceStudio): licencia CC-BY-NC, no comercial. No aceptar licencias de
    modelos sin preguntar a Edgar. Su voz clonada (perfiles «Edgar…») existe, pero no la quiere para narrar.
  - Antes: Piper, voz `es_ES-sharvard-medium` (ajustes «D», CC BY 3.0), descartada por poco natural; también Kokoro y
    Qwen3-TTS. Desde el 25-dic ningún vídeo la usa.
- **Reglas para escribir el guion** (aprendidas con las pruebas de Edgar):
  - Nada de preguntas de sí o no: la entonación de pregunta sale plana, y forzarla suena robótico. Valen «¿Y cómo…?»,
    «¿Cuánto…?»; mejor aún, «Te explicamos cómo funciona…».
  - Frases cortas (una idea por frase). El número de frases de cada escena está atado a la animación de
    `escenas.html`: al cambiar el texto, mantenerlo o ajustar la escena.
  - Coma tras conectores («Por eso, …», «Y así, …»).
  - No dejar trozos cortos sueltos tras una coma o pausa («… | de vez en cuando» suena a frase nueva).
  - Evitar expresiones que suenan raras: «de vez en cuando» → «cada cierto tiempo»; «a la entrada de la casa» →
    «justo donde entra el agua en casa».
  - El dominio se pronuncia «aguasincal punto es», dentro de la frase y **sin coma delante** («… de tu zona en aguasincal punto
    es»): con coma, la voz lo separa y lo remarca.
  - El script ya corrige la «ü» (desagüe) y quita el acento al artículo «un».
- Vídeo del descalcificador: 1:15, publicado en `/videos/como-funciona-un-descalcificador/` y en `/descalcificadores/`.
- Vídeo de la ósmosis inversa: 1:00, voz nueva, publicado el 29-nov en `/videos/como-funciona-la-osmosis-inversa/` y en
  `/osmosis-inversa/`.

## Keywords (DataForSEO, nov-2026)

Datos en `docs/keywords/` (volumen de 836 semillas e ideas relevantes). Destacan: «descalcificador» 8.100/mes,
«ósmosis inversa» 8.100, «descalcificador sin sal» 1.000, «sal descalcificador» 880, «dureza del agua» 720,
«osmosis inversa precio» 590, «cambiar filtros osmosis» 480, «como funciona un descalcificador» 170.
Oportunidades sin página: «dispensador de agua» 12.100, «filtro de agua para grifo» 6.600, «fuente de agua filtrada y
fría» 4.400, «descalcificador magnético» 140, «filtro antical termo» 90, «cambio resina descalcificador» 70.

DataForSEO: saldo ~47 $ el 13-nov. En la nube la credencial la ponía el entorno; **en local hay que definir**
`DATAFORSEO_LOGIN` y `DATAFORSEO_PASSWORD` (la «API password» de app.dataforseo.com/api-access, no la de la web).

## Empresas para el directorio

- `php scripts/dataforseo.php empresas 50000` sacó 109 candidatas en 40 ciudades de 50.000+ habitantes de las
  provincias prioritarias (sin las 2 primeras de cada ciudad, nota ≥ 4). Se descartaron 29 (piscinas, fosas sépticas,
  plagas, fontanerías, duplicadas): quedan 80.
- Archivos **solo en local**, en `var/` (no se suben porque el repositorio es público): `empresas-candidatas.csv`
  (todas), `empresas-filtradas.csv` (las 80) y `empresas-propuesta.csv` (las 80 en el formato de `data/empresas.csv`).
- **Servicios revisados el 24-dic** en la web de cada una: 36 fichas ampliadas. Cambiar `data/empresas.csv` corrige las fichas que
  nadie ha tocado; las editadas por la empresa o en el panel no se pisan.
- Para cargarlas: revisar la propuesta, copiar las elegidas a `data/empresas.csv` y publicar (se importan solas, sin
  pisar los cambios que haga luego cada empresa). Sin descripción la ficha sale en los listados pero no se indexa.
- Ojo: hay webs distintas de una misma empresa: detectar duplicados por teléfono o razón social.

## Lecciones técnicas

- SINAC: hace falta sesión (cookies) para ver el detalle; redes grandes tardan hasta 5 min (timeout 420 s); algunas
  empresas publican la dureza en °fH etiquetada como mg/L (se detecta comparando con calcio y magnesio). Solo se usan
  muestras de los últimos 5 años; las páginas de municipio, solo con muestras de los últimos 24 meses y 1.000+ habitantes.
- El despliegue sube la web entera por FTP (~10 min). Durante la subida alguna página puede cargar un momento sin
  CSS/JS. Mejora posible: subir solo lo que cambia.
- Títulos de municipio: máximo 65 caracteres; con nombres bilingües largos se usa la forma castellana.
- Provincias con menos de 5 municipios con datos quedan en noindex (enlazarlas no perjudica).
