# Lo que necesito de ti, paso a paso

Nunca me pases contraseñas, claves ni tokens por el chat. Cada paso indica dónde se guardan.

---

## Paso 1 · Datos del negocio (ahora)

Estos datos no bloquean el desarrollo; sin ellos la web no se puede lanzar. Puedes enviármelos por el chat.

### Tus datos (aviso legal y privacidad)

- [x] Titular, NIF, domicilio y email público (info@aguasincal.es): ya están en `config/site.php`.
- [ ] Teléfono público y WhatsApp de la web: cuando los tengas, se ponen como **variables** (ver Paso 4); no hace falta tocar código. Recomiendo un número solo para la web, con WhatsApp Business.

### Del profesional colaborador

- [ ] Nombre comercial (se muestra al cliente) y razón social (se usa en el texto legal de cesión de datos)
- [ ] Email y WhatsApp donde quiere recibir los leads
- [ ] Marcas que instala y repara, garantía que da, plazo de respuesta y cuántos leads por semana puede atender
- [ ] Nombre y cargo del técnico que revisará las guías (no hace falta foto)
- [ ] ¿Cubre de verdad toda la provincia de Lleida y la de Girona, incluidas las zonas rurales?

### Precios orientativos reales (rangos con IVA)

- [ ] Descalcificador instalado (vivienda pequeña / grande; empresa)
- [ ] Ósmosis: venta y alquiler mensual, doméstica y para hostelería
- [ ] Fuentes y dispensadores: venta y alquiler mensual
- [ ] Mantenimiento anual, cambio de filtros, desplazamiento y avería

### Material

- [ ] Fotos reales de instalaciones y equipos (sin personas está bien). Con permiso del cliente y sin datos de ubicación; las fotos las limpio yo antes de publicarlas.
- [ ] Logos de tus marcas comerciales, qué son y su web

### Acuerdo con el profesional

- [ ] Precio por lead o comisión
- [ ] Qué cuenta como lead válido y plazo para reclamar los inválidos
- [ ] Tiempo máximo de respuesta

Hay un borrador en [acuerdo-profesional.md](acuerdo-profesional.md).

### Entrevista con el técnico

- [ ] 30–45 minutos usando el guion de [entrevista-tecnico.md](entrevista-tecnico.md). Me pasas un audio transcrito o notas y redacto las guías a partir de ahí.

---

## Paso 2 · Ajustes del entorno de Claude (hecho el 12-nov)

- Red: ya están permitidos SINAC, Sanidad, INE, datos.gob.es, CNIG, BOE y aguasincal.es.
- DataForSEO: la credencial se guarda con el formulario seguro que abre Claude (nunca por el chat). Va el **API Login** (tu email) y la **API Password** de https://app.dataforseo.com/api-access, que no es la contraseña con la que entras en la web.

---

## Paso 3 · cPanel de Raiola (5 minutos)

1. **Carpeta del dominio.** Dentro de la carpeta del dominio (`aguasincal.es`) crea `public_html` y, en **Dominios**, pon la «Raíz del documento» de aguasincal.es en `aguasincal.es/public_html`. Solo `public_html` es visible desde internet; la aplicación y los datos irán al lado, fuera de ella.
2. **PHP.** En **Seleccionar versión de PHP** (o MultiPHP), con PHP 8.5 en aguasincal.es, comprueba que están activadas las extensiones `pdo_sqlite`, `sqlite3` y `mbstring`.
3. **Cuenta FTP para publicar.** En **Cuentas FTP → Agregar cuenta FTP**:
   - Inicio de sesión: `deploy` (quedará `deploy@aguasincal.es`).
   - Contraseña: usa el generador y guárdala; va a GitHub.
   - **Directorio: la carpeta del dominio** (`/home/TUUSUARIO/aguasincal.es`). Así la cuenta solo ve esta web, y puede crear `aguasincal-app` y `aguasincal-data` junto a `public_html`.
   - Cuota: ilimitada.
   - **Servidor FTP:** el nombre del servidor de Raiola, del tipo `comXXXX.raiolanetworks.es` (aguasincal.es está en `com1014.raiolanetworks.es`). No uses `ftp.aguasincal.es` ni la IP: el certificado de cifrado solo es válido para `*.raiolanetworks.es`. La comprobación del Paso 4.3 te lo muestra si no lo sabes.
4. **Correo (ya tienes info@).** En **Email Deliverability**, deja SPF y DKIM en verde (botón «Reparar» si sale en rojo).
   En **Cuentas de correo → info@ → Administrar**, «Iniciando sesión» tiene que estar en **Permitir**: la web entra en
   el buzón para enviar, y con «Suspender» no sale ningún email.
5. **Menos spam en info@:**
   - **Dirección predeterminada** (Default Address) → «Descartar con un error al remitente». Si ahora recoge todo lo que llega a direcciones que no existen, aquí entra mucho spam.
   - **Filtros de spam** (Spam Filters):
     - activa «Procesar correo nuevo y marcar como spam»;
     - activa «Mover el spam a una carpeta independiente»;
     - activa «Eliminar automáticamente» con puntuación **8**. Cuando veas que no se pierde nada bueno, baja a 6.
   - Para los leads usa un email que no esté publicado (secreto `LEADS_EMAIL`, por ejemplo tu Gmail), para que no se mezclen con el spam.
   - La web ya no deja info@ a la vista de los robots: se muestra como «info [arroba] aguasincal.es» y se convierte en enlace solo para las personas.

No hace falta SSH ni tarea cron: la web hace sola su copia de seguridad diaria y la limpieza de datos antiguos.

---

## Paso 4 · GitHub (10 minutos)

### 1. Secretos

Abre **https://github.com/EdgarPGitHub/aguasincal/settings/secrets/actions** → botón **New repository secret**. Crea uno por fila (Name = nombre exacto, Secret = valor):

| Name | Secret |
|---|---|
| `FTP_HOST` | `com1014.raiolanetworks.es` (Paso 3.3) |
| `FTP_USUARIO` | `deploy@aguasincal.es` |
| `FTP_CLAVE` | Contraseña de esa cuenta FTP |
| `SMTP_PASS` | Contraseña del buzón `info@aguasincal.es` |
| `LEADS_EMAIL` | Email donde quieres recibir los leads (mejor uno no publicado) |
| `ADMIN_EMAIL` | Tu email para entrar al panel |
| `ADMIN_CLAVE` | Contraseña del panel (mínimo 12 caracteres) |
| `PANEL_RUTA` | Nombre secreto de la carpeta del panel: minúsculas, números y guiones (p. ej. `gestion-7k2m9x`) |

### 2. Variables

En la misma página, pestaña **Variables** → **New repository variable**:

| Name | Value |
|---|---|
| `CARPETA_PUBLICA` | `public_html` (es el valor por defecto; crearla es opcional) |
| `DESPLIEGUE_ACTIVO` | `si` |

### 3. Comprobar antes de publicar

**https://github.com/EdgarPGitHub/aguasincal/actions/workflows/comprobar-servidor.yml** → **Run workflow**. Entra por FTP y revisa los secretos **sin subir ni cambiar nada**. Todo en ✅ → ya se puede publicar.

### 4. Rama principal

**https://github.com/EdgarPGitHub/aguasincal/settings** → «Default branch» → icono de flechas → elige `main` → Update.

### 5. Publicar

**https://github.com/EdgarPGitHub/aguasincal/actions/workflows/deploy.yml** → **Run workflow** → rama `main` → **Run workflow**.

En unos 3 minutos aparece un ✓ verde y la web está en https://aguasincal.es (visible, pero fuera de Google). Si sale una ✗ roja, ábrela: el mensaje dice qué falta. Si no te queda claro, cópiamelo.

### 6. Primer acceso al panel

1. Entra en `https://aguasincal.es/<PANEL_RUTA>/` con `ADMIN_EMAIL` y `ADMIN_CLAVE`.
2. La primera vez te pide la verificación en dos pasos: en Google Authenticator (o similar) añade una cuenta con la clave que ves y escribe el código.
3. En **Empresas**, da de alta a tu profesional (y tus marcas, si quieres que salgan en el directorio). Para que tenga ficha pública: municipio, servicios y «Ficha pública: Publicada».
4. En **Cobertura**, activa las provincias 08, 17, 25, 43 y 29 para sus servicios.
5. Las altas que hagan otras empresas desde la web te llegan por email con dos botones: **Publicar** o **Descartar**. Para destacar una ficha (sale la primera y muestra teléfono y web), pon la fecha en «Destacada hasta»: al pasar la fecha deja de estar destacada sola.

### Más adelante

- **Teléfono / WhatsApp:** crea las variables `TELEFONO` y `WHATSAPP` (p. ej. `600 12 34 56`) y vuelve a pulsar **Run workflow**. Los botones solo aparecen en las páginas de zonas con profesional.
- **Lanzamiento:** variable `INDEXAR` = `si` y **Run workflow**.
- Si GitHub dice que el certificado del servidor FTP no es válido, revisa que `FTP_HOST` sea `com1014.raiolanetworks.es`.
- **Publicación automática:** con la variable `DESPLIEGUE_ACTIVO` = `si`, la web se vuelve a publicar sola cada vez que cambia `main`, y cada lunes con los datos del agua actualizados.

### Lo que funciona solo

- **Datos del agua:** cada lunes, GitHub actualiza desde el SINAC los municipios con datos más antiguos (Actions → «Datos del agua (SINAC)»). Si el SINAC falla, GitHub te avisa por email y la web sigue con los datos anteriores.
- **Copias de seguridad, limpieza de datos antiguos y caducidad de las fichas destacadas:** las hace la propia web, sin cron.

---

## Paso 5 · Lanzamiento

1. Revisas la vista previa en aguasincal.es y das el visto bueno.
2. **Antes, obligatorio:** los secretos `SMTP_PASS`, `PANEL_RUTA`, `ADMIN_EMAIL` y `ADMIN_CLAVE` (paso 3). Sin ellos las
   solicitudes de presupuesto no llegan a nadie, así que el despliegue se niega a lanzar con `INDEXAR=si`.
   Haz una solicitud de prueba y comprueba que te llega el email y que la ves en el panel.
3. Cambias la variable `INDEXAR` a `si` y vuelves a publicar (Actions → Despliegue → Run workflow). El propio
   despliegue comprueba que ya no hay noindex y que robots.txt enlaza el sitemap.
4. **Search Console:**
   - Añade la propiedad de dominio `aguasincal.es` y verifícala con el registro TXT en el editor de zona DNS de Raiola.
   - Envía `https://aguasincal.es/sitemap.xml`.
5. **Acceso de lectura para mí (recomendado), para analizar consultas y páginas:**
   - Crea en Google Cloud una cuenta de servicio con la API de Search Console activada.
   - Añade su email como usuario de la propiedad.
   - Guarda su clave JSON como variable de entorno `GSC_SA_JSON` en los ajustes del entorno de Claude.

   Te guío cuando lleguemos.
6. **Bing Webmaster Tools:** importa el sitio desde Search Console (2 minutos).
