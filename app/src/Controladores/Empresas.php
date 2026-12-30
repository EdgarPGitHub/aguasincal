<?php
declare(strict_types=1);

namespace AguaSinCal\Controladores;

use AguaSinCal\App;
use AguaSinCal\Directorio;
use AguaSinCal\Http;

/**
 * Directorio público de empresas (páginas PHP; el resto de la web es estática).
 *
 *  /empresas/                      índice + buscador por municipio
 *  /empresas/{provincia}/{municipio}/  empresas que trabajan en ese municipio, por cercanía
 *  /empresas/{provincia}/{municipio}/{servicio}/  las de un servicio (piloto: solo las de config/listados.php)
 *  /empresa/{slug}/                ficha de una empresa
 *  /empresas/alta/                 alta gratuita (queda pendiente de revisión)
 *  /empresas/acceso/               pedir el enlace para editar la ficha (o reclamar una ficha)
 *  /empresas/editar/?t=…           editar la ficha con el enlace recibido por email
 *  /sitemap-empresas.xml           fichas y municipios indexables
 */
final class Empresas
{
    /** Habitantes desde los que bastan los datos del agua para ofrecer a Google el listado de un municipio. */
    private const HABITANTES_INDEXABLE = 10000;

    public const MAX_ALTAS_IP_DIA = 3;
    private const MAX_ENVIOS_HORA = 30;
    public const CADUCIDAD_ENLACE_EDICION = 3 * 86400;
    private const CAMPO_TRAMPA = 'sitio_web_2';

    private Directorio $directorio;
    private ?array $durezas = null;

    public function __construct(private readonly App $app)
    {
        $this->directorio = $app->directorio();
    }

    public function manejar(): string
    {
        Http::cabeceras();
        $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $partes = array_values(array_filter(explode('/', $ruta), fn ($p) => $p !== ''));

        if ($ruta === '/sitemap-empresas.xml') {
            return $this->sitemap();
        }
        // Una sola URL por página: sin barra final → con barra (301), conservando los parámetros.
        if ($partes && !str_ends_with($ruta, '/') && preg_match('#^/[a-z0-9/-]+$#', $ruta)) {
            $query = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
            Http::redirigir($ruta . '/' . ($query !== '' ? '?' . $query : ''), 301);
        }
        if (($partes[0] ?? '') === 'empresa' && count($partes) === 2) {
            return $this->ficha($partes[1]);
        }
        if (($partes[0] ?? '') !== 'empresas') {
            return $this->noEncontrada();
        }
        return match (true) {
            count($partes) === 1 => $this->indice(),
            $partes[1] === 'alta' => $this->alta(),
            $partes[1] === 'acceso' => $this->acceso(),
            $partes[1] === 'editar' => $this->editar(),
            count($partes) === 3 => $this->municipio($partes[1], $partes[2]),
            count($partes) === 4 => $this->servicioEnMunicipio($partes[1], $partes[2], $partes[3]),
            default => $this->noEncontrada(),
        };
    }

    // ---------------------------------------------------------------------------------------------- páginas

    private function indice(): string
    {
        $q = self::texto($_GET, 'q');
        $servicio = self::texto($_GET, 'servicio');
        $servicio = isset($this->app->servicios()[$servicio]) ? $servicio : '';
        $filtro = $servicio !== '' ? '?servicio=' . $servicio : '';
        $resultados = [];
        $parecidos = false;
        if ($q !== '') {
            $resultados = $this->app->municipios()->buscar($q, null, 12);
            if ($resultados === []) {
                $resultados = $this->app->municipios()->parecidos($q);
                $parecidos = $resultados !== [];
            }
            // Solo se salta la lista si no hay duda (hay municipios con el mismo nombre en provincias distintas).
            $exactos = array_values(array_filter($resultados, fn ($m) => \AguaSinCal\Municipios::normalizar($m['nombre']) === \AguaSinCal\Municipios::normalizar($q)));
            if (!$parecidos && (count($resultados) === 1 || count($exactos) === 1)) {
                Http::redirigir($this->rutaMunicipio(count($resultados) === 1 ? $resultados[0] : $exactos[0]) . $filtro);
            }
        }
        return $this->render('pages/empresas.twig', [
            'pagina' => $this->pagina('Empresas de tratamiento de agua', '/empresas/', 'Directorio de empresas de descalcificadores, ósmosis inversa, filtros y fuentes de agua. Busca las que trabajan en tu municipio y pide presupuesto.', $q === '' && $servicio === '', [['nombre' => 'Empresas', 'ruta' => '/empresas/']]),
            'q' => $q,
            'parecidos' => $parecidos,
            'servicio' => $servicio,
            'resultados' => array_map(fn ($m) => $m + ['ruta' => $this->rutaMunicipio($m) . $filtro], $resultados),
            'bases' => array_map(fn ($lista) => array_map(fn ($b) => $b + ['ruta' => $this->rutaMunicipio($b['m']) . $filtro], $lista), $this->directorio->bases()),
            'provincias' => $this->app->provincias()->todas(),
        ]);
    }

    private function municipio(string $provSlug, string $muniSlug): string
    {
        $codigo = $this->app->provincias()->porSlug($provSlug);
        $m = $codigo !== null ? $this->app->municipios()->porSlug($codigo, $muniSlug) : null;
        if ($m === null) {
            return $this->noEncontrada();
        }
        $servicio = self::texto($_GET, 'servicio');
        $servicio = isset($this->app->servicios()[$servicio]) ? $servicio : null;
        $ruta = $this->rutaMunicipio($m);
        $todas = $this->directorio->para($m, $this->hoy());
        $rutas = $this->rutasServicio($m, $todas);
        if ($servicio !== null && isset($rutas[$servicio])) {
            Http::redirigir($rutas[$servicio], 301);
        }
        $empresas = $servicio === null ? $todas : $this->directorio->para($m, $this->hoy(), $servicio);
        if ($empresas === [] && $todas !== []) {
            Http::redirigir($ruta); // nadie de aquí tiene apuntado ese servicio: mejor todas que una página vacía
        }
        $prov = $this->app->provincias()->nombre($m['provincia']);
        $dureza = $this->durezaPublicada($m);
        $indexable = $servicio === null && $this->indexable($m, $empresas, $dureza !== null);
        $migas = [['nombre' => 'Empresas', 'ruta' => '/empresas/'], ['nombre' => $m['nombre'], 'ruta' => $ruta]];
        $pagina = $this->pagina(
            sprintf('Empresas de %s en %s', $servicio !== null ? mb_strtolower($this->app->servicios()[$servicio]['nombre']) : self::queOfrecen($todas), $m['nombre']),
            $ruta,
            sprintf('%s de descalcificadores, ósmosis y filtros que trabajan en %s (%s). Compara, mira qué equipo encaja con tu agua y pide presupuesto gratis.', count($empresas) > 1 ? count($empresas) . ' empresas' : 'Empresas', $m['nombre'], $prov),
            $indexable,
            $migas,
        );
        $pagina['entradilla'] = $empresas
            ? sprintf('%d %s en %s%s.', count($empresas), count($empresas) === 1 ? 'empresa trabaja' : 'empresas trabajan', $m['nombre'], self::sedes($empresas, $m))
            : sprintf('Todavía no tenemos empresas en %s. Déjanos tu solicitud y buscaremos un profesional de la zona.', $m['nombre']);
        if (count($empresas) > 1) {
            $pagina['schema'][] = $this->schemaLista($empresas);
        }
        return $this->render('pages/empresas-municipio.twig', [
            'pagina' => $pagina,
            'm' => $m,
            'provincia_nombre' => $prov,
            'empresas' => $empresas,
            'grupos' => $servicio === null ? Directorio::agrupar($empresas) : null,
            'por_servicio' => array_filter(array_map(fn ($c) => Directorio::conServicio($todas, $c), array_combine($claves = array_keys($this->app->servicios()), $claves))),
            'rutas_servicio' => $rutas,
            'servicio' => $servicio,
            'cal' => $dureza,
            'agua' => $this->aguaParaBeber($m),
            'cerca' => $this->poblacionesCercanas($m),
        ]);
    }

    /** Página propia de un servicio en un municipio: lista, y lo que dice el agua de allí sobre si hace falta. */
    private function servicioEnMunicipio(string $provSlug, string $muniSlug, string $servicio): string
    {
        $codigo = $this->app->provincias()->porSlug($provSlug);
        $m = $codigo !== null ? $this->app->municipios()->porSlug($codigo, $muniSlug) : null;
        if ($m === null || !$this->enPiloto($m, $servicio)) {
            return $this->noEncontrada();
        }
        $general = $this->rutaMunicipio($m);
        $empresas = $this->directorio->para($m, $this->hoy(), $servicio);
        if (Directorio::locales($empresas) < Directorio::MIN_SERVICIO) {
            Http::redirigir($general, 302);
        }
        $ruta = $general . $servicio . '/';
        $nombre = mb_strtolower($this->app->servicios()[$servicio]['nombre']);
        $pagina = $this->pagina(
            sprintf('Empresas de %s en %s', $nombre, $m['nombre']),
            $ruta,
            sprintf('%d empresas de %s que trabajan en %s. Mira cómo es el agua del grifo, si te compensa y pide presupuesto gratis.', count($empresas), $nombre, $m['nombre']),
            true,
            [['nombre' => 'Empresas', 'ruta' => '/empresas/'], ['nombre' => $m['nombre'], 'ruta' => $general], ['nombre' => $this->app->servicios()[$servicio]['nombre'], 'ruta' => $ruta]],
        );
        $pagina['entradilla'] = sprintf('%d empresas de %s trabajan en %s%s.', count($empresas), $nombre, $m['nombre'], self::sedes($empresas, $m));
        $pagina['schema'][] = $this->schemaLista($empresas);
        $otras = array_filter(array_map(fn ($ine) => $this->app->municipios()->obtener($ine), $this->app->config('listados')['servicio_municipio'][$servicio]), fn ($o) => $o !== null && $o['ine'] !== $m['ine']);
        return $this->render('pages/empresas-servicio.twig', [
            'pagina' => $pagina,
            'm' => $m,
            'empresas' => $empresas,
            'servicio' => $servicio,
            'ruta_municipio' => $general,
            'dureza' => $this->durezaPublicada($m),
            'agua' => $this->aguaParaBeber($m),
            'otras' => array_map(fn ($o) => ['nombre' => $o['nombre'], 'ruta' => $this->rutaMunicipio($o) . $servicio . '/'], array_values($otras)),
        ]);
    }

    private function ficha(string $slug): string
    {
        $e = $this->directorio->publicada($slug);
        if ($e === null) {
            return $this->noEncontrada();
        }
        if ($e['slug'] !== $slug) {
            Http::redirigir('/empresa/' . $e['slug'] . '/', 301);
        }
        $hoy = $this->hoy();
        $e['destacada'] = Directorio::destacada($e, $hoy);
        $ruta = '/empresa/' . $e['slug'] . '/';
        $migas = [['nombre' => 'Empresas', 'ruta' => '/empresas/']];
        if ($e['base']) {
            $migas[] = ['nombre' => $e['base']['nombre'], 'ruta' => $this->rutaMunicipio($e['base'])];
        }
        $migas[] = ['nombre' => $e['nombre_comercial'], 'ruta' => $ruta];
        $lugar = $e['base'] ? ' en ' . $e['base']['nombre'] : '';
        $pagina = $this->pagina(
            $e['nombre_comercial'],
            $ruta,
            mb_substr(trim($e['descripcion']) ?: sprintf('%s: %s%s. Pide presupuesto sin compromiso.', $e['nombre_comercial'], $this->listaServicios($e['servicios']), $lugar), 0, 155),
            Directorio::indexable($e),
            $migas,
        );
        $pagina['seo_title'] = self::tituloSeo($e['nombre_comercial'] . $lugar);
        $negocio = ['@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $e['nombre_comercial'], 'url' => $this->app->url($ruta)];
        if ($e['base']) {
            $negocio['address'] = ['@type' => 'PostalAddress', 'addressLocality' => $e['base']['nombre'], 'addressRegion' => $this->app->provincias()->nombre($e['base']['provincia']), 'addressCountry' => 'ES'];
        }
        if (trim($e['descripcion']) !== '') {
            $negocio['description'] = mb_substr(trim($e['descripcion']), 0, 300);
        }
        if ($e['destacada'] && $e['telefono'] !== '') {
            $negocio['telephone'] = $e['telefono'];
        }
        $pagina['schema'][] = $negocio;
        return $this->render('pages/empresa.twig', [
            'pagina' => $pagina,
            'e' => $e,
            'provincia_nombre' => $e['base'] ? $this->app->provincias()->nombre($e['base']['provincia']) : '',
            'ruta_municipio' => $e['base'] ? $this->rutaMunicipio($e['base']) : null,
        ]);
    }

    private function alta(): string
    {
        $vars = ['datos' => ['servicios' => [], 'radio_km' => 25, 'provincia' => ''], 'errores' => [], 'sugerencias' => [], 'hecho' => false];
        $ahora = time();
        if (Http::esPost()) {
            if (self::texto($_POST, self::CAMPO_TRAMPA) !== '') {
                return $this->renderAlta(['hecho' => true, 'datos' => ['email' => self::texto($_POST, 'email')]] + $vars, $ahora);
            }
            [$datos, $errores, $sugerencias] = $this->directorio->validarFicha($_POST, true);
            if (empty($_POST['acepto'])) {
                $errores['acepto'] = 'Para publicar la ficha necesitamos que aceptes las condiciones.';
            }
            $errores += $this->comprobarEnvio($ahora, 'alta-empresa', self::MAX_ALTAS_IP_DIA, 86400);
            $claveEmail = 'email-empresa:' . hash('sha256', mb_strtolower($datos['email']));
            if (!$errores && $this->app->limitador()->superado($claveEmail, 3, 86400, $ahora)) {
                $errores['general'] = 'Ya hemos enviado varios emails a esa dirección hoy. Inténtalo mañana o escríbenos.';
            }
            if (!$errores) {
                $this->app->limitador()->registrar($claveEmail, $ahora);
                $id = $this->directorio->alta($datos);
                $this->app->limitador()->registrar('alta-empresa:' . Http::ipHash($this->app->clave()), $ahora);
                $this->app->limitador()->registrar('alta-empresa:todas', $ahora);
                $empresa = $this->directorio->porId($id);
                $avisos = $this->app->notificaciones();
                $avisos->enlaceEdicionEmpresa($empresa, $ahora, true);
                $avisos->avisarTitularEmpresa($empresa, 'alta', $ahora);
                return $this->renderAlta(['hecho' => true, 'datos' => $datos] + $vars, $ahora);
            }
            $vars = ['datos' => $datos, 'errores' => $errores, 'sugerencias' => $sugerencias] + $vars;
        }
        return $this->renderAlta($vars, $ahora);
    }

    /** Pedir el enlace de edición. Con un correo del dominio de su web, la ficha se reclama sola; con otro, lo decide el titular. */
    private function acceso(): string
    {
        $slug = self::texto($_REQUEST, 'empresa');
        $empresa = $slug !== '' ? $this->directorio->publicada($slug) : null;
        $vars = ['empresa' => $empresa, 'email' => '', 'errores' => [], 'hecho' => false, 'directa' => false,
            'dominio' => $empresa !== null ? Directorio::dominioReclamable($empresa) : ''];
        $ahora = time();
        if (Http::esPost()) {
            $email = self::texto($_POST, 'email');
            $vars['email'] = $email;
            $vars['directa'] = $empresa !== null && Directorio::reclamable($empresa, $email);
            $errores = [];
            if (self::texto($_POST, self::CAMPO_TRAMPA) !== '') {
                return $this->renderAcceso(['hecho' => true] + $vars, $ahora);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errores['email'] = 'Escribe un email válido.';
            }
            $errores += $this->comprobarEnvio($ahora, 'acceso-empresa', 5, 3600);
            $claveEmail = 'email-empresa:' . hash('sha256', mb_strtolower($email));
            if (!$errores && $this->app->limitador()->superado($claveEmail, 3, 86400, $ahora)) {
                // Misma respuesta que si se enviara: no se revela nada.
                return $this->renderAcceso(['hecho' => true] + $vars, $ahora);
            }
            if (!$errores) {
                $this->app->limitador()->registrar('acceso-empresa:' . Http::ipHash($this->app->clave()), $ahora);
                $this->app->limitador()->registrar('acceso-empresa:todas', $ahora);
                $this->app->limitador()->registrar($claveEmail, $ahora);
                $avisos = $this->app->notificaciones();
                $suyas = $this->directorio->porEmail($email);
                if ($empresa !== null && Directorio::reclamable($empresa, $email)) {
                    // Correo del dominio de su web: recibe el enlace directamente, sin revisión.
                    $avisos->enlaceReclamacionEmpresa($empresa, $email, $ahora);
                } elseif ($empresa !== null && !in_array($empresa['id'], array_column($suyas, 'id'), true)) {
                    // Reclamación de una ficha que no tiene ese email: la revisa el titular.
                    $avisos->avisarTitularEmpresa($empresa, 'reclamacion', $ahora, ['email' => $email, 'mensaje' => mb_substr(self::texto($_POST, 'mensaje'), 0, 500)]);
                } else {
                    foreach ($suyas as $e) {
                        $avisos->enlaceEdicionEmpresa($e, $ahora, false);
                    }
                }
                // Misma respuesta exista o no: no se revela qué emails están dados de alta.
                return $this->renderAcceso(['hecho' => true] + $vars, $ahora);
            }
            $vars['errores'] = $errores;
        }
        return $this->renderAcceso($vars, $ahora);
    }

    private function editar(): string
    {
        Http::cabeceras(panel: true);
        header('Referrer-Policy: no-referrer'); // el enlace lleva el token: que no salga en el Referer
        $token = self::texto($_POST, 't') ?: self::texto($_GET, 't');
        $datosToken = $this->app->firma()->verificar($token, time());
        $accion = $datosToken['a'] ?? '';
        $empresa = in_array($accion, ['editar_empresa', 'reclamar_empresa'], true) ? $this->directorio->porId((int) ($datosToken['e'] ?? 0)) : null;
        $reclama = false;
        if ($empresa !== null && $accion === 'reclamar_empresa') {
            $email = (string) ($datosToken['m'] ?? '');
            $datosToken['h'] = Directorio::huellaEmail($email);
            // Reclamación con un correo del dominio de su web: el email pasa a la ficha al confirmar, no al abrir el enlace.
            if (Directorio::huellaEmail((string) $empresa['email']) !== $datosToken['h'] && Directorio::reclamable($empresa, $email)) {
                $reclama = true;
                $empresa['email'] = $email;
            }
        }
        // El enlace solo vale para el email al que se envió: si la ficha cambia de email, deja de valer.
        if ($empresa !== null && ($datosToken['h'] ?? '') !== Directorio::huellaEmail((string) $empresa['email'])) {
            $empresa = null;
        }
        if ($empresa === null) {
            http_response_code(403);
            return $this->render('pages/empresa-acceso.twig', [
                'pagina' => $this->pagina('Editar ficha', '/empresas/editar/', '', false, []),
                'empresa' => null, 'email' => '', 'hecho' => false, 'token' => '',
                'errores' => ['general' => 'El enlace no es válido o ha caducado. Pide uno nuevo.'],
            ]);
        }
        $vars = [
            'pagina' => $this->pagina('Editar la ficha de ' . $empresa['nombre_comercial'], '/empresas/editar/', '', false, []),
            'token' => $token,
            'empresa' => $empresa,
            'datos' => $empresa + ['municipio_texto' => $empresa['base']['nombre'] ?? '', 'provincia' => $empresa['base']['provincia'] ?? ''],
            'errores' => [],
            'sugerencias' => [],
            'hecho' => '',
            'servicios_lista' => $this->app->servicios(),
            'radios' => Directorio::RADIOS,
            'min_descripcion' => Directorio::MIN_DESCRIPCION_INDEXABLE,
            'provincias' => $this->app->provincias()->todas(),
        ];
        // Confirmar o guardar con el enlace recibido demuestra que el email es suyo (abrirlo no basta: los antivirus abren enlaces solos).
        if (Http::esPost() && self::texto($_POST, 'accion') === 'confirmar') {
            if (!$empresa['verificada']) {
                if ($reclama) {
                    $this->directorio->asignarEmail((int) $empresa['id'], (string) $empresa['email']);
                }
                $this->directorio->marcarVerificada((int) $empresa['id']);
                $vars['empresa'] = $this->directorio->porId((int) $empresa['id']);
                $this->app->notificaciones()->avisarTitularEmpresa($vars['empresa'], 'confirmada', time(), ['reclamada' => $reclama]);
                $this->app->esperas()->entregar((int) $empresa['id'], time());
            }
            $vars['hecho'] = 'confirmado';
        } elseif (Http::esPost()) {
            [$datos, $errores, $sugerencias] = $this->directorio->validarFicha($_POST + ['email' => $empresa['email']], false);
            if (!$errores) {
                if ($reclama) {
                    $this->directorio->asignarEmail((int) $empresa['id'], (string) $empresa['email']);
                }
                $this->directorio->actualizarFicha((int) $empresa['id'], $datos);
                if (!$empresa['verificada']) {
                    $this->directorio->marcarVerificada((int) $empresa['id']);
                }
                $this->app->notificaciones()->avisarTitularEmpresa($this->directorio->porId((int) $empresa['id']), 'cambios', time(), ['reclamada' => $reclama]);
                $this->app->esperas()->entregar((int) $empresa['id'], time());
                $vars['hecho'] = 'guardado';
                $vars['empresa'] = $this->directorio->porId((int) $empresa['id']);
            }
            $vars['datos'] = $datos + ['id' => $empresa['id']];
            $vars['errores'] = $errores;
            $vars['sugerencias'] = $sugerencias;
        }
        return $this->render('pages/empresa-editar.twig', $vars);
    }

    private function sitemap(): string
    {
        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        $urls = [];
        $hoy = $this->hoy();
        $publicadas = $this->directorio->publicadas();
        if ($publicadas) {
            $urls[] = ['/empresas/', null];
        }
        $municipios = [];
        foreach ($publicadas as $e) {
            if (Directorio::indexable($e)) {
                $urls[] = ['/empresa/' . $e['slug'] . '/', substr((string) ($e['actualizado'] ?? $e['creado']), 0, 10)];
            }
            if ($e['base'] !== null) {
                $municipios[$e['base']['ine']] = $e['base'];
            }
        }
        // Además de las sedes, los municipios con más demanda. Solo entran los que llegan al mínimo de empresas.
        $listados = $this->app->config('listados');
        foreach ($this->app->municipios()->todos() as $m) {
            if ((int) $m['poblacion'] >= $listados['sitemap_habitantes'] || in_array($m['ine'], $listados['sitemap_municipios'], true)) {
                $municipios[$m['ine']] ??= $m;
            }
        }
        foreach ($municipios as $m) {
            $lista = $this->directorio->para($m, $hoy, null, $publicadas);
            if ($this->indexable($m, $lista, $this->durezaPublicada($m) !== null)) {
                $urls[] = [$this->rutaMunicipio($m), null];
                foreach ($this->rutasServicio($m, $lista) as $ruta) {
                    $urls[] = [$ruta, null];
                }
            }
        }
        $base = rtrim($this->app->url(), '/');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$ruta, $lastmod]) {
            $xml .= '  <url><loc>' . htmlspecialchars($base . $ruta, ENT_XML1) . '</loc>' . ($lastmod ? "<lastmod>$lastmod</lastmod>" : '') . "</url>\n";
        }
        return $xml . "</urlset>\n";
    }

    // ---------------------------------------------------------------------------------------------- apoyo

    /** Parámetro de texto (un campo enviado como lista cuenta como vacío). */
    private static function texto(array $origen, string $clave): string
    {
        $v = $origen[$clave] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    /** @return array<string, string> errores del token del formulario y del límite por IP */
    private function comprobarEnvio(int $ahora, string $accion, int $maximo, int $ventana): array
    {
        $estado = $this->app->tokenFormulario()->validar((string) ($_POST['token'] ?? ''), $ahora);
        if ($estado !== 'ok') {
            return ['general' => $estado === 'caducado' ? 'El formulario ha caducado. Vuelve a enviarlo.' : 'No hemos podido validar el formulario. Vuelve a intentarlo.'];
        }
        if ($this->app->limitador()->superado($accion . ':' . Http::ipHash($this->app->clave()), $maximo, $ventana, $ahora)) {
            return ['general' => 'Hemos recibido varias solicitudes desde tu conexión. Inténtalo más tarde o escríbenos.'];
        }
        // Entre todas las conexiones: cada envío manda correos, y un ataque repartido podría agotar los del alojamiento.
        if ($this->app->limitador()->superado($accion . ':todas', self::MAX_ENVIOS_HORA, 3600, $ahora)) {
            return ['general' => 'Ahora mismo hay demasiadas solicitudes. Inténtalo dentro de un rato o escríbenos.'];
        }
        return [];
    }

    private function renderAlta(array $vars, int $ahora): string
    {
        return $this->render('pages/empresa-alta.twig', $vars + [
            'pagina' => $this->pagina('Da de alta tu empresa gratis', '/empresas/alta/', 'Publica gratis la ficha de tu empresa de tratamiento de agua y recibe solicitudes de clientes de tu zona.', true, [['nombre' => 'Empresas', 'ruta' => '/empresas/'], ['nombre' => 'Alta', 'ruta' => '/empresas/alta/']]),
            'token' => $this->app->tokenFormulario()->emitir($ahora),
            'servicios_lista' => $this->app->servicios(),
            'radios' => Directorio::RADIOS,
            'provincias' => $this->app->provincias()->todas(),
            'trampa' => self::CAMPO_TRAMPA,
        ]);
    }

    private function renderAcceso(array $vars, int $ahora): string
    {
        return $this->render('pages/empresa-acceso.twig', $vars + [
            'pagina' => $this->pagina('Gestiona la ficha de tu empresa', '/empresas/acceso/', '', false, [['nombre' => 'Empresas', 'ruta' => '/empresas/']]),
            'token' => $this->app->tokenFormulario()->emitir($ahora),
            'trampa' => self::CAMPO_TRAMPA,
        ]);
    }

    /**
     * Solo se ofrecen a Google las páginas de municipio con empresas suficientes y algo propio que contar: una sede allí,
     * los datos de su agua si no es un pueblo pequeño, o búsquedas reales (config/listados.php). Las demás serían la misma lista con otro nombre.
     */
    private function indexable(array $m, array $empresas, bool $conAgua): bool
    {
        return Directorio::locales($empresas) >= Directorio::MIN_INDEXABLE
            && (($conAgua && $m['poblacion'] >= self::HABITANTES_INDEXABLE) || in_array($m['ine'], $this->app->config('listados')['sitemap_municipios'], true)
                || array_filter($empresas, fn ($e) => $e['base']['ine'] === $m['ine']) !== []);
    }

    /** « desde municipios cercanos», «: 3 tienen aquí su sede y las demás están cerca»… */
    private static function sedes(array $empresas, array $m): string
    {
        $aqui = count(array_filter($empresas, fn ($e) => $e['base']['ine'] === $m['ine']));
        return match (true) {
            $aqui === 0 => ' desde municipios cercanos',
            $aqui === count($empresas) => '',
            default => sprintf(': %d %s aquí su sede y %s', $aqui, $aqui === 1 ? 'tiene' : 'tienen', count($empresas) - $aqui === 1 ? 'la otra está cerca' : 'las demás están cerca'),
        };
    }

    private function schemaLista(array $empresas): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'numberOfItems' => count($empresas),
            'itemListElement' => array_map(fn ($i, $e) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $e['nombre_comercial'], 'url' => $this->app->url('/empresa/' . $e['slug'] . '/')], array_keys($empresas), $empresas),
        ];
    }

    /** Hasta 8 poblaciones a menos de 30 km con empresas suficientes, para seguir buscando. @return list<array{nombre: string, ruta: string, n: int}> */
    private function poblacionesCercanas(array $m): array
    {
        $cerca = [];
        foreach ($this->app->municipios()->todos() as $o) {
            if ($o['ine'] !== $m['ine'] && $o['poblacion'] >= 5000 && abs((float) $o['lat'] - (float) $m['lat']) < 0.3) {
                $km = \AguaSinCal\Municipios::distanciaKm($m, $o);
                if ($km <= 30) {
                    $cerca[] = [$km, $o];
                }
            }
        }
        usort($cerca, fn ($a, $b) => $a[0] <=> $b[0]);
        $publicadas = $this->directorio->publicadas();
        $res = [];
        foreach (array_slice($cerca, 0, 24) as [, $o]) {
            $n = count($lista = $this->directorio->para($o, $this->hoy(), null, $publicadas));
            if (Directorio::locales($lista) >= Directorio::MIN_INDEXABLE) {
                $res[] = ['nombre' => $o['nombre'], 'ruta' => $this->rutaMunicipio($o), 'n' => $n];
            }
            if (count($res) === 8) {
                break;
            }
        }
        return $res;
    }

    /** Dureza del municipio si tiene página de datos publicada (índice que genera la web estática). */
    private function durezaPublicada(array $m): ?array
    {
        $archivo = (defined('AGUASINCAL_PUBLICA') ? AGUASINCAL_PUBLICA : '') . '/datos/municipios.json';
        $this->durezas ??= is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) ?: [] : [];
        $nombre = $m['nombre'];
        $prov = $this->app->provincias()->nombre($m['provincia']);
        foreach ($this->durezas as $fila) {
            if (($fila['n'] ?? '') === $nombre && ($fila['p'] ?? '') === $prov) {
                return ['fh' => (float) $fila['f'], 'ruta' => (string) $fila['r']];
            }
        }
        return null;
    }

    /** Análisis del agua para beber que deja la web estática (los municipios con todos los datos). */
    private function aguaParaBeber(array $m): ?array
    {
        $archivo = (defined('AGUASINCAL_PUBLICA') ? AGUASINCAL_PUBLICA : '') . '/datos/agua-beber.json';
        $datos = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        return isset($datos['municipios'][$m['ine']]) ? $datos['municipios'][$m['ine']] + ['habitual' => $datos['habitual'], 'con_datos' => $datos['con_datos']] : null;
    }

    /** Lo que ofrecen las empresas de un municipio, para el título: solo se promete lo que hay. */
    private static function queOfrecen(array $empresas): string
    {
        $hay = fn (string $servicio): bool => Directorio::conServicio($empresas, $servicio) !== [];
        return match (true) {
            $hay('descalcificadores') && $hay('osmosis-inversa') => 'descalcificadores y ósmosis',
            $hay('descalcificadores') => 'descalcificadores',
            $hay('osmosis-inversa') => 'ósmosis inversa',
            default => 'tratamiento de agua',
        };
    }

    private function enPiloto(array $m, string $servicio): bool
    {
        return in_array($m['ine'], $this->app->config('listados')['servicio_municipio'][$servicio] ?? [], true);
    }

    /** @return array<string, string> servicio => página propia en ese municipio, si la tiene y llega al mínimo de empresas */
    private function rutasServicio(array $m, array $empresas): array
    {
        $rutas = [];
        foreach (array_keys($this->app->config('listados')['servicio_municipio']) as $servicio) {
            if ($this->enPiloto($m, $servicio) && Directorio::locales(Directorio::conServicio($empresas, $servicio)) >= Directorio::MIN_SERVICIO) {
                $rutas[$servicio] = $this->rutaMunicipio($m) . $servicio . '/';
            }
        }
        return $rutas;
    }

    private function rutaMunicipio(array $m): string
    {
        return '/empresas/' . $this->app->provincias()->slug($m['provincia']) . '/' . $m['slug'] . '/';
    }

    private function listaServicios(array $claves): string
    {
        $nombres = array_map(fn ($c) => mb_strtolower($this->app->servicios()[$c]['nombre'] ?? $c), $claves);
        return $nombres ? ucfirst(implode(', ', $nombres)) : 'Tratamiento de agua';
    }

    private function hoy(): string
    {
        return Directorio::hoy();
    }

    /** Título para Google: con la marca solo si cabe en 65 caracteres (lo que suele mostrar sin cortar). */
    private static function tituloSeo(string $titulo): string
    {
        $conMarca = $titulo . ' | AguaSinCal';
        return mb_strlen($conMarca) <= 65 ? $conMarca : $titulo;
    }

    private function pagina(string $titulo, string $ruta, string $descripcion, bool $indexable, array $migas): array
    {
        return [
            'titulo' => $titulo,
            'seo_title' => self::tituloSeo($titulo),
            'descripcion' => $descripcion,
            'ruta' => $ruta,
            'indexable' => $indexable,
            'breadcrumbs' => $migas,
            'schema' => $migas ? [[
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn ($i, $m) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $m['nombre'], 'item' => $this->app->url($m['ruta'])], array_keys($migas), $migas),
            ]] : [],
        ];
    }

    private function noEncontrada(): string
    {
        http_response_code(404);
        return $this->render('pages/404.twig', ['pagina' => $this->pagina('Página no encontrada', '/404.html', '', false, [])]);
    }

    private function render(string $plantilla, array $vars): string
    {
        return $this->app->twig()->render($plantilla, $vars + ['servicios_lista' => $this->app->servicios()]);
    }
}
