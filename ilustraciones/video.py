"""Escenas 3D de los videos y de los esquemas con partes numeradas (16:9). Mismas piezas y luz que las de web.py.

    python ilustraciones/video.py 1920 48 0 [nombre...]   # PNG y puntos en ilustraciones/out/video/

Junto a cada imagen deja un <nombre>.json con la posicion en pantalla (0..1) de cada parte, para poner encima los
numeros, los rotulos o el agua que corre por los tubos (scripts/esquemas.js y videos/*/escenas.html).
"""
import sys, os, json, time
import numpy as np
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from web import *
from bpy_extras.object_utils import world_to_camera_view

PUNTOS, CAMINOS = {}, {}
SALIDA = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'out', 'video')

def en_pantalla(p):
    v = world_to_camera_view(bpy.context.scene, bpy.context.scene.camera, Vector(p)); return [round(v.x, 4), round(1 - v.y, 4)]

def curva(pts, radio=.05, n=8):
    """Los mismos codos redondeados que tubo(), para que el agua dibujada encima siga la manguera."""
    P = [Vector(p) for p in pts]; q = [P[0]]
    for a, b, c in zip(P, P[1:], P[2:]):
        u, w = (a - b), (c - b); k = min(radio, u.length * .49, w.length * .49); s, e = b + u.normalized() * k, b + w.normalized() * k
        q += [s * (1 - t) ** 2 + b * 2 * t * (1 - t) + e * t * t for t in (i / n for i in range(n + 1))]
    return q + [P[-1]]

def enjambre(nombre, pieza, sitios):
    """Muchas copias de una pieza [(posicion, giro), ...] en una sola malla: con miles de objetos sueltos Blender tarda minutos."""
    nv, np_ = len(pieza.vertices), len(pieza.polygons); v = np.empty(nv * 3); pieza.vertices.foreach_get('co', v); v = v.reshape(-1, 3)
    ls = np.empty(np_, int); lt = np.empty(np_, int); pieza.polygons.foreach_get('loop_start', ls); pieza.polygons.foreach_get('loop_total', lt); lv = np.empty(len(pieza.loops), int); pieza.loops.foreach_get('vertex_index', lv)
    from mathutils import Euler
    k = len(sitios); V = np.concatenate([v @ np.array(Euler(g).to_matrix()).T + np.array(p) for p, g in sitios])
    m = bpy.data.meshes.new(nombre); m.vertices.add(nv * k); m.vertices.foreach_set('co', V.ravel()); m.loops.add(len(lv) * k); m.loops.foreach_set('vertex_index', (lv[None] + np.arange(k)[:, None] * nv).ravel())
    m.polygons.add(np_ * k); m.polygons.foreach_set('loop_start', (ls[None] + np.arange(k)[:, None] * len(lv)).ravel()); m.materials.append(pieza.materials[0]); m.update(calc_edges=True); return objeto(nombre, m)

# --- descalcificador abierto por un lado ---
def descalc_abierto(c):
    """El mismo mueble que descalc(), con el lateral izquierdo abierto: botella de resina detras y sal delante."""
    W, D, H = .33, .48, 1.02; y = -.08 - D / 2; random.seed(9)
    descalc(c, 0, False)
    cu = bpy.data.objects['cuerpo']; hueco = caja('hueco_d', (W, D - .034, H - .115), (-.030, y, .040 + (H - .115) / 2), c['blanco'], .020, 5); restar(cu, hueco)
    gr = mat('dentro', (.60, .62, .64), .6)
    caja('d1', (.004, D - .036, H - .12), (W / 2 - .034, y, .042 + (H - .12) / 2), gr, 0); caja('d2', (W - .04, .004, H - .12), (-.012, y + D / 2 - .019, .042 + (H - .12) / 2), gr, 0); caja('d3', (W - .04, .004, H - .12), (-.012, y - D / 2 + .019, .042 + (H - .12) / 2), gr, 0)
    caja('sep', (W - .045, .008, H - .16), (-.012, y + .030, .042 + (H - .16) / 2), mat('sep', (.74, .76, .77), .45), .002, 2)
    # botella: media carcasa azul, resina y tubo central
    bx, by = -.035, y + .130; vid = mat('carcasa', (.03, .16, .30), .30, capa=.3); R, zb, zt = .092, .060, .800
    def perfil(z):
        if z < zb + .05: return R * math.sin(math.acos(max(-1, min(1, 1 - (z - zb) / .05))) * .5 + PI / 4) if z > zb else R * .7
        if z > zt - .08: k = (z - zt + .08) / .08; return max(.030, R * math.sqrt(max(0, 1 - k * k)))
        return R
    a0, a1 = math.radians(262), math.radians(262 + 196)   # abierta hacia el lateral que se ve
    capa('botella', lambda a, z: perfil(z), lambda a, z: perfil(z) - .007, a0, a1, zb, zt, vid, 64, 48, pos=(bx, by, 0))
    rz = .555; ambar = mat('resina', (.86, .40, .045), .28, capa=.5, sss=.2)
    torno([(0, zb + .006), (R * .70, zb + .008), (R - .012, zb + .05), (R - .012, rz), (0, rz)], ambar, (bx, by, 0))
    bola = esfera('bola', .0052, ambar, 2); sitios = []
    for i in range(5200):
        a = random.uniform(math.radians(85), math.radians(275)); z = zb + .012 + (rz - zb - .010) * random.random(); r = min(perfil(z), R) - .011
        sitios.append(((bx + r * math.cos(a), by + r * math.sin(a), z), (0, 0, 0)))
    for i in range(900):
        a, r = random.uniform(0, 2 * PI), (R - .012) * math.sqrt(random.random()); sitios.append(((bx + r * math.cos(a), by + r * math.sin(a), rz + random.uniform(-.001, .004)), (0, 0, 0)))
    enjambre('bolas', bola, sitios)
    cilindro('central', .0105, zt - rz + .02, (bx - .030, by, (zt + rz) / 2), c['blanco'], .001)
    cilindro('cuello', .040, .050, (bx, by, zt + .012), c['negro'], .004); caja('valvula', (.12, .13, .085), (bx, by, zt + .078), c['negro'], .012, 4)
    # sal: relleno macizo y pastillas a la vista; agua en el fondo
    sy, sw = y - .098, .222; zs = .560; caja('salm', (.23, sw - .010, zs - .055), (.018, sy, .042 + (zs - .055) / 2), c['sal'], .004, 2); giro = lambda: [random.uniform(0, 3) for _ in range(3)]; sitios = []
    for i in range(1500): sitios.append(((-.108 + random.uniform(-.012, .012), sy + random.uniform(-sw / 2 + .013, sw / 2 - .013), .058 + random.random() * (zs - .062)), giro()))
    for i in range(420): sitios.append(((random.uniform(-.115, .118), sy + random.uniform(-sw / 2 + .013, sw / 2 - .013), zs - .014 + random.random() * .024), giro()))
    enjambre('pastillas', pastilla(c['sal']), sitios)
    caja('agua_salm', (.016, sw - .004, .170), (-.130, sy, .042 + .085), mat('agua_s', (.42, .74, .92), .04, trans=.72, ior=1.10), .002, 2)
    # tubo de salmuera: del fondo del deposito a la valvula
    man = mat('manga', (.03, .25, .75), .3, capa=.3); tubo([(-.128, sy + .070, .060), (-.128, sy + .070, .840), (bx - .050, by - .050, .880)], .0060, man, .05)
    return dict(botella=(bx - R, by, .36), sal=(-.115, sy - .02, .40), cabezal=(-.10, -.33, H + .073), pantalla=(0, -.565, H + .078), salmuera=(-.128, sy + .070, .690), resina_alta=(bx - R, by, rz))

def partes(solo=False):
    """El descalcificador cerrado y, a su lado, el mismo abierto."""
    c = comunes(); habitacion(c); loc = {}
    def f():
        loc.update(descalc_abierto(c))
        for dx, col in ((-.055, c['azul']), (.055, c['rojo'])):
            tubo([(dx, -.10, 1.08), (dx, .06, 1.08), (dx, .06, 2.7)], .011, c['cobre'], .03); cilindro('valvula', .018, .055, (dx, .06, 1.245), c['laton'], .003, lados=6); caja('mando', (.018, .010, .080), (dx, .037, 1.225), col, .004, 4)
        tubo([(.10, -.10, 1.05), (.10, .035, 1.05), (.10, .035, .30), (.10, .10, .012), (.10, .60, .012)], .0075, c['gris'], .05)
    g = grupo(f, (.42, -.42, 0), math.radians(66)); random.seed(3)
    grupo(lambda: descalc(c, 0, True), (-.56, 0, 0)); saco(c, -1.02, -.36)
    luz_habitacion(1.05); luz((-.3, -2.6, .8), (.45, -.6, .45), .8, 20).visible_glossy = False; camara((.10, -3.85, 1.12), (.06, -.2, .600), 47)
    for k, p in loc.items(): PUNTOS[k] = tuple(g.matrix_world @ Vector(p))
    for k, dx in (('entrada', -.055), ('salida', .055)): PUNTOS[k] = tuple(g.matrix_world @ Vector((dx, .06, 1.18)))
    PUNTOS['desague'] = tuple(g.matrix_world @ Vector((.10, .035, .52))); PUNTOS['cerrado'] = (-.56, -.56, .55); PUNTOS['cerrado_entrada'] = (-.615, .06, 1.19); PUNTOS['cerrado_salida'] = (-.505, .06, 1.19)

# --- otras escenas de los videos ---
def titulo_descalc():
    lavadero(); cam = bpy.context.scene.camera; bpy.data.objects.remove(cam); camara((.30, -3.95, 1.25), (-.62, -.15, .66), 45)
def cal_grifo(cal=3):
    grifo(cal); cam = bpy.context.scene.camera; bpy.data.objects.remove(cam); camara((.22, -1.08, .27), (.010, 0, .150), 56, (.06, -.03, .15), 8)
def cal_lavadora():
    c = comunes(); random.seed(3); habitacion(c); lavadora(c, -.20)
    # termo electrico colgado encima
    torno([(0, .40), (.10, .397), (.17, .37), (.20, .32), (.205, .28), (.205, -.28), (.20, -.32), (.17, -.37), (.10, -.397), (0, -.40)], c['blanco'], (.50, -.25, 1.02)); caja('tp', (.11, .010, .055), (.50, -.455, .79), c['negro'], .003, 3); caja('tl', (.012, .002, .012), (.53, -.462, .79), mat('ledr', (1, .25, .08), .3, emision=5), .001)
    for dx, m in ((-.07, c['azul']), (.07, c['rojo'])): cilindro('m', .014, .04, (.50 + dx, -.25, .610), m, .002); tubo([(.50 + dx, -.25, .62), (.50 + dx, -.25, .50), (.50 + dx, .05, .50)], .010, c['cobre'], .04)
    luz_habitacion(); camara((.40, -3.4, 1.15), (.12, -.2, .72), 54)
def sal(z):
    def f():
        c = comunes(); random.seed(3); habitacion(c); descalc(c, 0, abierta=True, sal_z=z); saco(c, .50, -.34); luz_habitacion(1.05); luz((0, -1.2, 2.1), (0, -.35, 1.0), .5, 9); camara((.44, -2.25, 2.36), (.17, -.24, .92), 44); PUNTOS['sal'] = (0, -.39, 1.06)
    return f
def revision():
    mantenimiento_reparacion(); cam = bpy.context.scene.camera; bpy.data.objects.remove(cam); camara((.62, -3.6, 1.50), (.10, -.30, .66), 38.5)

CAM_OSM = ((.30, -3.30, 1.06), (.045, -.25, .665), 54)
def osm(abierto):
    def f():
        cocina(abierto, CAM_OSM, None, True, True)
        ex, ey, ez, tx = -.14, -.40, .515, .27; gx, gy, Z = GOX, GOY, .90; PUNTOS.update(del_grifo())
        if abierto == 'directa':
            PUNTOS.update(equipo=(-.10, -.40, .50), panel=(-.21, -.51, .49), toma=(.27, -.07, .50), enchufe=(.09, -.07, .40), hueco=(.28, -.40, .30), desague_pared=(-.43, -.044, .24), filtro=(-.220, -.503, .351), membrana=(-.220, -.503, .234), bomba=(-.080, -.291, .33), rechazo=(-.40, -.115, .57)); CAMINOS.update(grifo=curva(DIRECTA_GRIFO, .05), entrada=curva(DIRECTA_ENTRADA, .05), rechazo=curva(DIRECTA_RECHAZO, .05)); return
        PUNTOS.update(prefiltros=(ex, ey - .05, ez - .13), prefiltro1=(ex - .135, ey - .05, ez - .13), prefiltro2=(ex, ey - .05, ez - .13), prefiltro3=(ex + .135, ey - .05, ez - .13), membrana=(ex - .02, ey - .03, ez + .115), postfiltro=(ex - .02, ey - .03, ez + .178), deposito=(tx, -.45, .27), desague=(ex - .275, ey + .08, ez - .02), desague_pared=(ex - .29, -.044, .24), mueble=(0, -.59, .49))
        te = (.105, -.38, .697)
        CAMINOS.update(deposito=curva([(ex + .16, ey, ez + .178), (ex + .20, ey, ez + .178), (tx - .12, -.36, .70), (tx - .09, -.34, .54), (tx - .01, -.32, .512)], .06), grifo=curva([te, (.105, -.37, .775), (gx, gy, .80), (gx, gy, .87)], .04), rechazo=curva([(ex - .125, ey, ez + .178), (ex - .24, ey, ez + .18), (ex - .28, ey + .1, ez - .05), (ex - .29, ey + .16, .24), (ex - .29, -.034, .24)], .05))
    return f
def del_grifo(Z=.90): return dict(grifo=(GOX, GOY, Z + .15), boca=cano(2 * GOR, Z + GOH - GOR - .045), vaso=cano(2 * GOR, Z + VASO_Z + .06), agua_vaso=cano(2 * GOR, Z + VASO_Z + .076))
def osm_titulo():
    def ex(c, Z): pass
    cocina(False, ((-.06, -2.45, 1.30), (-.38, -.25, 1.10), 58), ex); PUNTOS.update(del_grifo())
def directa_titulo(): cocina('directa', ((-.02, -2.55, .86), (-.47, -.25, .56), 43)); PUNTOS.update(del_grifo())
def directa_cambio(): cocina('cambio', ((.34, -1.95, .66), (-.03, -.35, .345), 62)); PUNTOS.update(cartucho=(.075, -.45, .20), hueco=(-.220, -.503, .351))
def osm_filtros():
    filtros_usados(); cam = bpy.context.scene.camera; bpy.data.objects.remove(cam); camara((.12, -1.22, .36), (.02, 0, .112), 62)

ESCENAS = {'descalcificador-partes': partes, 'descalcificador-titulo': titulo_descalc, 'descalcificador-grifo': cal_grifo, 'descalcificador-grifo-limpio': lambda: cal_grifo(0), 'descalcificador-lavadora': cal_lavadora, 'descalcificador-sal-baja': sal(-.115), 'descalcificador-sal-llena': sal(.085),
           'descalcificador-revision': revision, 'osmosis-titulo': osm_titulo, 'osmosis-cerrada': osm(False), 'osmosis-abierta': osm(True), 'osmosis-directa': osm('directa'), 'directa-titulo': directa_titulo, 'directa-cambio': directa_cambio, 'osmosis-filtros': osm_filtros}
if __name__ == '__main__':
    os.makedirs(SALIDA, exist_ok=True); ancho, muestras, hilos = map(int, sys.argv[1:4])
    for nombre in sys.argv[4:] or ESCENAS:
        try:
            PUNTOS.clear(); CAMINOS.clear(); limpiar(); t = time.time(); ESCENAS[nombre]()
            s = bpy.context.scene; s.render.resolution_x, s.render.resolution_y = 1920, 1080; bpy.context.view_layer.update()
            json.dump({'puntos': {k: en_pantalla(p) for k, p in PUNTOS.items()}, 'caminos': {k: [en_pantalla(p) for p in ps] for k, ps in CAMINOS.items()}}, open(os.path.join(SALIDA, nombre + '.json'), 'w'), indent=1)
            
            if muestras: renderizar(os.path.join(SALIDA, nombre + '.png'), ancho, muestras, hilos, proporcion=9 / 16)   # con 0 muestras, solo los puntos
            print('OK', nombre, round(time.time() - t, 1), flush=True)
        except Exception as x:
            import traceback; print('FALLO', nombre, repr(x), traceback.format_exc().splitlines()[-4:], flush=True)
