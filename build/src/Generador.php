<?php
declare(strict_types=1);

namespace AguaSinCal\Build;

use AguaSinCal\Agua;
use AguaSinCal\App;
use AguaSinCal\Vista;
use Twig\Environment;

/**
 * Genera la web estática en dist/: páginas HTML, sitemaps, robots.txt, .htaccess,
 * índice de búsqueda, assets y puntos de entrada PHP. Después pasa las comprobaciones SEO.
 */
final class Generador
{
    /** Municipios con página propia: población mínima (salvo capitales o con página comercial). */
    public const POBLACION_MINIMA = 1000;
    /** Antigüedad máxima de la última muestra para indexar una página de municipio. */
    public const MESES_MAX_MUESTRA = 24;
    /** Mínimo de municipios con datos para indexar una página de provincia. */
    public const MIN_MUNICIPIOS_PROVINCIA = 5;
    /** Municipios con datos para comparar una provincia con otras. */
    public const MIN_MUNICIPIOS_RANKING = 10;

    public const TEXTOS_RECOMENDACION = [
        'no-necesario' => 'no necesario',
        'opcional' => 'opcional',
        'recomendable' => 'recomendable',
        'recomendado' => 'recomendado',
        'muy-recomendado' => 'muy recomendado',
        'sin-datos' => 'sin datos',
    ];

    private array $site;
    private array $servicios;
    private array $provincias;
    private array $zonas;
    private array $precios;
    private Environment $twig;
    private DatosAgua $agua;
    /** @var array<string, array> páginas por ruta */
    private array $paginas = [];
    /** @var array<string, array> páginas de municipio generadas por INE */
    private array $paginasMunicipio = [];
    private array $docs = [];
    /** @var array<string, array> vídeos explicativos publicados, por carpeta de videos/ */
    private array $videos = [];
    /** @var array<string, array>|null esquemas con partes numeradas (data/esquemas.json) */
    private ?array $esquemas = null;
    /** @var list<array{0: array, 1: int}>|null sede y radio de cada empresa de data/empresas.csv */
    private ?array $sedesEmpresas = null;
    private string $version;
    private Informe $informe;

    /**
     * @param array{salida: string, app: string, panel: string, noindex?: bool, hoy: string, datos?: string} $opciones
     */
    public function __construct(private readonly App $app, private readonly array $opciones)
    {
        $this->informe = new Informe();
    }

    public function generar(): Informe
    {
        $this->site = $this->app->config('site');
        $this->servicios = $this->app->servicios();
        $this->provincias = $this->app->config('provincias');
        $this->zonas = $this->app->config('zonas-publicadas');
        $this->precios = $this->app->config('precios');
        $this->version = $this->calcularVersion();
        $this->twig = Vista::crear($this->app, null, [
            'version_assets' => $this->version,
            'noindex_global' => !empty($this->opciones['noindex']),
        ]);
        $this->agua = new DatosAgua($this->opciones['datos'] ?? $this->app->raiz . '/data');

        $contenido = new Contenido($this->app->raiz . '/content', $this->site);
        foreach (['paginas', 'servicios', 'ciudades', 'guias'] as $tipo) {
            $this->docs[$tipo] = $contenido->cargar($tipo);
            foreach ($this->docs[$tipo] as &$doc) {
                $this->normalizarDoc($doc);
            }
            unset($doc);
        }

        $this->cargarVideos();
        $this->registrarPaginasDureza();
        $this->registrarServicios();
        $this->registrarCiudades();
        $this->registrarGuias();
        $this->registrarVideos();
        $this->registrarPaginas();
        $this->registrar('/404.html', 'pages/404.twig', ['pagina' => [
            'titulo' => 'Página no encontrada', 'descripcion' => '', 'ruta' => '/404.html', 'indexable' => false,
        ]], false, 'sistema');

        $this->escribir();
        (new Comprobaciones($this->informe))->ejecutar($this->paginas, $this->opciones['salida'], $this->docs);
        return $this->informe;
    }

    // ------------------------------------------------------------------ registro de páginas

    private function normalizarDoc(array &$doc): void
    {
        $fm = &$doc['fm'];
        foreach (Contenido::OBLIGATORIOS as $campo) {
            if (empty($fm[$campo])) {
                $this->informe->error("{$doc['archivo']}: falta el campo obligatorio \"$campo\".");
            }
        }
        foreach ($doc['avisos'] as $aviso) {
            $this->informe->aviso(basename($doc['archivo']) . ': ' . $aviso . ' (se publica como borrador).');
        }
        $fm['ruta'] = (string) ($fm['ruta'] ?? '');
        if ($fm['ruta'] !== '' && $fm['ruta'] !== '/' && !preg_match('#^(/[a-z0-9]+(?:-[a-z0-9]+)*)+/$#', $fm['ruta'])) {
            $this->informe->error("{$doc['archivo']}: la ruta \"{$fm['ruta']}\" debe ir en minúsculas, sin tildes y acabar en /.");
        }
        // Firma de revisión: explícita o la del revisor técnico configurado.
        if (($fm['revision'] ?? '') === 'tecnica' && empty($fm['revisado_por']) && $this->site['revisor_tecnico']['nombre'] !== '') {
            $fm['revisado_por'] = $this->site['revisor_tecnico']['nombre'];
            $fm['revisor_cargo'] = trim($this->site['revisor_tecnico']['cargo'] . ($this->site['revisor_tecnico']['empresa'] !== '' ? ' en ' . $this->site['revisor_tecnico']['empresa'] : ''));
        }
        // Sin revisor técnico, los contenidos van firmados por la marca (con fuentes y metodología públicas).
        if (in_array($doc['tipo'], ['servicios', 'ciudades', 'guias'], true) && empty($fm['revisado_por'])) {
            $fm['autor'] = 'Equipo AguaSinCal';
        }
        $fm['indexable'] = ($fm['estado'] ?? '') === 'publicado' && ($fm['indexable'] ?? true) !== false;
        $this->ponerEsquemas($doc);
    }

    /**
     * Cambia cada «[[esquema: clave | destaca: parte, parte | pie: texto]]» (un párrafo entero del Markdown) por el
     * dibujo con sus partes numeradas (components/esquema.twig).
     */
    private function ponerEsquemas(array &$doc): void
    {
        $patron = '/\[\[esquema:\s*([a-z-]+)\s*(?:\|\s*destaca:\s*([a-z, -]+?)\s*)?(?:\|\s*pie:\s*([^\]]+?)\s*)?\]\]/u';
        $doc['html'] = (string) preg_replace_callback('#<p>' . substr($patron, 1, -2) . '</p>#u', function (array $m) use ($doc): string {
            $this->esquemas ??= json_decode((string) file_get_contents($this->app->raiz . '/data/esquemas.json'), true) ?: [];
            $e = $this->esquemas[$m[1]] ?? null;
            $destaca = array_values(array_filter(array_map('trim', explode(',', $m[2] ?? ''))));
            if ($e === null || array_diff($destaca, array_column($e['partes'], 'id'))) {
                $this->informe->error("{$doc['archivo']}: el esquema \"{$m[1]}\" o alguna de sus partes no existe en data/esquemas.json.");
                return '';
            }
            return $this->twig->render('components/esquema.twig', [
                'e' => $e, 'clave' => $m[1], 'destaca' => $destaca, 'pie' => html_entity_decode($m[3] ?? '', ENT_QUOTES | ENT_HTML5),
            ]);
        }, $doc['html']);
        if (str_contains($doc['html'], '[[esquema')) {
            $this->informe->error("{$doc['archivo']}: hay un esquema mal escrito; va solo en su párrafo: [[esquema: clave | destaca: … | pie: …]].");
        }
        $doc['texto'] = trim((string) preg_replace($patron, '', $doc['texto']));
    }

    private function registrar(string $ruta, string $plantilla, array $vars, bool $indexable, string $tipo, ?string $lastmod = null): void
    {
        if (isset($this->paginas[$ruta])) {
            $this->informe->error("Ruta duplicada: $ruta ({$this->paginas[$ruta]['tipo']} y $tipo).");
            return;
        }
        $vars['pagina']['indexable'] = $indexable;
        $vars['pagina']['ruta'] = $ruta;
        $this->paginas[$ruta] = [
            'ruta' => $ruta,
            'plantilla' => $plantilla,
            'vars' => $vars,
            'indexable' => $indexable,
            'tipo' => $tipo,
            'lastmod' => $lastmod,
        ];
    }

    private function paginaDesdeDoc(array $doc, array $migas): array
    {
        $fm = $doc['fm'];
        return [
            'titulo' => $fm['titulo'] ?? '',
            'seo_title' => $fm['seo_title'] ?? null,
            'descripcion' => $fm['descripcion'] ?? '',
            'entradilla' => $fm['entradilla'] ?? '',
            'actualizado' => $fm['actualizado'] ?? '',
            'revisado_por' => $fm['revisado_por'] ?? '',
            'revisor_cargo' => $fm['revisor_cargo'] ?? '',
            'autor' => $fm['autor'] ?? '',
            'cta' => $fm['cta'] ?? null,
            'breadcrumbs' => $migas,
            'schema' => $this->schemaMigas($migas),
        ];
    }

    private function registrarServicios(): void
    {
        foreach ($this->docs['servicios'] as $doc) {
            $fm = $doc['fm'];
            $servicio = (string) ($fm['servicio'] ?? '');
            if ($servicio !== '' && !isset($this->servicios[$servicio])) {
                $this->informe->error("{$doc['archivo']}: servicio \"$servicio\" no existe en config/servicios.php.");
                continue;
            }
            // Una página dentro de otra (/osmosis-inversa/flujo-directo/) lleva también a la de arriba en las migas
            $padre = $this->docPorRuta('servicios', dirname($fm['ruta']) . '/');
            $migas = $padre ? [['nombre' => $padre['fm']['nombre_corto'] ?? $padre['fm']['titulo'], 'ruta' => $padre['fm']['ruta']]] : [];
            $migas[] = ['nombre' => $fm['nombre_corto'] ?? $fm['titulo'], 'ruta' => $fm['ruta']];
            $pagina = $this->paginaDesdeDoc($doc, $migas);
            $pagina['nombre_servicio'] = $servicio !== '' ? $this->servicios[$servicio]['nombre'] : $fm['titulo'];
            $pagina['schema'][] = $this->schemaServicio($fm['titulo'], $pagina['descripcion'], $fm['ruta'], array_map(
                fn ($c) => ['@type' => 'AdministrativeArea', 'name' => $this->provincias[$c]['nombre']],
                array_keys($this->zonas),
            ));
            $servicioForm = (string) ($fm['servicio_form'] ?? $servicio);
            $video = $this->videoDe($doc);
            $this->registrar($fm['ruta'], 'pages/servicio.twig', [
                'pagina' => $pagina,
                'video' => $video,
                'contenido_html' => $doc['html'],
                'precios' => $this->precios[$servicioForm] ?? [],
                'precios_actualizado' => $this->precios['actualizado'] ?? '',
                'servicio_form' => $servicioForm,
                'ciudades' => $this->enlacesCiudades($servicioForm, null),
                'guias' => $this->enlacesGuias(fn ($g) => ($g['fm']['servicio_form'] ?? '') === $servicioForm),
                'cubierta' => true,
            ], $fm['indexable'], 'servicio', $fm['actualizado'] ?? null);
        }
    }

    private function registrarCiudades(): void
    {
        foreach ($this->docs['ciudades'] as $doc) {
            $fm = $doc['fm'];
            $servicio = (string) ($fm['servicio'] ?? '');
            $provincia = (string) ($fm['provincia'] ?? '');
            if (!isset($this->servicios[$servicio])) {
                $this->informe->error("{$doc['archivo']}: servicio \"$servicio\" no válido.");
                continue;
            }
            if (!isset($this->zonas[$provincia])) {
                $this->informe->error("{$doc['archivo']}: la provincia \"$provincia\" no está en config/zonas-publicadas.php.");
                continue;
            }
            $hub = $this->docPorServicio($servicio);
            $migas = [];
            if ($hub) {
                $migas[] = ['nombre' => $hub['fm']['nombre_corto'] ?? $hub['fm']['titulo'], 'ruta' => $hub['fm']['ruta']];
            }
            $migas[] = ['nombre' => $fm['ciudad'], 'ruta' => $fm['ruta']];
            $pagina = $this->paginaDesdeDoc($doc, $migas);
            $pagina['schema'][] = $this->schemaServicio($fm['titulo'], $pagina['descripcion'], $fm['ruta'], [['@type' => 'City', 'name' => $fm['ciudad']]]);

            $agua = null;
            $m = isset($fm['municipio_ine']) ? $this->agua->municipio((string) $fm['municipio_ine']) : null;
            if ($m && $m['dureza_fh'] !== null) {
                $agua = [
                    'dureza_fh' => $m['dureza_fh'],
                    'recomendacion' => $m['recomendacion'],
                    'fecha' => $m['fecha'],
                    'zonas' => count($m['zonas']),
                    'ruta' => $this->paginasMunicipio[$m['ine']] ?? ('/dureza-agua/' . $this->provincias[$provincia]['slug'] . '/#m-' . $m['ine']),
                ];
            }
            $this->registrar($fm['ruta'], 'pages/ciudad.twig', [
                'pagina' => $pagina,
                'contenido_html' => $doc['html'],
                'ciudad' => $fm['ciudad'],
                'provincia_nombre' => $this->provincias[$provincia]['nombre'],
                'atiende' => $this->zonas[$provincia]['atiende'] ?? '',
                'agua' => $agua,
                'precios' => $this->precios[$servicio] ?? [],
                'precios_actualizado' => $this->precios['actualizado'] ?? '',
                'servicio_form' => $servicio,
                'otras_ciudades' => array_values(array_filter(
                    $this->enlacesCiudades($servicio, $provincia),
                    fn ($c) => $c['ruta'] !== $fm['ruta'],
                )),
                'cubierta' => true,
            ], $fm['indexable'], 'ciudad', $fm['actualizado'] ?? null);
        }
    }

    private function registrarGuias(): void
    {
        $grupos = [];
        foreach ($this->docs['guias'] as $doc) {
            $fm = $doc['fm'];
            $pagina = $this->paginaDesdeDoc($doc, [['nombre' => 'Guías', 'ruta' => '/guias/'], ['nombre' => $fm['titulo'], 'ruta' => $fm['ruta']]]);
            $pagina['og_type'] = 'article';
            $pagina['schema'][] = $this->schemaArticulo($fm, $pagina['descripcion']);
            $relacionadas = [];
            foreach ((array) ($fm['relacionadas'] ?? []) as $ruta) {
                $rel = $this->docPorRuta('guias', (string) $ruta) ?? $this->docPorRuta('servicios', (string) $ruta);
                if ($rel) {
                    $relacionadas[] = ['ruta' => $rel['fm']['ruta'], 'titulo' => $rel['fm']['titulo']];
                } else {
                    $this->informe->error("{$doc['archivo']}: la relacionada \"$ruta\" no existe.");
                }
            }
            $video = $this->videoDe($doc);
            $this->registrar($fm['ruta'], 'pages/guia.twig', [
                'pagina' => $pagina,
                'video' => $video,
                'contenido_html' => $doc['html'],
                'servicio_form' => (string) ($fm['servicio_form'] ?? ''),
                'relacionadas' => $relacionadas,
            ], $fm['indexable'], 'guia', $fm['actualizado'] ?? null);
            $grupos[$fm['grupo'] ?? 'Otras guías'][] = ['ruta' => $fm['ruta'], 'titulo' => $fm['titulo'], 'descripcion' => $fm['descripcion']];
        }
        $hayPublicadas = (bool) array_filter($this->docs['guias'], fn ($d) => $d['fm']['indexable']);
        $this->registrar('/guias/', 'pages/guias.twig', [
            'pagina' => [
                'titulo' => 'Guías sobre agua dura, descalcificadores y ósmosis',
                'seo_title' => 'Guías de descalcificadores, ósmosis y filtros | AguaSinCal',
                'descripcion' => 'Precios, averías, mantenimiento y cómo elegir descalcificador, ósmosis inversa o fuente de agua. Guías revisadas por técnicos.',
                'entradilla' => 'Respuestas claras, revisadas por técnicos que instalan y reparan estos equipos cada día.',
                'breadcrumbs' => [['nombre' => 'Guías', 'ruta' => '/guias/']],
                'schema' => $this->schemaMigas([['nombre' => 'Guías', 'ruta' => '/guias/']]),
            ],
            'grupos' => array_map(fn ($nombre, $guias) => ['nombre' => $nombre, 'guias' => $guias], array_keys($grupos), $grupos),
        ], $hayPublicadas, 'indice');
    }

    /**
     * Vídeos explicativos (videos/<carpeta>/): guion.json (textos, ruta y páginas relacionadas) y video.json (lo escribe
     * scripts/video-render.js junto al MP4, la portada y los subtítulos en assets/videos/). Sin MP4 no se publica.
     */
    private function cargarVideos(): void
    {
        foreach (glob($this->app->raiz . '/videos/*/video.json') ?: [] as $archivo) {
            $clave = basename(dirname($archivo));
            $v = json_decode((string) file_get_contents($archivo), true);
            $guion = json_decode((string) @file_get_contents(dirname($archivo) . '/guion.json'), true);
            $mp4 = is_array($v) ? $this->app->raiz . ($v['mp4'] ?? '') : '';
            if (!is_array($v) || !is_array($guion) || empty($guion['ruta']) || !is_file($mp4)) {
                $this->informe->aviso("videos/$clave: falta el guion con su ruta, video.json o el MP4; no se publica.");
                continue;
            }
            // Miniatura ligera para la web (WebP); la JPG se queda para Google y redes.
            $webp = (string) preg_replace('/\.jpg$/', '.webp', (string) $v['portada']);
            $v['miniatura'] = is_file($this->app->raiz . $webp) ? $webp : $v['portada'];
            // Los archivos se sirven con caché larga: la huella de cada uno cambia su URL al rehacerlo.
            foreach (['mp4', 'portada', 'miniatura', 'subtitulos'] as $k) {
                $v[$k] .= '?v=' . substr((string) @md5_file($this->app->raiz . $v[$k]), 0, 10);
            }
            $segundos = (int) round((float) $v['duracion']);
            $this->videos[$clave] = [
                'titulo' => (string) ($guion['titulo'] ?? $v['titulo']),
                'descripcion' => (string) ($guion['descripcion'] ?? $v['descripcion']),
            ] + $v + [
                'clave' => $clave,
                'ruta' => (string) $guion['ruta'],
                'seo_title' => $guion['seo_title'] ?? null,
                'relacionadas' => (array) ($guion['relacionadas'] ?? []),
                'servicio_form' => (string) ($guion['servicio_form'] ?? ''),
                'duracion_texto' => sprintf('%d:%02d', intdiv($segundos, 60), $segundos % 60),
                'duracion_iso' => sprintf('PT%dM%dS', intdiv($segundos, 60), $segundos % 60),
            ];
        }
    }

    /** Vídeo que una página incrusta con «video: <carpeta>» en su cabecera */
    private function videoDe(array $doc): ?array
    {
        $clave = (string) ($doc['fm']['video'] ?? '');
        if ($clave !== '' && !isset($this->videos[$clave])) {
            $this->informe->aviso("{$doc['archivo']}: el vídeo \"$clave\" no está publicado.");
        }
        return $this->videos[$clave] ?? null;
    }

    private function registrarVideos(): void
    {
        foreach ($this->videos as $v) {
            $migas = [['nombre' => 'Vídeos', 'ruta' => '/videos/'], ['nombre' => $v['titulo'], 'ruta' => $v['ruta']]];
            $relacionadas = [];
            foreach ($v['relacionadas'] as $ruta) {
                $rel = $this->docPorRuta('servicios', (string) $ruta) ?? $this->docPorRuta('guias', (string) $ruta);
                if ($rel) {
                    $relacionadas[] = ['ruta' => $rel['fm']['ruta'], 'titulo' => $rel['fm']['titulo']];
                } else {
                    $this->informe->error("videos/{$v['clave']}: la relacionada \"$ruta\" no existe.");
                }
            }
            $pagina = [
                'titulo' => $v['titulo'],
                'seo_title' => $v['seo_title'],
                'descripcion' => $v['descripcion'],
                'breadcrumbs' => $migas,
                'schema' => array_merge($this->schemaMigas($migas), [$this->schemaVideo($v)]),
                'imagen' => $v['portada'],
                'og_type' => 'video.other',
            ];
            $otros = array_values(array_filter($this->videos, fn ($o) => $o['clave'] !== $v['clave']));
            $this->registrar($v['ruta'], 'pages/video.twig', [
                'pagina' => $pagina,
                'video' => $v,
                'otros' => $otros,
                'relacionadas' => $relacionadas,
                'servicio_form' => $v['servicio_form'],
            ], true, 'video', $v['actualizado']);
        }
        if ($this->videos) {
            $migas = [['nombre' => 'Vídeos', 'ruta' => '/videos/']];
            $this->registrar('/videos/', 'pages/videos.twig', [
                'pagina' => [
                    'titulo' => 'Vídeos: cómo funcionan los equipos de agua',
                    'seo_title' => 'Vídeos: cómo funcionan descalcificadores y ósmosis | AguaSinCal',
                    'descripcion' => 'Animaciones cortas y con subtítulos que explican cómo funcionan el descalcificador, la ósmosis inversa y las fuentes de agua.',
                    'entradilla' => 'Animaciones cortas, con voz y subtítulos, para entender qué hace cada equipo antes de decidir.',
                    'breadcrumbs' => $migas,
                    'schema' => $this->schemaMigas($migas),
                ],
                'videos' => array_values($this->videos),
            ], true, 'indice');
        }
    }

    private function registrarPaginas(): void
    {
        foreach ($this->docs['paginas'] as $doc) {
            $fm = $doc['fm'];
            $clave = $fm['clave'] ?? '';
            if (in_array($clave, ['dureza-hub', 'mapa-dureza'], true)) {
                continue; // la usa registrarPaginasDureza()
            }
            if ($clave === 'estudio') {
                $this->registrarEstudio($doc);
                continue;
            }
            if ($clave === 'home') {
                $pagina = $this->paginaDesdeDoc($doc, []);
                $pagina['subtitulo'] = $fm['subtitulo'] ?? '';
                $pagina['antetitulo'] = $fm['antetitulo'] ?? '';
                $pagina['schema'] = [$this->schemaOrganizacion(), [
                    '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $this->site['nombre'],
                    'url' => $this->site['url'] . '/', 'inLanguage' => 'es-ES',
                ]];
                $this->registrar('/', 'pages/home.twig', [
                    'pagina' => $pagina,
                    'contenido_html' => $doc['html'],
                    'servicios_destacados' => array_values(array_map(fn ($d) => [
                        'ruta' => $d['fm']['ruta'], 'nombre' => $d['fm']['nombre_corto'] ?? $d['fm']['titulo'], 'resumen' => $d['fm']['resumen'] ?? $d['fm']['descripcion'],
                    ], array_filter($this->docs['servicios'], fn ($d) => !empty($d['fm']['resumen'])))),
                    'guias_destacadas' => $this->enlacesGuias(fn ($g) => !empty($g['fm']['destacada'])),
                    'poblaciones' => $this->poblacionesPortada(),
                    'cubierta' => true,
                ], $fm['indexable'], 'home', $fm['actualizado'] ?? null);
                continue;
            }
            $migas = [['nombre' => $fm['titulo'], 'ruta' => $fm['ruta']]];
            $pagina = $this->paginaDesdeDoc($doc, $migas);
            if ($clave === 'calculadora') {
                $this->registrar($fm['ruta'], 'pages/calculadora.twig', [
                    'pagina' => $pagina,
                    'contenido_html' => $doc['html'],
                    'tabla' => $this->tablaCalculadora(),
                ], $fm['indexable'], 'herramienta', $fm['actualizado'] ?? null);
                continue;
            }
            $this->registrar($fm['ruta'], 'pages/pagina.twig', [
                'pagina' => $pagina,
                'contenido_html' => $doc['html'],
            ], $fm['indexable'], 'pagina', $fm['actualizado'] ?? null);
        }
    }

    /** Enlaces de la portada a las empresas de cada población (config/listados.php). @return array<string, list<array{nombre: string, ruta: string}>> */
    private function poblacionesPortada(): array
    {
        $grupos = [];
        foreach ($this->app->config('listados')['portada'] as $nombre => $ines) {
            foreach ($ines as $ine) {
                $m = $this->app->municipios()->obtener($ine);
                if ($m !== null) {
                    $grupos[$nombre][] = ['nombre' => $m['nombre'], 'ruta' => '/empresas/' . $this->app->provincias()->slug($m['provincia']) . '/' . $m['slug'] . '/'];
                }
            }
        }
        return $grupos;
    }

    /** ¿Trabaja en el municipio alguna empresa de data/empresas.csv? Si no, su página estaría vacía y no la destacamos. */
    private function tieneEmpresas(string $ine): bool
    {
        if ($this->sedesEmpresas === null) {
            $this->sedesEmpresas = [];
            $f = @fopen($this->app->raiz . '/data/empresas.csv', 'r');
            $cab = $f ? fgetcsv($f, 0, ';', '"', '') : [];
            while ($f && ($fila = fgetcsv($f, 0, ';', '"', '')) !== false) {
                $e = count($fila) === count($cab) ? array_combine($cab, $fila) : [];
                $sede = $e && ($e['retirada'] ?? '') !== '1' ? $this->app->municipios()->obtener($e['municipio_ine']) : null;
                if ($sede !== null) {
                    $this->sedesEmpresas[] = [$sede, (int) ($e['radio_km'] ?: 25)];
                }
            }
        }
        $m = $this->app->municipios()->obtener($ine);
        foreach ($m !== null ? $this->sedesEmpresas : [] as [$sede, $radio]) {
            if ($sede['ine'] === $ine || \AguaSinCal\Municipios::distanciaKm($m, $sede) <= $radio) {
                return true;
            }
        }
        return false;
    }

    private function registrarPaginasDureza(): void
    {
        $hoy = $this->opciones['hoy'];
        $limiteMuestra = date('Y-m-d', strtotime('-' . self::MESES_MAX_MUESTRA . ' months', strtotime($hoy)));
        $inesConCiudad = [];
        foreach ($this->docs['ciudades'] as $doc) {
            if (isset($doc['fm']['municipio_ine'])) {
                $inesConCiudad[(string) $doc['fm']['municipio_ine']] = $doc;
            }
        }

        // Provincias con datos (todas las de España que tengan; los leads se gestionan aparte, por cobertura).
        $provinciasConDatos = [];
        foreach (array_keys($this->provincias) as $codigo) {
            $codigo = sprintf('%02d', (int) $codigo); // PHP convierte '08' en entero al usarlo como clave
            // Las zonas donde trabajamos tienen página siempre (se enlazan desde la portada y las ciudades).
            if ($this->agua->deProvincia($codigo) || isset($this->zonas[$codigo])) {
                $provinciasConDatos[$codigo] = true;
            }
        }
        uksort($provinciasConDatos, fn ($a, $b) => strcoll($this->provincias[$a]['nombre'], $this->provincias[$b]['nombre']));

        // 1) Decidir qué municipios tienen página propia (antes de pintar nada, para poder enlazarlos).
        foreach ($provinciasConDatos as $codigo => $_) {
            $codigo = (string) $codigo;
            foreach ($this->agua->deProvincia($codigo) as $m) {
                $grande = $m['poblacion'] >= self::POBLACION_MINIMA || $m['capital'] || isset($inesConCiudad[$m['ine']]);
                if ($grande && $m['fecha'] >= $limiteMuestra) {
                    $this->paginasMunicipio[$m['ine']] = '/dureza-agua/' . $this->provincias[$codigo]['slug'] . '/' . $m['slug'] . '/';
                }
            }
        }

        $hub = $docMapa = null;
        $conDatos = $todosPorProvincia = [];
        foreach ($this->agua->municipios() as $m) {
            $todosPorProvincia[$m['provincia']][] = $m + ['ruta' => $this->paginasMunicipio[$m['ine']] ?? null];
            if ($m['dureza_fh'] !== null) {
                $conDatos[] = $m;
            }
        }
        foreach ($this->docs['paginas'] as $doc) {
            if (($doc['fm']['clave'] ?? '') === 'mapa-dureza') {
                $docMapa = $doc;
            }
            if (($doc['fm']['clave'] ?? '') === 'dureza-hub') {
                $hub = $doc;
            }
        }
        $estudios = []; // provincia => página del estudio que la incluye
        foreach ($this->docs['paginas'] as $doc) {
            foreach (($doc['fm']['clave'] ?? '') === 'estudio' ? explode(',', (string) ($doc['fm']['provincias'] ?? '')) : [] as $codigo) {
                $estudios[$codigo] = ['ruta' => $doc['fm']['ruta'], 'titulo' => $doc['fm']['titulo']];
            }
        }
        $migasHub = [['nombre' => 'Dureza del agua', 'ruta' => '/dureza-agua/']];
        $provinciasDatos = [];
        $indice = [];
        $algunaIndexable = false;

        foreach ($provinciasConDatos as $codigo => $_) {
            $codigo = sprintf('%02d', (int) $codigo);
            $cubierta = isset($this->zonas[$codigo]);
            $prov = $this->provincias[$codigo];
            $rutaProv = '/dureza-agua/' . $prov['slug'] . '/';
            $municipios = $this->agua->deProvincia($codigo);
            $durezas = array_column($municipios, 'dureza_fh');
            $media = $durezas ? round(array_sum($durezas) / count($durezas), 1) : null;
            $duras = count(array_filter($durezas, fn ($d) => $d >= 30));
            $provinciasDatos[] = ['nombre' => $prov['nombre'], 'ruta' => $rutaProv, 'municipios_con_datos' => count($municipios), 'media_fh' => $media];
            $indexableProv = count($municipios) >= self::MIN_MUNICIPIOS_PROVINCIA;
            $algunaIndexable = $algunaIndexable || $indexableProv;

            $filas = [];
            foreach ($municipios as $m) {
                $ruta = $this->paginasMunicipio[$m['ine']] ?? null;
                $filas[] = $m + ['ruta' => $ruta];
                $indice[] = ['n' => $m['nombre'], 'p' => $prov['nombre'], 'r' => $ruta ?? $rutaProv . '#m-' . $m['ine'], 'f' => $m['dureza_fh']];
            }
            $migasProv = [...$migasHub, ['nombre' => $prov['nombre'], 'ruta' => $rutaProv]];
            $entradilla = $media !== null
                ? sprintf('El agua del grifo en la provincia de %s tiene una dureza media de %s °fH (%s). %d de los %d municipios con datos tienen agua dura o muy dura.',
                    $prov['nombre'], number_format($media, 1, ',', '.'), mb_strtolower(Agua::categoria($media)['nombre']), $duras, count($municipios))
                : 'Estamos preparando los datos oficiales de dureza del agua de esta provincia.';
            $this->registrar($rutaProv, 'pages/dureza-provincia.twig', [
                'pagina' => [
                    'titulo' => 'Dureza del agua en la provincia de ' . $prov['nombre'],
                    'seo_title' => $this->tituloSeo('Dureza del agua en ' . $prov['nombre'] . ', municipio a municipio'),
                    'descripcion' => 'Consulta la dureza del agua de cada municipio de la provincia de ' . $prov['nombre'] . ' con datos oficiales del SINAC y descubre si necesitas descalcificador.',
                    'entradilla' => $entradilla,
                    'breadcrumbs' => $migasProv,
                    'schema' => $this->schemaMigas($migasProv),
                ],
                'contenido_html' => '',
                'municipios' => $filas,
                'mapa_svg' => $indexableProv ? Mapa::provincia($todosPorProvincia[$codigo]) : '',
                'mapa_tramos' => Mapa::tramos(),
                'resumen' => ['media_fh' => $media, 'pct_duras' => $municipios ? round($duras / count($municipios) * 100) : 0],
                'provincia_nombre' => $prov['nombre'],
                'estudio' => $estudios[$codigo] ?? null,
                'cubierta' => $cubierta,
            ], $indexableProv, 'dureza-provincia', $municipios ? max(array_column($municipios, 'fecha')) : null);

            // Páginas de municipio
            $ranking = $municipios;
            usort($ranking, fn ($a, $b) => $b['dureza_fh'] <=> $a['dureza_fh']);
            $posiciones = array_flip(array_column($ranking, 'ine'));
            foreach ($municipios as $m) {
                if (!isset($this->paginasMunicipio[$m['ine']])) {
                    continue;
                }
                $ruta = $this->paginasMunicipio[$m['ine']];
                $cat = Agua::categoria($m['dureza_fh']);
                $migas = [...$migasProv, ['nombre' => $m['nombre'], 'ruta' => $ruta]];
                $ciudadDoc = $inesConCiudad[$m['ine']] ?? null;
                $this->registrar($ruta, 'pages/dureza-municipio.twig', [
                    'pagina' => [
                        'titulo' => 'Dureza del agua en ' . $m['nombre'],
                        'seo_title' => $this->tituloMunicipio($m, $cat),
                        'descripcion' => $this->descripcionMunicipio($m, $cat),
                        'entradilla' => $this->entradillaMunicipio($m, $media, (int) $posiciones[$m['ine']] + 1, count($municipios), $prov['nombre']),
                        'breadcrumbs' => $migas,
                        'schema' => $this->schemaMigas($migas),
                    ],
                    'contenido_html' => '',
                    'm' => $m + [
                        'dimensionados' => array_values(array_filter(array_map(
                            fn ($p) => ($d = Agua::dimensionado($p, $m['dureza_fh'])) ? $d + ['personas' => $p] : null,
                            [2, 3, 4, 5, 6],
                        ))),
                        'servicio_ciudad' => $ciudadDoc ? ['ruta' => $ciudadDoc['fm']['ruta'], 'titulo' => $ciudadDoc['fm']['titulo']] : null,
                    ],
                    'textos_reco' => self::TEXTOS_RECOMENDACION,
                    'cercanos' => array_map(fn ($c) => $c + ['ruta' => $this->paginasMunicipio[$c['ine']]], $this->agua->cercanos(
                        $m, 6, fn ($o) => isset($this->paginasMunicipio[$o['ine']]),
                    )),
                    'ruta_provincia' => $rutaProv,
                    'provincia_nombre' => $prov['nombre'],
                    'faq' => $this->preguntasMunicipio($m),
                    'ruta_empresas' => '/empresas/' . $prov['slug'] . '/' . $m['slug'] . '/',
                    'con_empresas' => $this->tieneEmpresas((string) $m['ine']),
                    'con_osmosis' => in_array((string) $m['ine'], $this->app->config('listados')['servicio_municipio']['osmosis-inversa'] ?? [], true),
                    'cubierta' => $cubierta,
                ], true, 'dureza-municipio', $m['fecha']);
            }
        }

        $paginaHub = $hub ? $this->paginaDesdeDoc($hub, $migasHub) : [
            'titulo' => 'Dureza del agua por municipio', 'descripcion' => '', 'entradilla' => '', 'breadcrumbs' => $migasHub, 'schema' => $this->schemaMigas($migasHub),
        ];
        if ($docMapa && $conDatos) {
            $this->registrarMapa($docMapa, $conDatos, $provinciasDatos);
        }
        $this->registrar('/dureza-agua/', 'pages/dureza-hub.twig', [
            'pagina' => $paginaHub,
            'contenido_html' => $hub['html'] ?? '',
            'provincias_datos' => $provinciasDatos,
        ], $algunaIndexable && ($hub['fm']['indexable'] ?? false), 'dureza-hub');
        $this->indiceBusqueda = $indice;
    }

    private array $indiceBusqueda = [];

    /** Mapa de España con las cifras que salen de los mismos datos. Se rehace en cada publicación. */
    private function registrarMapa(array $doc, array $conDatos, array $provincias): void
    {
        $fm = $doc['fm'];
        $tramos = [];
        foreach (Mapa::tramos() as [$clave, $nombre]) {
            $suyos = array_filter($conDatos, fn ($m) => Agua::categoria($m['dureza_fh'])['clave'] === $clave);
            $tramos[] = ['clave' => $clave, 'nombre' => $nombre, 'municipios' => count($suyos), 'habitantes' => array_sum(array_column($suyos, 'poblacion'))];
        }
        $habitantes = array_sum(array_column($conDatos, 'poblacion'));
        $fiables = array_values(array_filter($provincias, fn ($p) => $p['municipios_con_datos'] >= self::MIN_MUNICIPIOS_RANKING));
        usort($fiables, fn ($a, $b) => $b['media_fh'] <=> $a['media_fh']);
        $n = min(8, intdiv(count($fiables), 2));
        $ciudades = array_values(array_filter($conDatos, fn ($m) => isset($this->paginasMunicipio[$m['ine']])));
        usort($ciudades, fn ($a, $b) => $b['poblacion'] <=> $a['poblacion']);
        $consultado = max(array_map(fn ($m) => (string) ($m['agua']['consultado'] ?? ''), $conDatos)) ?: $this->opciones['hoy'];
        $pagina = $this->paginaDesdeDoc($doc, [['nombre' => 'Dureza del agua', 'ruta' => '/dureza-agua/'], ['nombre' => 'Mapa', 'ruta' => $fm['ruta']]]);
        $duras = array_sum(array_map(fn ($t) => in_array($t['clave'], ['dura', 'muy-dura'], true) ? $t['habitantes'] : 0, $tramos));
        $pagina['entradilla'] = sprintf('Un punto por municipio, con datos oficiales. El %d %% de la población con datos tiene agua dura o muy dura.', round($duras / max(1, $habitantes) * 100));
        $this->mapaEspana = Mapa::espana($this->agua->municipios(), 'Mapa de la dureza del agua del grifo en España, por municipio',
            'Fuente: SINAC (Ministerio de Sanidad), ' . \AguaSinCal\Vista::fecha($consultado, true) . '. Elaborado por AguaSinCal (aguasincal.es)');
        $this->registrar($fm['ruta'], 'pages/mapa-dureza.twig', [
            'pagina' => $pagina,
            'contenido_html' => $doc['html'],
            'consultado' => $consultado,
            'mapa_tramos' => Mapa::tramos(),
            'resumen' => ['municipios' => count($conDatos), 'habitantes' => max(1, $habitantes), 'tramos' => $tramos],
            'mas_duras' => array_slice($fiables, 0, $n),
            'mas_blandas' => array_slice(array_reverse($fiables), 0, $n),
            'minimo_provincia' => self::MIN_MUNICIPIOS_RANKING,
            'ciudades' => array_map(fn ($m) => $m + ['ruta' => $this->paginasMunicipio[$m['ine']]], array_slice($ciudades, 0, 15)),
            'provincias_mapa' => array_values(array_filter($provincias, fn ($p) => $p['municipios_con_datos'] >= self::MIN_MUNICIPIOS_PROVINCIA)),
        ], $fm['indexable'], 'dureza-mapa', max(array_column($conDatos, 'fecha')));
    }

    private string $mapaEspana = '';

    /** @var array<string, string> archivos de datos que se publican con los estudios: ruta => contenido */
    private array $archivosEstudios = [];

    /**
     * Estudio para la prensa con los datos fijados por scripts/estudio.php: las cifras no cambian aunque cambie el SINAC.
     * Solo cuentan los municipios de 1.000 habitantes o más (`POBLACION_MINIMA`) con análisis de los 24 meses anteriores.
     */
    private function registrarEstudio(array $doc): void
    {
        $fm = $doc['fm'];
        $nombre = (string) ($fm['estudio'] ?? '');
        $datos = json_decode((string) @file_get_contents($this->app->raiz . "/data/estudios/$nombre.json"), true);
        if (!is_array($datos)) {
            $this->informe->error("{$doc['archivo']}: falta data/estudios/$nombre.json (php scripts/estudio.php).");
            return;
        }
        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['codigo_ine', 'municipio', 'provincia', 'habitantes', 'dureza_fh', 'dureza_minima_fh', 'dureza_maxima_fh', 'clasificacion', 'fecha_muestra'], ',', '"', '');
        $limite = date('Y-m-d', strtotime($datos['consultado'] . ' -' . self::MESES_MAX_MUESTRA . ' months'));
        $provincias = [];
        foreach ($datos['provincias'] as $codigo) {
            $todos = array_map(
                fn ($m) => ($m['poblacion'] >= self::POBLACION_MINIMA && (string) $m['fecha'] >= $limite ? $m : ['dureza_fh' => null] + $m)
                    + ['ruta' => $this->paginasMunicipio[$m['ine']] ?? null],
                array_values(array_filter($datos['municipios'], fn ($m) => $m['provincia'] === $codigo)),
            );
            $con = array_values(array_filter($todos, fn ($m) => $m['dureza_fh'] !== null));
            usort($con, fn ($a, $b) => $b['dureza_fh'] <=> $a['dureza_fh']);
            $habitantes = max(1, array_sum(array_column($con, 'poblacion')));
            $tramos = [];
            foreach (Mapa::tramos() as [$clave]) {
                $suyos = array_filter($con, fn ($m) => Agua::categoria($m['dureza_fh'])['clave'] === $clave);
                $tramos[] = ['clave' => $clave, 'municipios' => count($suyos), 'pct' => array_sum(array_column($suyos, 'poblacion')) / $habitantes * 100];
            }
            $ciudades = $con;
            usort($ciudades, fn ($a, $b) => $b['poblacion'] <=> $a['poblacion']);
            $prov = $this->provincias[$codigo];
            $provincias[] = [
                'nombre' => $prov['nombre'],
                'ruta' => '/dureza-agua/' . $prov['slug'] . '/',
                'con_datos' => count($con),
                'cobertura' => $habitantes / max(1, array_sum(array_column($todos, 'poblacion'))) * 100,
                'pct_duras' => array_sum(array_map(fn ($t) => in_array($t['clave'], ['dura', 'muy-dura'], true) ? $t['pct'] : 0, $tramos)),
                'tramos' => $tramos,
                'mas_duras' => array_slice($con, 0, 10),
                'menos_duras' => array_slice(array_reverse($con), 0, 10),
                'ciudades' => array_slice($ciudades, 0, 10),
                'mapa_svg' => Mapa::provincia($todos),
            ];
            foreach ($con as $m) {
                fputcsv($csv, [$m['ine'], $m['nombre'], $prov['nombre'], $m['poblacion'], $m['dureza_fh'], $m['min_fh'], $m['max_fh'],
                    Agua::categoria($m['dureza_fh'])['nombre'], $m['fecha']], ',', '"', '');
            }
        }
        rewind($csv);
        $this->archivosEstudios["/datos/estudio-$nombre.csv"] = "# {$fm['titulo']}. Datos del SINAC (Ministerio de Sanidad) consultados hasta el {$datos['consultado']}, elaborado por AguaSinCal ({$this->site['url']}{$fm['ruta']}). Uso libre citando la fuente.\n"
            . stream_get_contents($csv);
        $partes = array_map(fn ($p) => sprintf('En %s, el %d %% de los habitantes tiene agua dura o muy dura', $p['nombre'], round($p['pct_duras'])), $provincias);
        $pagina = $this->paginaDesdeDoc($doc, [['nombre' => 'Dureza del agua', 'ruta' => '/dureza-agua/'], ['nombre' => $fm['titulo_corto'] ?? $fm['titulo'], 'ruta' => $fm['ruta']]]);
        $pagina['entradilla'] = ($fm['entradilla'] ?? '') ?: implode('. ', $partes) . '.';
        $pagina['og_type'] = 'article';
        $this->registrar($fm['ruta'], 'pages/estudio-dureza.twig', [
            'pagina' => $pagina,
            'contenido_html' => $doc['html'],
            'consultado' => $datos['consultado'],
            'provincias_estudio' => $provincias,
            'mapa_tramos' => Mapa::tramos(),
            'csv' => "/datos/estudio-$nombre.csv",
            'imagen_prensa' => is_file($this->app->raiz . "/assets/img/$nombre-prensa.jpg") ? "/assets/img/$nombre-prensa.jpg" : '',
        ], $fm['indexable'], 'dureza-mapa', $fm['actualizado'] ?? null);
    }

    private function entradillaMunicipio(array $m, ?float $mediaProvincia, int $posicion, int $total, string $provincia): string
    {
        $cat = mb_strtolower(Agua::categoria($m['dureza_fh'])['nombre']);
        $texto = sprintf('El agua del grifo en %s tiene una dureza de %s °fH: es %s.', $m['nombre'], number_format($m['dureza_fh'], 1, ',', '.'), $cat);
        if (count($m['zonas']) > 1 && $m['max_fh'] - $m['min_fh'] >= 3) {
            $texto .= sprintf(' Según la zona, va de %s a %s °fH.', number_format($m['min_fh'], 0, ',', '.'), number_format($m['max_fh'], 0, ',', '.'));
        }
        if ($mediaProvincia !== null && $total >= self::MIN_MUNICIPIOS_PROVINCIA) {
            $diferencia = $m['dureza_fh'] - $mediaProvincia;
            if (abs($diferencia) < 2) {
                $texto .= sprintf(' Está en la media de la provincia de %s.', $provincia);
            } else {
                $texto .= sprintf(' Es %s que la media de la provincia (%s °fH)', $diferencia > 0 ? 'más dura' : 'más blanda', number_format($mediaProvincia, 1, ',', '.'));
                $texto .= $posicion <= 10 && $diferencia > 0 ? sprintf(' y está entre las 10 más duras de %d municipios.', $total) : '.';
            }
        }
        return $texto;
    }

    /**
     * Preguntas y respuestas cortas con los datos del municipio (lo que se suele preguntar a buscadores y asistentes).
     * @return list<array{p: string, r: string}>
     */
    private function preguntasMunicipio(array $m): array
    {
        $fh = number_format($m['dureza_fh'], 1, ',', '.');
        $cat = mb_strtolower(Agua::categoria($m['dureza_fh'])['nombre']);
        $preguntas = [[
            'p' => "¿Es dura el agua de {$m['nombre']}?",
            'r' => "Sí: tiene {$fh} °fH (unos " . number_format($m['dureza_fh'] * 10, 0, ',', '.') . " mg/L de carbonato cálcico), así que es {$cat}.",
        ]];
        if (Agua::categoria($m['dureza_fh'])['clave'] === 'blanda') {
            $preguntas[0]['r'] = "No: tiene {$fh} °fH, así que es blanda. No hace falta descalcificador.";
        }
        $control = $m['agua']['control'] ?? null;
        if ($control && $control['apta'] !== null) {
            $fecha = date('d/m/Y', strtotime($control['fecha']));
            $preguntas[] = [
                'p' => "¿Se puede beber el agua del grifo en {$m['nombre']}?",
                'r' => $control['apta']
                    ? "Sí. El último análisis de control notificado al SINAC ({$fecha}) la calificó como apta para el consumo. Que sea dura no la hace insalubre: la cal afecta al sabor y a la instalación, no a la salud."
                    : "El último análisis de control notificado al SINAC ({$fecha}) la calificó como no apta para el consumo. Consulta al ayuntamiento o a la empresa gestora si la incidencia sigue abierta.",
            ];
        }
        $d4 = Agua::dimensionado(4, $m['dureza_fh']);
        $preguntas[] = [
            'p' => "¿Necesito descalcificador en {$m['nombre']}?",
            'r' => $m['recomendacion']['resumen'] . ($d4 ? " Para una familia de 4 personas, lo habitual es un equipo de unos {$d4['litros_resina']} litros de resina." : ''),
        ];
        return $preguntas;
    }

    /** Añade " | AguaSinCal" solo si el título no se pasa de 65 caracteres. */
    /**
     * Title de un municipio en 65 caracteres como mucho: se quitan primero la marca y luego la categoría; con nombres
     * bilingües largos («Castelló de la Plana/Castellón de la Plana») se usa la última forma, la castellana.
     */
    private function tituloMunicipio(array $m, array $cat): string
    {
        $fh = number_format($m['dureza_fh'], 0, ',', '.');
        $categoria = mb_strtolower($cat['nombre']);
        $nombres = array_unique([$m['nombre'], self::nombreCorto($m['nombre'])]);
        foreach ($nombres as $nombre) {
            foreach ([
                "Dureza del agua en $nombre: $fh °fH ($categoria) | {$this->site['nombre']}",
                "Dureza del agua en $nombre: $fh °fH ($categoria)",
                "Dureza del agua en $nombre: $fh °fH",
            ] as $titulo) {
                if (mb_strlen($titulo) <= 65) {
                    return $titulo;
                }
            }
        }
        return 'Dureza del agua en ' . end($nombres) . ": $fh °fH";
    }

    private function descripcionMunicipio(array $m, array $cat): string
    {
        foreach (array_unique([$m['nombre'], self::nombreCorto($m['nombre'])]) as $nombre) {
            $texto = sprintf('El agua de %s tiene %s °fH (%s). Dato oficial del SINAC. Descubre si necesitas descalcificador u ósmosis y de qué tamaño.',
                $nombre, number_format($m['dureza_fh'], 1, ',', '.'), mb_strtolower($cat['nombre']));
            if (mb_strlen($texto) <= 160) {
                return $texto;
            }
        }
        return sprintf('El agua de %s tiene %s °fH (%s). Dato oficial del SINAC y qué equipo necesitas.',
            self::nombreCorto($m['nombre']), number_format($m['dureza_fh'], 1, ',', '.'), mb_strtolower($cat['nombre']));
    }

    /** «Alacant/Alicante» → «Alicante»: la última forma de los nombres bilingües del INE es la castellana. */
    private static function nombreCorto(string $nombre): string
    {
        $partes = explode('/', $nombre);
        return trim((string) end($partes));
    }

    private function tituloSeo(string $titulo): string
    {
        $conMarca = $titulo . ' | ' . $this->site['nombre'];
        return mb_strlen($conMarca) <= 65 ? $conMarca : $titulo;
    }

    private function tablaCalculadora(): array
    {
        $personas = [2, 3, 4, 5, 6];
        $filas = [];
        foreach ([15, 20, 25, 30, 35, 40, 45, 50] as $fh) {
            $filas[] = ['fh' => $fh, 'celdas' => array_map(fn ($p) => Agua::dimensionado($p, (float) $fh), $personas)];
        }
        return ['personas' => $personas, 'filas' => $filas];
    }

    // ------------------------------------------------------------------ enlaces auxiliares

    private function docPorServicio(string $servicio): ?array
    {
        foreach ($this->docs['servicios'] as $d) {
            if (($d['fm']['servicio'] ?? '') === $servicio) {
                return $d;
            }
        }
        return null;
    }

    private function docPorRuta(string $tipo, string $ruta): ?array
    {
        foreach ($this->docs[$tipo] as $d) {
            if ($d['fm']['ruta'] === $ruta) {
                return $d;
            }
        }
        return null;
    }

    private function enlacesCiudades(string $servicio, ?string $provincia): array
    {
        $lista = [];
        foreach ($this->docs['ciudades'] as $d) {
            if (($d['fm']['servicio'] ?? '') === $servicio && ($provincia === null || (string) $d['fm']['provincia'] === $provincia)) {
                $lista[] = ['ruta' => $d['fm']['ruta'], 'ciudad' => $d['fm']['ciudad']];
            }
        }
        return $lista;
    }

    private function enlacesGuias(callable $filtro): array
    {
        $lista = [];
        foreach ($this->docs['guias'] as $d) {
            if ($filtro($d)) {
                $lista[] = ['ruta' => $d['fm']['ruta'], 'titulo' => $d['fm']['titulo']];
            }
        }
        return $lista;
    }

    // ------------------------------------------------------------------ schema.org

    private function schemaOrganizacion(): array
    {
        $org = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $this->site['nombre'],
            'url' => $this->site['url'] . '/',
            'logo' => $this->site['url'] . '/favicon.svg',
        ];
        if ($this->site['telefono_enlace'] !== '') {
            $org['telephone'] = '+' . $this->site['telefono_enlace'];
        }
        return $org;
    }

    private function schemaMigas(array $migas): array
    {
        if (!$migas) {
            return [];
        }
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => $this->site['url'] . '/']];
        foreach ($migas as $i => $miga) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $miga['nombre'], 'item' => $this->site['url'] . $miga['ruta']];
        }
        return [['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items]];
    }

    private function schemaServicio(string $nombre, string $descripcion, string $ruta, array $areas): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $nombre,
            'description' => $descripcion,
            'url' => $this->site['url'] . $ruta,
            'areaServed' => $areas,
            'provider' => ['@type' => 'Organization', 'name' => $this->site['nombre'], 'url' => $this->site['url'] . '/'],
        ];
    }

    private function schemaArticulo(array $fm, string $descripcion): array
    {
        $articulo = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $fm['titulo'],
            'description' => $descripcion,
            'image' => $this->site['url'] . '/assets/' . ($jpg = \AguaSinCal\Imagenes::dePagina($fm['ruta'])['jpg']) . '?v=' . (Vista::versionImagen($this->app, $jpg) ?? $this->version),
            'datePublished' => $fm['publicado'] ?? $fm['actualizado'] ?? '',
            'dateModified' => $fm['actualizado'] ?? '',
            'inLanguage' => 'es-ES',
            'mainEntityOfPage' => $this->site['url'] . $fm['ruta'],
            'author' => ['@type' => 'Organization', 'name' => $this->site['nombre'], 'url' => $this->site['url'] . '/'],
            'publisher' => ['@type' => 'Organization', 'name' => $this->site['nombre'], 'logo' => ['@type' => 'ImageObject', 'url' => $this->site['url'] . '/favicon.svg']],
        ];
        return $articulo;
    }

    private function schemaVideo(array $v): array
    {
        $subido = new \DateTimeImmutable($v['publicado'] . ' 10:00', new \DateTimeZone('Europe/Madrid'));
        return [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => $v['titulo'],
            'description' => $v['descripcion'],
            'thumbnailUrl' => [$this->site['url'] . $v['portada']],
            'uploadDate' => $subido->format(DATE_ATOM),
            'duration' => $v['duracion_iso'],
            'contentUrl' => $this->site['url'] . $v['mp4'],
            'inLanguage' => 'es-ES',
            'transcript' => implode("\n\n", $v['transcripcion']),
            'publisher' => ['@type' => 'Organization', 'name' => $this->site['nombre'], 'logo' => ['@type' => 'ImageObject', 'url' => $this->site['url'] . '/favicon.svg']],
        ];
    }

    // ------------------------------------------------------------------ escritura

    private function escribir(): void
    {
        $salida = $this->opciones['salida'];
        $this->vaciar($salida);
        foreach ($this->paginas as $ruta => &$p) {
            $html = $this->twig->render($p['plantilla'], $p['vars']);
            $archivo = $ruta === '/404.html' ? $salida . '/404.html' : $salida . rtrim($ruta, '/') . '/index.html';
            if (!is_dir(dirname($archivo))) {
                mkdir(dirname($archivo), 0755, true);
            }
            file_put_contents($archivo, $html);
            $p['archivo'] = $archivo;
        }
        unset($p);

        $this->copiarDirectorio($this->app->raiz . '/assets', $salida . '/assets');
        $this->escribirPhp($salida);
        file_put_contents($salida . '/favicon.svg', $this->favicon());
        foreach ($this->site['verificacion_google'] ?? [] as $archivo) {
            if (preg_match('/^google[0-9a-f]+\.html$/', $archivo)) {
                file_put_contents($salida . '/' . $archivo, 'google-site-verification: ' . $archivo);
            }
        }
        $clave = (string) ($this->site['indexnow_clave'] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $clave)) {
            file_put_contents($salida . '/' . $clave . '.txt', $clave);
        }
        if (!is_dir($salida . '/datos')) {
            mkdir($salida . '/datos', 0755, true);
        }
        file_put_contents($salida . '/datos/municipios.json', json_encode($this->indiceBusqueda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        file_put_contents($salida . '/datos/dureza-agua-municipios.csv', $this->csvAbierto());
        if ($this->mapaEspana !== '') {
            file_put_contents($salida . '/datos/mapa-dureza-agua.svg', $this->mapaEspana);
        }
        foreach ($this->archivosEstudios as $ruta => $contenido) {
            file_put_contents($salida . $ruta, $contenido);
        }
        file_put_contents($salida . '/datos/agua-beber.json', json_encode($this->aguaParaBeber(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        file_put_contents($salida . '/llms.txt', $this->llmsTxt());
        $this->escribirSitemaps($salida);
        file_put_contents($salida . '/robots.txt', $this->robots());
        file_put_contents($salida . '/.htaccess', $this->htaccess());
        file_put_contents($salida . '/_build.json', json_encode([
            'version' => $this->version,
            'generado' => gmdate('c'),
            'paginas' => count($this->paginas),
            'indexables' => count(array_filter($this->paginas, fn ($p) => $p['indexable'])),
        ], JSON_PRETTY_PRINT));
    }

    /**
     * Lo que se nota al beber el agua, para las páginas de empresas de ósmosis de config/listados.php.
     * «habitual» es la mediana de todos los municipios con ese dato.
     */
    private function aguaParaBeber(): array
    {
        $claves = ['cloruro', 'sodio', 'nitrato', 'cloro_libre'];
        $valores = array_fill_keys($claves, []);
        $de = fn (array $m): array => array_intersect_key(array_column($m['parametros'], 'valor', 'clave'), $valores);
        foreach ($this->agua->municipios() as $m) {
            foreach ($de($m) as $clave => $v) {
                $valores[$clave][] = $v;
            }
        }
        $mediana = function (array $v): ?float {
            sort($v);
            $n = count($v);
            return $n === 0 ? null : ($v[intdiv($n - 1, 2)] + $v[intdiv($n, 2)]) / 2;
        };
        $municipios = [];
        foreach ($this->agua->municipios() as $m) {
            if (count($de($m)) === count($claves)) {
                $municipios[$m['ine']] = ['valores' => array_map(fn ($v) => round($v, 2), $de($m)), 'min_fh' => $m['min_fh'] ?? null, 'max_fh' => $m['max_fh'] ?? null,
                    'apta' => $m['agua']['control']['apta'] ?? null, 'consultado' => $m['agua']['consultado'] ?? null];
            }
        }
        return ['habitual' => array_map(fn ($v) => ($x = $mediana($v)) === null ? null : round($x, 2), $valores), 'con_datos' => count($valores['cloruro']), 'municipios' => $municipios];
    }

    private function escribirPhp(string $salida): void
    {
        $origen = $this->app->raiz . '/app/public';
        foreach (['presupuesto/index.php', 'accion/index.php', 'api/evento.php', 'empresas/index.php'] as $archivo) {
            if (!is_dir(dirname($salida . '/' . $archivo))) {
                mkdir(dirname($salida . '/' . $archivo), 0755, true);
            }
            copy($origen . '/' . $archivo, $salida . '/' . $archivo);
        }
        $panel = trim($this->opciones['panel'], '/');
        mkdir($salida . '/' . $panel, 0755, true);
        copy($origen . '/panel/index.php', $salida . '/' . $panel . '/index.php');
        $app = rtrim($this->opciones['app'], '/');
        file_put_contents($salida . '/_app.php', "<?php\n// Generado por build/build.php: ruta del código de la aplicación.\nreturn require __DIR__ . '/" . addslashes($app) . "/app/bootstrap.php';\n");
    }

    private function escribirSitemaps(string $salida): void
    {
        $grupos = [
            'paginas' => ['home', 'pagina', 'indice', 'herramienta'],
            'servicios' => ['servicio', 'ciudad'],
            'guias' => ['guia', 'video'],
            'dureza' => ['dureza-hub', 'dureza-mapa', 'dureza-provincia', 'dureza-municipio'],
        ];
        $indice = [];
        foreach ($grupos as $nombre => $tipos) {
            $urls = array_filter($this->paginas, fn ($p) => $p['indexable'] && in_array($p['tipo'], $tipos, true));
            if (!$urls) {
                continue;
            }
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
            foreach ($urls as $p) {
                $xml .= '  <url><loc>' . htmlspecialchars($this->site['url'] . $p['ruta'], ENT_XML1) . '</loc>'
                    . ($p['lastmod'] ? '<lastmod>' . htmlspecialchars(substr($p['lastmod'], 0, 10), ENT_XML1) . '</lastmod>' : '')
                    . ($p['tipo'] === 'video' ? $this->sitemapVideo($p['vars']['video']) : '')
                    . "</url>\n";
            }
            $xml .= "</urlset>\n";
            file_put_contents("$salida/sitemap-$nombre.xml", $xml);
            $indice[] = "sitemap-$nombre.xml";
        }
        $indice[] = 'sitemap-empresas.xml'; // lo genera PHP (directorio)
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($indice as $archivo) {
            $xml .= '  <sitemap><loc>' . $this->site['url'] . '/' . $archivo . "</loc></sitemap>\n";
        }
        file_put_contents("$salida/sitemap.xml", $xml . "</sitemapindex>\n");
    }

    /** Datos del vídeo para el sitemap, en la página donde es lo principal (/videos/…/) */
    private function sitemapVideo(array $v): string
    {
        $x = fn (string $t) => htmlspecialchars($t, ENT_XML1);
        return '<video:video><video:thumbnail_loc>' . $x($this->site['url'] . $v['portada']) . '</video:thumbnail_loc>'
            . '<video:title>' . $x($v['titulo']) . '</video:title>'
            . '<video:description>' . $x($v['descripcion']) . '</video:description>'
            . '<video:content_loc>' . $x($this->site['url'] . $v['mp4']) . '</video:content_loc>'
            . '<video:duration>' . (int) round((float) $v['duracion']) . '</video:duration>'
            . '<video:publication_date>' . $x($v['publicado']) . '</video:publication_date></video:video>';
    }

    /** Datos abiertos: dureza por municipio (los mismos de las fichas), para citar o reutilizar con atribución. */
    private function csvAbierto(): string
    {
        $f = fopen('php://temp', 'r+');
        fputcsv($f, ['codigo_ine', 'municipio', 'provincia', 'dureza_fh', 'dureza_mg_l_caco3', 'clasificacion', 'zonas', 'fecha_muestra', 'url'], ',', '"', '');
        foreach ($this->agua->municipios() as $m) {
            if ($m['dureza_fh'] === null || !isset($this->paginasMunicipio[$m['ine']])) {
                continue;
            }
            fputcsv($f, [
                $m['ine'], $m['nombre'], $this->provincias[$m['provincia']]['nombre'] ?? $m['provincia'], $m['dureza_fh'], round($m['dureza_fh'] * 10),
                Agua::categoria($m['dureza_fh'])['nombre'], count($m['zonas']), $m['fecha'], $this->site['url'] . $this->paginasMunicipio[$m['ine']],
            ], ',', '"', '');
        }
        rewind($f);
        return "# Dureza del agua del grifo por municipio. Fuente: SINAC (Ministerio de Sanidad), elaborado por AguaSinCal ({$this->site['url']}/metodologia-datos/). Uso libre citando la fuente.\n" . stream_get_contents($f);
    }

    /** Resumen para asistentes de IA (llms.txt): qué es la web y dónde están los datos. */
    private function llmsTxt(): string
    {
        $u = $this->site['url'];
        $n = count($this->paginasMunicipio);
        return <<<TXT
            # {$this->site['nombre']}

            > Dureza y calidad del agua del grifo en España, municipio a municipio, con los análisis oficiales del SINAC (Ministerio de Sanidad), y directorio de empresas de tratamiento de agua (descalcificadores, ósmosis inversa, filtros, fuentes de agua).

            ## Datos
            - [Dureza del agua por municipio]($u/dureza-agua/): $n municipios con dureza (°fH), zonas de abastecimiento, composición y último análisis.
            - [Mapa de la dureza del agua en España]($u/mapa-dureza-agua/): un punto por municipio y ranking de provincias.
            - [Datos abiertos (CSV)]($u/datos/dureza-agua-municipios.csv): dureza por municipio con fecha de la muestra.
            - [Metodología]($u/metodologia-datos/): fuentes, cálculo (media ponderada por población) y escala de dureza.

            ## Herramientas y guías
            - [Calculadora de descalcificador]($u/calculadora-descalcificador/)
            - [Guías]($u/guias/)
            - [Directorio de empresas]($u/empresas/)

            TXT;
    }

    private function robots(): string
    {
        if (!empty($this->opciones['noindex'])) {
            // Vista previa: se deja rastrear para que Google vea el noindex (y retire URLs antiguas), sin sitemap.
            return "User-agent: *\nDisallow: /accion/\nDisallow: /api/\nDisallow: /empresas/editar/\nDisallow: /empresas/acceso/\n";
        }
        // /presupuesto/ no se bloquea: Google tiene que poder leer su noindex (si no, puede indexar la URL sin leerla).
        return "User-agent: *\nDisallow: /accion/\nDisallow: /api/\nDisallow: /empresas/editar/\nDisallow: /empresas/acceso/\n\nSitemap: {$this->site['url']}/sitemap.xml\n";
    }

    private function htaccess(): string
    {
        $host = parse_url($this->site['url'], PHP_URL_HOST);
        $hostRegex = preg_quote((string) $host, '/');
        $redirecciones = '';
        $mapa = is_file($this->app->raiz . '/config/redirecciones.php') ? require $this->app->raiz . '/config/redirecciones.php' : [];
        foreach ($mapa as $desde => $hacia) {
            $redirecciones .= 'RedirectMatch 301 ^' . preg_quote(rtrim($desde, '/'), ' ') . '/?$ ' . $hacia . "\n";
        }
        $proteccion = '';
        if (!empty($this->opciones['noindex'])) {
            $proteccion = <<<TXT
                # --- Vista previa: visible pero fuera de Google hasta el lanzamiento ---
                <IfModule mod_headers.c>
                Header always set X-Robots-Tag "noindex, nofollow"
                </IfModule>

                TXT;
        }
        $csp = "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'";
        return <<<HTA
            # Generado por build/build.php. No editar en el servidor: se sobrescribe en cada despliegue.
            Options -Indexes
            DirectoryIndex index.html index.php
            ErrorDocument 404 /404.html
            ErrorDocument 403 /404.html
            AddDefaultCharset UTF-8
            AddType application/manifest+json .webmanifest
            AddType image/svg+xml .svg
            AddType video/mp4 .mp4
            AddType text/vtt .vtt

            $proteccion<IfModule mod_rewrite.c>
            RewriteEngine On
            # Solo GET, HEAD y POST
            RewriteCond %{REQUEST_METHOD} !^(GET|HEAD|POST)$
            RewriteRule ^ - [R=405,L]
            # Carpeta sin barra final: a la URL buena (https, sin www y con barra) en un solo salto
            RewriteCond %{REQUEST_FILENAME} -d
            RewriteCond %{HTTP_HOST} !^(localhost|127\.0\.0\.1)(:\d+)?$ [NC]
            RewriteRule ^(.*[^/])$ https://$host/$1/ [L,R=301]
            # HTTPS y dominio sin www
            RewriteCond %{HTTPS} !=on [OR]
            RewriteCond %{HTTP_HOST} !^$hostRegex$ [NC]
            RewriteCond %{HTTP_HOST} !^(localhost|127\.0\.0\.1)(:\d+)?$ [NC]
            RewriteRule ^ https://$host%{REQUEST_URI} [L,R=301]
            # Archivos internos: ocultos (.git, .env…) salvo .well-known, y los que empiezan por _
            RewriteRule (^|/)\.(?!well-known/) - [F]
            RewriteRule (^|/)_ - [F]
            RewriteRule \.(sqlite|sql|log|md|lock|dist|bak|ini|sh)$ - [F,NC]
            RewriteRule (^|/)error_log$ - [F,NC]
            # Directorio de empresas: páginas PHP
            RewriteRule ^sitemap-empresas\.xml$ empresas/index.php [L]
            RewriteCond %{REQUEST_FILENAME} !-f
            RewriteRule ^empresas?/ empresas/index.php [L]
            </IfModule>

            $redirecciones<IfModule mod_headers.c>
            Header always unset X-Powered-By
            Header unset X-Powered-By
            Header always set Strict-Transport-Security "max-age=31536000"
            Header always set X-Content-Type-Options "nosniff"
            Header always set X-Frame-Options "DENY"
            Header always set Referrer-Policy "strict-origin-when-cross-origin"
            Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
            Header always set Content-Security-Policy "$csp"
            <FilesMatch "\.(css|js|svg|png|jpe?g|webp|avif|woff2|mp4|vtt)$">
            Header set Cache-Control "public, max-age=31536000, immutable"
            </FilesMatch>
            <FilesMatch "\.(html|xml|txt|json|csv)$">
            Header set Cache-Control "public, max-age=600"
            </FilesMatch>
            # El favicon no lleva versión en la URL: caché de un día
            <Files "favicon.svg">
            Header set Cache-Control "public, max-age=86400"
            </Files>
            </IfModule>

            <IfModule mod_deflate.c>
            AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml application/xml text/plain
            </IfModule>

            HTA;
    }

    private function favicon(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><path d="M16 2.5c-.4 0-.8.2-1 .5C11.3 8 6.5 14 6.5 19.5a9.5 9.5 0 0 0 19 0C25.5 14 20.7 8 17 3c-.2-.3-.6-.5-1-.5Z" fill="#0a84c6"/><path d="M11.2 20.4a4.9 4.9 0 0 0 4.9 4.9" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>';
    }

    /** Estilos y JavaScript; las imágenes llevan la suya (Vista::versionImagen). */
    private function calcularVersion(): string
    {
        $hash = hash_init('sha1');
        foreach (['css/estilos.css', 'js/app.js'] as $f) {
            hash_update($hash, (string) file_get_contents($this->app->raiz . '/assets/' . $f));
        }
        return substr(hash_final($hash), 0, 10);
    }

    private function vaciar(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
    }

    private function copiarDirectorio(string $origen, string $destino): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($origen, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($origen));
            if ($f->isDir()) {
                if (!is_dir($destino . $rel)) {
                    mkdir($destino . $rel, 0755, true);
                }
            } else {
                if (!is_dir(dirname($destino . $rel))) {
                    mkdir(dirname($destino . $rel), 0755, true);
                }
                copy($f->getPathname(), $destino . $rel);
            }
        }
    }
}
