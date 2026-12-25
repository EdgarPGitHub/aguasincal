"""Equipos de agua y objetos de casa para las escenas de web.py: materiales, piezas y las tres escenas base."""
import sys, os, time
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from estudio import *
import bmesh
PI = math.pi

# --- materiales de casa ---
def _nodos(m): 
    n, l = m.node_tree.nodes, m.node_tree.links
    return n, l, next(x for x in n if x.type == 'BSDF_PRINCIPLED')
def azulejo(nombre, color, junta, ancho=.20, alto=.10, desfase=.5, rug=.12):
    m = mat(nombre, color, rug); n, l, b = _nodos(m); co = n.new('ShaderNodeTexCoord'); t = n.new('ShaderNodeTexBrick')
    t.offset = desfase; t.inputs['Scale'].default_value = 1; t.inputs['Brick Width'].default_value = ancho; t.inputs['Row Height'].default_value = alto
    t.inputs['Mortar Size'].default_value = .0018; t.inputs['Mortar Smooth'].default_value = .3; t.inputs['Bias'].default_value = 0
    t.inputs['Color1'].default_value = (*color, 1); t.inputs['Color2'].default_value = (*[c * .93 for c in color], 1); t.inputs['Mortar'].default_value = (*junta, 1)
    k = n.new('ShaderNodeBump'); k.inputs['Strength'].default_value = .5; k.inputs['Distance'].default_value = .002; k.invert = True
    l.new(co.outputs['Object'], t.inputs['Vector']); l.new(t.outputs['Color'], b.inputs['Base Color']); l.new(t.outputs['Fac'], k.inputs['Height']); l.new(k.outputs['Normal'], b.inputs['Normal'])
    return m
def madera(nombre, c1, c2, eje=(1, 14, 14), rug=.42):
    m = mat(nombre, c1, rug); n, l, b = _nodos(m); co = n.new('ShaderNodeTexCoord'); mp = n.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value = eje
    t = n.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = 2.2; t.inputs['Detail'].default_value = 9; t.inputs['Roughness'].default_value = .6; t.inputs['Distortion'].default_value = .6
    r = n.new('ShaderNodeValToRGB'); r.color_ramp.elements[0].position, r.color_ramp.elements[1].position = .35, .68
    r.color_ramp.elements[0].color, r.color_ramp.elements[1].color = (*c1, 1), (*c2, 1)
    l.new(co.outputs['Object'], mp.inputs[0]); l.new(mp.outputs[0], t.inputs['Vector']); l.new(t.outputs['Fac'], r.inputs['Fac']); l.new(r.outputs[0], b.inputs['Base Color'])
    return m
def plano(nombre, ancho, alto, pos, rot, material): return rejilla(nombre, lambda u, v: ((u - .5) * ancho, (v - .5) * alto, 0), 1, 1, material, pos=pos, rot=rot)
def pared(material, y=0, pos=(0, 1.5)): return plano('pared', 9, 3.4, (pos[0], y, pos[1]), (PI / 2, 0, 0), material)

def tubo(pts, r, material, radio=.03, n=10):
    """Tubo que sigue los puntos con codos redondeados."""
    P = [Vector(p) for p in pts]; q = [P[0]]
    for a, b, c in zip(P, P[1:], P[2:]):
        u, w = (a - b), (c - b); k = min(radio, u.length * .49, w.length * .49); s, e = b + u.normalized() * k, b + w.normalized() * k
        q += [s * (1 - t) ** 2 + b * 2 * t * (1 - t) + e * t * t for t in (i / n for i in range(n + 1))]
    q.append(P[-1]); d = bpy.data.curves.new('tubo', 'CURVE'); d.dimensions = '3D'; d.bevel_depth = r; d.bevel_resolution = 8; d.use_fill_caps = True
    s = d.splines.new('POLY'); s.points.add(len(q) - 1)
    for i, v in enumerate(q): s.points[i].co = (*v, 1)
    s.use_smooth = True; d.materials.append(material); o = bpy.data.objects.new('tubo', d); bpy.context.collection.objects.link(o); return o

def torno(perfil, material, pos, rot=(0, 0, 0), n=96):
    """Revolucion de un perfil [(r, z), ...] suavizado."""
    m = bpy.data.meshes.new('torno'); k = len(perfil)
    vs = [(max(r, 1e-5) * math.cos(2 * PI * i / n), max(r, 1e-5) * math.sin(2 * PI * i / n), z) for i in range(n) for r, z in perfil]
    m.from_pydata(vs, [], [(i * k + j, ((i + 1) % n) * k + j, ((i + 1) % n) * k + j + 1, i * k + j + 1) for i in range(n) for j in range(k - 1)])
    o = objeto('torno', m, material, pos, rot); e = o.modifiers.new('e', 'EDGE_SPLIT'); e.split_angle = math.radians(38); return o

def pastilla(material):
    bm = bmesh.new(); bmesh.ops.create_uvsphere(bm, u_segments=24, v_segments=14, radius=1); m = bpy.data.meshes.new('pastilla')
    for v in bm.verts:
        x, y, z = v.co; k = math.hypot(x, y); t = math.atan2(abs(z), k); q = (abs(math.cos(t)) ** 3.4 + abs(math.sin(t)) ** 3.4) ** (-1 / 3.4); v.co = (x * q * .0135, y * q * .0135, z * q * .0075)
    bm.to_mesh(m); bm.free(); m.materials.append(material); m.polygons.foreach_set('use_smooth', [True] * len(m.polygons)); return m

def chorro_recto(x, y, z0, z1, r, material):
    def f(u, v):
        z = z0 + (z1 - z0) * u; a = v * 2 * PI; k = r * (1 - .32 * u ** .6) * (1 + .10 * noise.noise(Vector((math.cos(a) * 1.2, math.sin(a) * 1.2, z * 16))) * min(1, u * 5))
        return (x + k * math.cos(a), y + k * math.sin(a), z)
    return rejilla('chorro', f, 160, 48, material)

def vaso(x, y, z, agua, nivel=.075, r=.036, h=.125):
    v = mat('agua_vidrio', (.97, .99, 1), 0, trans=1, ior=1.5)
    torno([(0, 0), (r * .86, 0), (r * .9, .002), (r, h), (r - .0008, h + .0008), (r - .0018, h), (r * .9 - .002, .010), (0, .009)], v, (x, y, z))
    rr = lambda q: (r * .9 - .002) + (r * .1) * (q - .010) / (h - .010) - .0002
    torno([(0, .0092), (rr(.0102), .0102), (rr(nivel), nivel), (rr(nivel) - .002, nivel - .0006), (0, nivel - .0008)], agua, (x, y, z))

def comunes():
    return dict(cromo=mat('cromo', (.86, .87, .88), .06, 1.0), acero=mat('acero', (.62, .63, .64), .28, 1.0), blanco=mat('blanco', (.80, .80, .79), .28, capa=.25), mate=mat('mate', (.78, .78, .76), .6),
        negro=mat('negro', (.02, .022, .026), .3, capa=.3), gris=mat('gris', (.28, .30, .32), .45), cobre=mat('cobre', (.93, .42, .24), .22, 1.0), laton=mat('laton', (.83, .60, .28), .22, 1.0),
        azul=mat('azul', (.02, .22, .55), .3, capa=.3), rojo=mat('rojo', (.62, .04, .03), .35), agua=mat('agua', (.95, .99, 1), 0, trans=1, ior=1.33), sal=mat('sal', (.93, .94, .95), .5, sss=.3, bump=.3, escala=260))

# --- piezas ---
def grupo(f, pos=(0, 0, 0), giro=0.0, esc=1.0):
    """Construye f() y mueve, gira o escala todo lo creado."""
    antes = set(bpy.data.objects); f(); g = bpy.data.objects.new('grupo', None); bpy.context.collection.objects.link(g)
    for o in set(bpy.data.objects) - antes - {g}:
        if o.parent is None: o.parent = g
    g.location = pos; g.rotation_euler = (0, 0, giro); g.scale = (esc,) * 3; bpy.context.view_layer.update(); return g

def abrir(c, x, y, W, D, H, cabeza, sal_z):
    """Tapa levantada y deposito de sal a la vista."""
    b = caja('boca', (W - .07, D * .50, .5), (x, y - .07, H + .01), c['negro'], .02, 4); restar(cabeza, b); cu = bpy.data.objects['cuerpo']
    restar(cu, b); cubo_ = caja('cubeta', (W - .066, D * .50 + .004, .50), (x, y - .07, H - .12), mat('cubeta', (.20, .22, .24), .5), .02, 4); b2 = caja('b2', (W - .074, D * .50 - .004, .52), (x, y - .07, H - .10), c['gris'], .02, 4); restar(cubo_, b2)
    caja('tapa', (W - .05, .012, D * .55), (x, y + .10, H + .138 + D * .27), c['gris'], .005, 4, (math.radians(-12), 0, 0)); pm = pastilla(c['sal'])
    if sal_z is not None:
        for i in range(620): objeto('p', pm, None, (x + random.uniform(-.108, .108), y - .07 + random.uniform(-.100, .100), H + sal_z - .022 + random.random() * .030), [random.uniform(0, 3) for _ in range(3)], False)

def descalc(c, x, tuberias=True, abierta=False, sal_z=None):
    W, D, H = .33, .48, 1.02; y = -.08 - D / 2; f = y - D / 2
    caja('cuerpo', (W, D, H), (x, y, H / 2 + .012), c['blanco'], .022, 6); caja('zocalo', (W - .03, D - .03, .02), (x, y, .008), c['negro'], .002)
    cab = caja('cabeza', (W + .006, D + .006, .125), (x, y, H + .073), c['negro'], .026, 7); caja('junta', (W - .004, D - .004, .008), (x, y, H + .012), c['gris'], .001)
    if not abierta: caja('tapa', (W - .05, D * .55, .012), (x, y - .06, H + .138), c['gris'], .005, 4)
    else: abrir(c, x, y, W, D, H, cab, sal_z)
    caja('visor', (.15, .004, .052), (x, f - .0045, H + .078), mat('visor', (.01, .03, .05), .08, capa=1), .003, 3)
    luzv = mat('led', (.35, .85, 1), .3, emision=5)
    for i in range(4): caja('seg', (.012, .001, .022), (x - .045 + i * .018 + (.008 if i > 1 else 0), f - .0070, H + .080), luzv, 0)
    caja('barra', (.030, .001, .004), (x + .050, f - .0070, H + .080), luzv, 0)
    for i in range(3): cilindro('boton', .006, .004, (x + .095 + 0 * i, f - .005, H + .098 - i * .020), c['gris'], .001, (PI / 2, 0, 0), 32)
    caja('linea', (W - .07, .002, .006), (x, f - .0008, H - .075), c['azul'], .0008, 2); caja('panel', (W - .07, .004, .70), (x, f - .0010, .50), mat('panel', (.70, .71, .71), .35, capa=.2), .010, 5)
    # Tuberias de cobre con llaves
    if not tuberias: return
    for dx, col in ((-.055, c['azul']), (.055, c['rojo'])):
        tubo([(x + dx, -.10, H + .06), (x + dx, -.045, H + .06), (x + dx, -.045, 2.6)], .011, c['cobre'], .03)
        for z in (1.195, 1.50): cilindro('m', .0145, .03, (x + dx, -.045, z), c['cobre'], .001)
        cilindro('valvula', .018, .055, (x + dx, -.045, 1.245), c['laton'], .003, lados=6); cilindro('eje', .007, .04, (x + dx, -.070, 1.245), c['laton'], .001, (PI / 2, 0, 0))
        caja('mando', (.018, .010, .080), (x + dx, -.092, 1.225), col, .004, 4)
        caja('abraz', (.034, .03, .012), (x + dx, -.02, 1.45), c['acero'], .002)

def lavadora(c, lx):
    lw, ld, lh = .60, .58, .85; ly = -.05 - ld / 2; lf = ly - ld / 2
    caja('lav', (lw, ld, lh - .04), (lx, ly, .02 + (lh - .04) / 2 + .005), c['blanco'], .014, 5); caja('lavtapa', (lw + .004, ld + .006, .035), (lx, ly, lh - .012), c['blanco'], .010, 5)
    caja('cajon', (.17, .006, .085), (lx - .19, lf - .002, .745), c['blanco'], .006, 4); torno([(0, .024), (.023, .024), (.026, .020), (.027, 0)], c['cromo'], (lx + .02, lf, .745), (PI / 2, 0, 0))
    caja('lavvisor', (.15, .004, .05), (lx + .19, lf - .001, .745), c['negro'], .003, 3)
    torno([(.150, .0), (.150, .030), (.162, .040), (.196, .040), (.208, .030), (.210, .0)], c['cromo'], (lx, lf, .40), (PI / 2, 0, 0))
    torno([(0, .036), (.06, .035), (.11, .030), (.152, .020)], mat('puerta', (.03, .045, .055), .04, capa=1, ior=1.5), (lx, lf, .40), (PI / 2, 0, 0))

def toallas(c, lx, z=.85):
    for i, col in enumerate(((.88, .86, .80), (.16, .40, .52), (.88, .86, .80))): 
        caja('toalla', (.30 - i * .01, .22, .042), (lx + i * .004, -.38, z + .030 + i * .043), mat('toalla%d' % i, col, .95, bump=1, escala=420), .019, 6, (0, 0, .05 * (i - 1)))

def saco(c, sx, sy):
    def forma(u, v):
        a = u * 2 * PI; h = v; z = .47 * h; ap = 1 - .78 * max(0, (h - .72) / .28) ** 1.5; ba = min(1, (h / .07 + .02)) ** .4
        e = lambda t: math.copysign(abs(t) ** .62, t); p = Vector((math.cos(a) * 1.6, math.sin(a) * 1.6, h * 4)); w = 1 + .07 * noise.noise(p) + .035 * noise.noise(p * 3.1)
        return (sx + .160 * e(math.cos(a)) * ba * (1 + .10 * math.sin(h * PI)) * w * (1 + (.10 if h > .85 else 0) * (h - .85) / .15), sy + .085 * e(math.sin(a)) * ap * ba * (1 + .25 * math.sin(h * PI)) * w, .003 + z)
    s = rejilla('saco', forma, 200, 160, mat('saco', (.82, .84, .86), .32, capa=.3, bump=.25, escala=22))
    m = s.data; m.materials.append(mat('sacoazul', (.03, .27, .55), .32, capa=.3, bump=.25, escala=22))
    for p in m.polygons:
        z = p.center.z
        if .11 < z < .30: p.material_index = 1

def sueltas(c, x, y, n, rx=.15):
    pm = pastilla(c['sal'])
    for i in range(n):
        a, q = random.uniform(PI, 2 * PI), random.uniform(.0, rx); objeto('p', pm, None, (x + q * math.cos(a), y + q * .7 * math.sin(a), .0078), (random.uniform(-.05, .05), 0, random.uniform(0, 3)), False)

def habitacion(c, col=(.36, .55, .60), suelo=(.52, .46, .39)):
    pared(azulejo('pared', col, (.78, .80, .78), .30, .10)); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), azulejo('suelo', suelo, [q * .68 for q in suelo], .60, .60, 0, .35)); caja('rodapie', (9, .015, .08), (0, -.0075, .04), c['mate'], .003)
def luz_habitacion(k=1.0, lado=1):
    luz((-2.6 * lado, -2.2, 2.3), (0, -.2, .6), 1.2, 135 * k, (1, .96, .90)); luz((2.4 * lado, -2.6, 2.2), (0, -.2, .6), 1.6, 30 * k, (.86, .93, 1)); luz((0, -3.8, 1.2), (0, 0, .7), 2.2, 14 * k); ambiente((.9, .95, 1), .30 * k)

def deposito(c, tx):
    torno([(0, .335), (.03, .334), (.075, .322), (.110, .295), (.128, .255), (.131, .235), (.131, .115), (.128, .095), (.110, .055), (.085, .035), (.085, .0), (.080, 0)], c['blanco'], (tx, -.32, .131))
    cilindro('cuello', .010, .05, (tx, -.32, .485), c['acero'], .001); caja('llave', (.022, .03, .022), (tx, -.32, .512), c['azul'], .004); caja('palanca', (.045, .010, .008), (tx + .02, -.335, .528), c['azul'], .002)

def osmosis_equipo(c, mangueras=True, desague=True):
    ex, ey, ez = -.14, -.40, .515; clar = mat('agua_vasoP', (.80, .92, .98), .03, trans=1, ior=1.18); pp = mat('pp', (.90, .89, .85), .9, bump=.8, escala=300); carb = mat('carb', (.03, .03, .035), .75, bump=.4, escala=200)
    caja('soporte', (.42, .012, .17), (ex, ey + .075, ez + .06), c['blanco'], .003, 3); caja('soporte2', (.42, .10, .010), (ex, ey + .03, ez + .062), c['blanco'], .003, 3)
    for i, car in enumerate((pp, carb, pp)):
        x = ex - .135 + i * .135
        torno([(0, .058), (.030, .058), (.040, .052), (.058, .048), (.061, .044), (.061, .010), (.058, .006), (.052, .0)], c['blanco'] if i != 1 else c['blanco'], (x, ey, ez))
        torno([(.0535, .002), (.0535, -.02), (.052, -.03), (.049, -.23), (.046, -.252), (.036, -.262), (0, -.264)], clar, (x, ey, ez))
        torno([(0, -.012), (.033, -.012), (.034, -.016), (.034, -.235), (.033, -.239), (0, -.239)], car, (x, ey, ez))
        for zc in (-.013, -.237): cilindro('tapon', .0355, .010, (x, ey, ez + zc), c['azul'], .002)
        for zz in (.015, .022, .029, .036): torno([(.0608, 0), (.0622, .002), (.0608, .004)], c['blanco'], (x, ey, ez + zz))
    for z, r, l, m in ((ez + .115, .032, .30, c['blanco']), (ez + .178, .026, .25, c['blanco'])):
        torno([(0, -l / 2), (r * .7, -l / 2), (r, -l / 2 + .010), (r, l / 2 - .045)], m, (ex, ey, z), (0, PI / 2, 0)); torno([(r, l / 2 - .045), (r * 1.10, l / 2 - .043), (r * 1.10, l / 2 - .006), (r * .8, l / 2), (0, l / 2)], c['azul'], (ex, ey, z), (0, PI / 2, 0))
        caja('clip', (.012, .02, r * 2.2), (ex - .07, ey + .045, z), c['blanco'], .003); caja('clip', (.012, .02, r * 2.2), (ex + .07, ey + .045, z), c['blanco'], .003)
    if not mangueras: return
    tx = .27; deposito(c, tx)
    manga = lambda col: mat('manga', col, .3, trans=.25, capa=.3)
    az, bl, rj = manga((.03, .25, .75)), manga((.85, .87, .88)), manga((.75, .06, .04))
    tubo([(tx - .01, -.32, .512), (tx - .09, -.34, .54), (tx - .12, -.36, .70), (ex + .20, ey, ez + .178), (ex + .13, ey, ez + .178)], .0045, az, .06)
    tubo([(ex + .15, ey, ez + .115), (ex + .20, ey - .01, ez + .10), (ex + .205, ey, ez + .03), (ex + .19, ey, ez + .03)], .0045, bl, .03)
    tubo([(ex - .15, ey, ez + .115), (ex - .22, ey - .01, ez + .10), (ex - .23, ey, ez + .03), (ex - .19, ey, ez + .03)], .0045, bl, .03)
    if desague: tubo([(ex - .125, ey, ez + .178), (ex - .24, ey, ez + .18), (ex - .28, ey + .1, ez - .05), (ex - .29, ey + .16, .24), (ex - .29, -.034, .24)], .0045, rj, .05); cilindro('desague', .016, .02, (ex - .29, -.044, .24), c['blanco'], .003, (PI / 2, 0, 0))

def cartucho_directa(c):
    """Cartucho de cambio rapido, tumbado a lo largo de x"""
    e = (0, PI / 2, 0); cilindro('carcasa', .0455, .270, (.02, 0, 0), c['blanco'], .010, e); cilindro('etiqueta', .0459, .090, (.02, 0, 0), c['azul'], .001, e); cilindro('tapa', .0495, .020, (-.125, 0, 0), c['blanco'], .005, e)
    caja('asa', (.013, .070, .012), (-.139, 0, 0), c['blanco'], .005, 4); cilindro('cuello', .022, .030, (.168, 0, 0), c['blanco'], .003, e); cilindro('junta', .0232, .005, (.172, 0, 0), c['negro'], .001, e)

def osmosis_directa(c, suelta=False, cambio=False):
    """Osmosis de flujo directo: un solo cuerpo, sin deposito, con enchufe para la bomba. suelta: solo el equipo, en el origen; cambio: con el filtro de arriba fuera."""
    ox, oy, oz = -.17, -.30, .129; vid = mat('panel_osm', (.012, .014, .018), .10, capa=.6); led = mat('led', (.45, .80, 1), .4, emision=2.2)
    def f():
        caja('cuerpo', (.170, .400, .415), (0, 0, .2195), c['blanco'], .022, 6); caja('base', (.140, .36, .012), (0, 0, .006), c['negro'], .003)
        caja('panel', (.146, .020, .388), (0, -.1935, .2195), vid, .008, 5)
        for z in (.105, .222):
            if cambio and z > .2: cilindro('aro', .0545, .010, (0, -.2045, z), c['azul'], .003, (PI / 2, 0, 0)); cilindro('boca', .0465, .012, (0, -.2050, z), c['negro'], .001, (PI / 2, 0, 0)); continue
            cilindro('aro', .0545, .010, (0, -.2045, z), c['azul'], .003, (PI / 2, 0, 0)); cilindro('tapa', .0495, .018, (0, -.2085, z), c['blanco'], .005, (PI / 2, 0, 0)); caja('asa', (.070, .012, .013), (0, -.2215, z), c['blanco'], .005, 4)
        caja('led', (.052, .0016, .0035), (0, -.2040, .345), led, 0)
        for i in range(3): cilindro('piloto', .0030, .0016, (-.018 + i * .018, -.2040, .368), led, 0, (PI / 2, 0, 0))
        for x in (-.045, 0, .045): cilindro('racor', .011, .024, (x, .13, .436), c['azul'] if x == 0 else c['blanco'], .003)
    if suelta: return f()
    grupo(f, (ox, oy, oz), -.24)
    manga = lambda col: mat('manga', col, .3, trans=.25, capa=.3); az, bl, rj = manga((.03, .25, .75)), manga((.85, .87, .88)), manga((.75, .06, .04))
    tubo(DIRECTA_GRIFO, .0045, az, .05)
    tubo(DIRECTA_ENTRADA, .0045, bl, .05); cilindro('toma', .013, .045, (.27, -.055, .500), c['laton'], .002); caja('palanca', (.010, .008, .040), (.27, -.078, .505), c['azul'], .002); cilindro('toma2', .020, .010, (.27, -.040, .490), c['cromo'], .002, (PI / 2, 0, 0))
    tubo(DIRECTA_RECHAZO, .0045, rj, .05); cilindro('desague', .016, .02, (-.43, -.044, .24), c['blanco'], .003, (PI / 2, 0, 0))
    caja('enchufe', (.082, .012, .082), (.09, -.040, .40), c['blanco'], .004, 4); cilindro('clavija', .019, .034, (.09, -.062, .40), c['negro'], .004, (PI / 2, 0, 0)); tubo([(.09, -.078, .40), (.09, -.100, .36), (.05, -.105, .20), (-.04, -.115, .16), (-.12, -.13, .17)], .0036, c['negro'], .05)
    if cambio: return grupo(lambda: cartucho_directa(c), (.075, -.40, .129 + .049), .95)
    # El sitio que queda libre
    for x, y, r, h, col, tap in ((.24, -.33, .036, .185, (.05, .30, .42), c['blanco']), (.335, -.27, .040, .215, (.86, .87, .85), c['azul'])):
        torno([(0, 0), (r * .94, 0), (r, .006), (r, h * .72), (r * .82, h * .84), (r * .42, h * .92), (r * .40, h), (0, h)], mat('bote', col, .35, capa=.3), (x, y, .129)); cilindro('tapon', r * .46, .034, (x, y, .129 + h + .010), tap, .004)

# Grifo de osmosis: junto al fregadero, en la esquina de atras, con el cano sobre el seno (lo que no cae en el vaso va al desague)
GOX, GOY, GOH, GOR, VASO_Z = .070, -.122, .290, .085, .0125
def cano(d, z): return (GOX - d * .80, GOY - d * .60, z)
DIRECTA_ENTRADA = [(-.098, -.185, .57), (-.085, -.165, .640), (.10, -.10, .655), (.27, -.07, .60), (.27, -.055, .525)]
DIRECTA_RECHAZO = [(-.184, -.163, .57), (-.195, -.150, .640), (-.36, -.13, .645), (-.43, -.10, .50), (-.43, -.034, .24)]
DIRECTA_GRIFO = [(-.141, -.174, .57), (-.135, -.155, .660), (.050, -.130, .690), (GOX, GOY, .74), (GOX, GOY, .87)]

# --- escenas ---
def lavadero():
    """Descalcificador instalado en el lavadero, junto a la lavadora."""
    random.seed(3); c = comunes()
    pared(azulejo('pared', (.36, .55, .60), (.78, .80, .78), .30, .10)); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), azulejo('suelo', (.52, .46, .39), (.36, .33, .29), .60, .60, 0, .35))
    caja('rodapie', (9, .015, .08), (0, -.0075, .04), c['mate'], .003)
    descalc(c, .10); lavadora(c, -.52); toallas(c, -.60); saco(c, .56, -.36); sueltas(c, .36, -.46, 12)
    luz((-2.6, -2.2, 2.3), (0, -.2, .6), 1.2, 135, (1, .96, .90)); luz((2.4, -2.6, 2.2), (0, -.2, .6), 1.6, 30, (.86, .93, 1)); luz((0, -3.8, 1.2), (0, 0, .7), 2.2, 14)
    ambiente((.9, .95, 1), .30); camara((.62, -3.85, 1.30), (.05, -.15, .635), 50.5)

def cocina(equipo=True, cam=None, extra=None, vaso_=True, desague=True):
    """Osmosis bajo el fregadero, con su grifo llenando un vaso en la encimera."""
    random.seed(5); c = comunes(); Z = .90
    pared(azulejo('pared', (.80, .81, .79), (.60, .60, .57), .20, .10)); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), madera('suelo', (.30, .18, .09), (.48, .31, .17), (1, 10, 1)))
    frente = mat('frente', (.055, .16, .20), .38, capa=.1); interior = mat('interior', (.74, .73, .70), .5); roble = madera('roble', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16))
    enc = caja('encimera', (6, .64, .038), (0, -.32, Z - .019), roble, .004, 3)
    hueco = caja('hueco', (.44, .36, .3), (-.20, -.33, Z), roble, .03, 5); restar(enc, hueco)
    # Fregadero
    fr = caja('freg', (.47, .39, .006), (-.20, -.33, Z + .002), c['acero'], .002); h2 = caja('h2', (.42, .34, .2), (-.20, -.33, Z), c['acero'], .03, 5); restar(fr, h2)
    for t, p in (((.42, .004, .13), (-.20, -.162, Z - .065)), ((.42, .004, .13), (-.20, -.498, Z - .065)), ((.004, .34, .13), (-.408, -.33, Z - .065)), ((.004, .34, .13), (.008, -.33, Z - .065)), ((.42, .34, .004), (-.20, -.33, Z - .13))): caja('cub', t, p, c['acero'], 0)
    # Mueble abierto (x de -.48 a .48) y vecinos
    X = .48
    for t, p in (((.018, .56, .76), (-X, -.30, .49)), ((.018, .56, .76), (X, -.30, .49)), ((2 * X, .56, .018), (0, -.30, .12)), ((2 * X, .008, .76), (0, -.03, .49))): caja('int', t, p, interior, .001, 1)
    caja('zoc', (6, .02, .10), (0, -.52, .05), mat('zoc', (.03, .08, .10), .5), .001)
    for s in (-1, 1):
        for k in range(2):
            px = s * (X + .012 + .30 + k * .606); caja('puerta', (.596, .02, .742), (px, -.592, .49), frente, .003, 3); caja('fondo', (.58, .5, .74), (px, -.32, .49), interior, 0)
            caja('tirador', (.16, .012, .012), (px, -.618, .80), c['laton'], .003, 3)
        if not equipo: caja('cerrada', (.476, .02, .742), (s * .2425, -.592, .49), frente, .003, 3); caja('tirador', (.16, .012, .012), (s * .2425, -.618, .80), c['laton'], .003, 3); continue
        a = math.radians(108) * s; d = Vector((-s * math.cos(abs(a)), -math.sin(abs(a)), 0)); piv = Vector((s * (X + .004), -.590, .49)); o = caja('abierta', (.474, .02, .742), piv + d * .237, frente, .003, 3, (0, 0, math.atan2(d.y, d.x)))
    if equipo in ('directa', 'cambio'): osmosis_directa(c, cambio=equipo == 'cambio')
    elif equipo: osmosis_equipo(c, True, desague)
    gx, gy = GOX, GOY
    if equipo and equipo not in ('directa', 'cambio'):
        tubo([(.105, -.38, .697), (.105, -.37, .775), (gx, gy, .80), (gx, gy, .87)], .0045, mat('manga', (.03, .25, .75), .3, trans=.25, capa=.3), .04); caja('te', (.040, .017, .017), (.105, -.38, .697), c['blanco'], .004); caja('te', (.017, .017, .030), (.105, -.38, .708), c['blanco'], .004)
    # Grifo fino de osmosis y vaso
    cr = c['cromo']; torno([(0, .050), (.013, .050), (.015, .046), (.016, .010), (.024, .006), (.025, 0)], cr, (gx, gy, Z)); r = GOR; H = GOH
    arco = [(gx, gy, Z + .04), (gx, gy, Z + H - r)] + [(gx, gy - r + r * math.cos(t), Z + H - r + r * math.sin(t)) for t in (PI * i / 24 for i in range(1, 25))] + [(gx, gy - 2 * r, Z + H - r - .035)]
    arco = [cano(gy - q[1], q[2]) for q in arco]; vx, vy, _ = cano(2 * r, 0)
    tubo(arco, .0062, cr, .001, 2); cilindro('boq', .0078, .018, (vx, vy, Z + H - r - .036), cr, .001); tubo([(gx + .012, gy, Z + .034), (gx + .055, gy, Z + .046)], .0042, cr)
    if vaso_:   # el vaso, en un escurridor de varillas sobre el seno
        for i in range(11): tubo([(vx - .085 + i * .017, -.512, Z + .0085), (vx - .085 + i * .017, -.148, Z + .0085)], .0035, c['acero'], .001, 2)
        for y in (-.508, -.152): caja('banda', (.186, .012, .010), (vx, y, Z + .0085), c['gris'], .003, 3)
        vaso(vx, vy, Z + VASO_Z, c['agua'], .076, .037, .118); chorro_recto(vx, vy, Z + H - r - .045, Z + VASO_Z + .074, .0052, c['agua'])
    if extra: extra(c, Z)
    # Grifo principal
    qx, qy = -.20, -.105; torno([(0, .11), (.022, .11), (.024, .106), (.024, .006), (.030, .003), (.030, 0)], cr, (qx, qy, Z)); r = .10; H = .36
    tubo([(qx, qy, Z + .1), (qx, qy, Z + H - r)] + [(qx, qy - r + r * math.cos(t), Z + H - r + r * math.sin(t)) for t in (PI * i / 24 for i in range(1, 25))] + [(qx, qy - 2 * r, Z + H - r - .05)], .012, cr, .001, 2)
    cilindro('aer', .0145, .03, (qx, qy - 2 * r, Z + H - r - .05), cr, .002); tubo([(qx + .02, qy, Z + .075), (qx + .06, qy, Z + .085), (qx + .11, qy, Z + .11)], .006, cr)
    # Vida en la encimera: tabla y maceta
    caja('tabla', (.26, .018, .36), (.70, -.045, Z + .182), madera('tabla', (.50, .30, .15), (.70, .48, .28), (14, 14, 1.4)), .008, 4, (math.radians(-7), 0, 0))
    torno([(0, 0), (.045, 0), (.058, .10), (.060, .104), (.055, .104), (.050, .09), (0, .09)], mat('maceta', (.78, .74, .68), .7), (-.66, -.16, Z)); hoja = mat('hoja', (.06, .22, .05), .45, sss=.1)
    for i in range(34):
        a, t, l = random.uniform(0, 2 * PI), random.uniform(.15, 1.0), random.uniform(.07, .16); d = Vector((math.cos(a) * math.sin(t), math.sin(a) * math.sin(t), math.cos(t))); base = Vector((-.66, -.16, Z + .09)); la = d.cross(Vector((0, 0, 1))).normalized()
        rejilla('hoja', lambda u, v: tuple(base + d * l * u - Vector((0, 0, .05 * u * u * t)) + la * (v - .5) * .034 * math.sin(PI * min(1, u ** .7)) ), 10, 4, hoja)
    luz((-2.4, -2.4, 2.4), (0, -.3, .8), 1.1, 112, (1, .96, .90)); luz((2.2, -2.6, 1.9), (0, -.3, .7), 1.5, 34, (.88, .94, 1)); luz((0, -2.9, .75), (0, -.2, .5), 1.2, 17); luz((0, -.40, .855), (0, -.40, 0), .5, 1.6)
    ambiente((.95, .97, 1), .32); camara(*(cam or ((.34, -3.6, 1.20), (.05, -.25, .70), 60)))

def con_cal(m, nivel, boca, base_z, gotas=230, velo=1.0):
    """Anade a un material restos de cal: cercos de gotas secas y un velo blanquecino cerca de la boca y de la base."""
    n, l, b = _nodos(m); sal = b.outputs[0].links[0].to_socket
    def M(op, a, c=None, d=None, lim=False):
        x = n.new('ShaderNodeMath'); x.operation = op; x.use_clamp = lim
        for k, v in enumerate((a, c, d)):
            if v is None: continue
            if isinstance(v, (int, float)): x.inputs[k].default_value = v
            else: l.new(v, x.inputs[k])
        return x.outputs[0]
    def rampa(v, a, c): x = n.new('ShaderNodeMapRange'); x.interpolation_type = 'SMOOTHSTEP'; l.new(v, x.inputs[0]); x.inputs[1].default_value = a; x.inputs[2].default_value = c; return x.outputs[0]
    pos = n.new('ShaderNodeNewGeometry').outputs['Position']
    def ruido(esc, det, estira=(1, 1, 1)):
        mp = n.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value = estira; l.new(pos, mp.inputs[0]); t = n.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = esc; t.inputs['Detail'].default_value = det; t.inputs['Roughness'].default_value = .62; l.new(mp.outputs[0], t.inputs['Vector']); return t.outputs['Fac']
    dv = n.new('ShaderNodeVectorMath'); dv.operation = 'DISTANCE'; l.new(pos, dv.inputs[0]); dv.inputs[1].default_value = boca
    xyz = n.new('ShaderNodeSeparateXYZ'); l.new(pos, xyz.inputs[0])
    cerca = M('MAXIMUM', rampa(dv.outputs['Value'], .012 + .018 * nivel, .010), rampa(xyz.outputs[2], base_z + .006 + .012 * nivel, base_z))
    film = rampa(M('ADD', M('MULTIPLY', ruido(130, 8, (1, 1, .35)), 1.0), M('MULTIPLY', cerca, .24 + .06 * nivel)), .66, .92)
    vet = rampa(ruido(85, 7, (1, 1, .10)), .70 - .055 * nivel, .84 - .05 * nivel)
    # gotas secas: disco tenue con el borde mas marcado
    vo = n.new('ShaderNodeTexVoronoi'); vo.inputs['Scale'].default_value = gotas; l.new(pos, vo.inputs['Vector']); az = n.new('ShaderNodeSeparateColor'); l.new(vo.outputs['Color'], az.inputs[0])
    rad = M('MULTIPLY', az.outputs[0], .34); d = M('SUBTRACT', rad, vo.outputs['Distance']); disco = rampa(d, 0, .02); borde = M('MULTIPLY', disco, rampa(d, .10, .02))
    hay = rampa(az.outputs[1], .86 - .19 * nivel, .87 - .19 * nivel); got = M('MULTIPLY', hay, M('ADD', M('MULTIPLY', disco, .28), M('MULTIPLY', borde, .55)))
    fac = M('MULTIPLY', M('MAXIMUM', M('MAXIMUM', M('MULTIPLY', film, .92), M('MULTIPLY', vet, .16 * nivel)), got), velo, lim=True)
    q = n.new('ShaderNodeBsdfPrincipled'); q.inputs['Base Color'].default_value = (.86, .85, .80, 1); q.inputs['Roughness'].default_value = .82
    k = n.new('ShaderNodeBump'); k.inputs['Strength'].default_value = .6; k.inputs['Distance'].default_value = .0006; l.new(M('ADD', fac, M('MULTIPLY', ruido(900, 5), .5)), k.inputs['Height']); l.new(k.outputs[0], q.inputs['Normal'])
    mx = n.new('ShaderNodeMixShader'); l.new(fac, mx.inputs[0]); l.new(b.outputs[0], mx.inputs[1]); l.new(q.outputs[0], mx.inputs[2]); l.new(mx.outputs[0], sal)
    return m

def grifo(cal=3):
    """Grifo de cocina: limpio (0) o con restos de cal cada vez mas visibles (1 a 3)."""
    random.seed(7); c = comunes(); pared(azulejo('pared', (.20, .42, .50), (.74, .78, .77), .15, .075), .16, (0, .9))
    bx, by = -.075, .04; r = .078; H = .275; d = Vector((math.cos(math.radians(-28)), math.sin(math.radians(-28)), 0)); fx, fy = (Vector((bx, by, 0)) + d * 2 * r).xy; zb = H - r - .052
    cr = c['cromo']; gris = c['gris']; piedra = mat('piedra', (.10, .115, .125), .22, capa=.3, color2=(.17, .185, .195), escala2=60)
    if cal: con_cal(cr, cal, (fx, fy, zb), .0); con_cal(gris, cal, (fx, fy, zb), .0); con_cal(piedra, cal, (bx, by, 0), -1, 120, .62)
    caja('encimera', (4, .5, .04), (0, .0, -.02), piedra, .004)
    torno([(0, .135), (.018, .135), (.023, .130), (.0245, .122), (.0245, .008), (.034, .005), (.035, 0)], cr, (bx, by, 0))
    pts = [(bx, by, .12), (bx, by, H - r)] + [tuple(Vector((bx, by, H - r)) + d * (r - r * math.cos(t)) + Vector((0, 0, r * math.sin(t)))) for t in (PI * i / 30 for i in range(1, 31))]
    pts.append((fx, fy, zb + .02)); tubo(pts, .0135, cr, .001, 2)
    torno([(.0100, 0), (.0165, 0), (.0178, .0015), (.0178, .026), (.0165, .028), (.0135, .029)], cr, (fx, fy, zb)); torno([(0, .002), (.0102, .002)], gris, (fx, fy, zb))
    tubo([(bx, by - .02, .105), (bx + .004, by - .045, .112), (bx + .012, by - .098, .140)], .0058, cr, .02)
    vaso(fx, fy, 0, c['agua'], .072, .033, .105); chorro_recto(fx, fy, zb + .002, .070, [.0080, .0078, .0072, .0060][cal], c['agua'])
    luz((-.9, -.9, .8), (0, 0, .12), .40, 17, (1, .96, .91)); luz((1.0, -.6, .45), (0, 0, .14), .30, 8, (.88, .95, 1)); luz((0, -.3, 1.0), (0, .1, .1), .6, 5)
    ambiente((.62, .74, .80), .26); camara((.22, -1.08, .27), (.010, 0, .134), 67, (fx, fy, zb), 8)
