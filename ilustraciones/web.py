"""Una escena por imagen de la web. El nombre es el del archivo de assets/img (app/src/Imagenes.php)."""
import sys, os, time
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from casa import *
from casa import _nodos

# --- objetos sueltos ---
def extruir(contorno, grueso, material, bis=.002, pos=(0, 0, 0), rot=(0, 0, 0)):
    bm = bmesh.new(); vs = [bm.verts.new((x, y, -grueso / 2)) for x, y in contorno]; f = bm.faces.new(vs)
    e = bmesh.ops.extrude_face_region(bm, geom=[f]); bmesh.ops.translate(bm, vec=(0, 0, grueso), verts=[v for v in e['geom'] if isinstance(v, bmesh.types.BMVert)]); bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    m = bpy.data.meshes.new('ext'); bm.to_mesh(m); bm.free(); return bisel(objeto('ext', m, material, pos, rot, False), bis, 3)
def llave(c, pos, rot, L=.24):
    """Llave fija de dos bocas"""
    def boca(cx, s, R, ap, giro):
        a = [math.radians(q) for q in range(38, 323, 15)]; p = [(R * math.cos(t), R * math.sin(t)) for t in a] + [(R * .15, -ap), (-R * .28, -ap * .9), (-R * .28, ap * .9), (R * .15, ap)][0:0]
        p = [(R * math.cos(t), R * math.sin(t)) for t in a] + [(-R * .20, -ap * .8), (-R * .20, ap * .8)]
        g = math.radians(giro); return [(cx + s * (x * math.cos(g) - y * math.sin(g)), x * math.sin(g) + y * math.cos(g)) for x, y in p]
    g = bpy.data.objects.new('llave', None); bpy.context.collection.objects.link(g); g.location = pos; g.rotation_euler = rot
    for o in (extruir(boca(L / 2, 1, .024, .012, 15), .008, c['acero']), extruir(boca(-L / 2, -1, .020, .010, 15), .008, c['acero']), caja('mango', (L - .034, .015, .006), (0, 0, 0), c['acero'], .002, 3)): o.parent = g
def herramientas(c, pos, giro=0):
    def f():
        rojo = mat('rojocaja', (.55, .035, .025), .35, capa=.3)
        caja('base', (.40, .19, .13), (0, 0, .066), rojo, .010, 4); caja('tapa', (.41, .20, .055), (0, 0, .160), rojo, .016, 5); caja('ranura', (.402, .192, .006), (0, 0, .133), c['negro'], .001)
        for x in (-.12, .12): caja('cierre', (.032, .012, .050), (x, -.101, .135), c['acero'], .003, 3)
        tubo([(-.09, 0, .185), (-.09, 0, .225), (.09, 0, .225), (.09, 0, .185)], .009, c['negro'], .02)
    return grupo(f, pos, giro)
def cubo(c, pos, col=(.05, .30, .50), agua=None, esc=1.0):
    def f():
        m = mat('cubo', col, .35, capa=.2); torno([(0, 0), (.105, 0), (.110, .004), (.140, .235), (.148, .236), (.148, .248), (.136, .248), (.106, .012), (0, .012)], m, (0, 0, 0))
        tubo([(-.146, 0, .235)] + [(-.146 * math.cos(t), -.10 * math.sin(t), .235 - .10 * math.sin(t)) for t in (PI * i / 20 for i in range(1, 20))] + [(.146, 0, .235)], .003, c['acero'], .001, 2)
        if agua: torno([(0, agua), (.105 + .031 * agua / .24, agua)], mat('agua_cubo', (.55, .80, .88), .02, trans=.6, ior=1.33), (0, 0, 0))
    return grupo(f, pos, 0, esc)
def monedas(c, x, y, z, n, tipo=1, desorden=.0012):
    oro = mat('oro', (.86, .62, .25), .25, 1.0); plata = mat('plata', (.70, .70, .69), .25, 1.0); ext, inte = (oro, plata) if tipo == 1 else (plata, oro); R, h = (.01163, .00233) if tipo == 1 else (.01288, .0022)
    for i in range(n):
        p = (x + random.uniform(-desorden, desorden), y + random.uniform(-desorden, desorden), z + h * i); g = random.uniform(0, 6)
        torno([(R * .70, h * .82), (R * .92, h * .82), (R * .95, h), (R * .985, h), (R, h * .9), (R, h * .1), (R * .985, 0), (0, 0)], ext, p, (0, 0, g)); torno([(0, h * .86), (R * .70, h * .86)], inte, p)
def hoja_papel(c, pos, giro, w=.21, h=.297, lineas=13, tabla=False):
    def f():
        tinta = mat('tinta', (.16, .19, .24), .7); caja('papel', (w, h, .0012), (0, 0, .0006), mat('papel', (.86, .86, .84), .8), 0); caja('cab', (w * .34, .012, .0003), (-w * .25, h * .42, .0014), c['azul'], 0)
        for i in range(lineas):
            y = h * .33 - i * h * .052; L = w * (.80 if i % 4 != 3 else .5); caja('lin', (L, .0030, .0003), (-w * .40 + L / 2, y, .0014), tinta, 0)
            if tabla and i % 4 != 3: caja('num', (w * .11, .0032, .0004), (w * .34, y, .0015), c['azul'], 0)
    return grupo(f, pos, giro)
def boli(c, pos, giro): 
    return grupo(lambda: (cilindro('b', .0045, .115, (0, 0, .0045), c['azul'], .0008, (0, PI / 2, 0)), cilindro('b', .0047, .024, (.052, 0, .0045), c['cromo'], .0008, (0, PI / 2, 0)), torno([(.0045, 0), (.0008, .016), (0, .017)], c['cromo'], (-.0575, 0, .0045), (0, -PI / 2, 0))), pos, giro)
def calendario(c, pos, marcado=17, esc=1.0):
    """Calendario de pared, sin texto: cuadricula con un dia marcado."""
    def f():
        caja('hoja', (.30, .003, .34), (0, -.002, 0), mat('papel', (.86, .86, .84), .7), 0); caja('foto', (.30, .0034, .085), (0, -.002, .1275), mat('foto', (.03, .30, .42), .5), 0); g = mat('num', (.42, .46, .50), .7)
        for i in range(31): caja('dia', (.016, .001, .012), (-.114 + (i + 2) % 7 * .038, -.0040, .055 - (i + 2) // 7 * .045), c['rojo'] if (i + 2) % 7 == 6 else g, 0)
        i = marcado; torno([(.0185, 0), (.0215, 0), (.0215, .0008), (.0185, .0008)], c['rojo'], (-.114 + (i + 2) % 7 * .038, -.0040, .055 - (i + 2) // 7 * .045), (PI / 2, 0, 0))
        for k in range(12): torno([(.005, 0), (.0062, 0), (.0062, .0025), (.005, .0025)], c['negro'], (-.12 + k * .0218, -.004, .170), (0, PI / 2, 0))
    return grupo(f, pos, 0, esc)
def fuente(c, x, y, botella=False, vaso_=True):
    """Fuente de agua fria y caliente, de red o con botella."""
    def f():
        W, D, H = .32, .33, 1.02; fr = -D / 2; b = caja('fcuerpo', (W, D, H), (0, 0, H / 2 + .012), c['blanco'], .026, 6); h = caja('nicho', (W - .06, .30, .27), (0, fr, .775), c['negro'], .018, 5); restar(b, h)
        caja('fondon', (W - .062, .006, .27), (0, fr + .148, .775), c['negro'], .001); caja('ban', (W - .064, .150, .012), (0, fr + .072, .648), c['gris'], .004, 3)
        for i in range(9): caja('rej', (W - .10, .006, .003), (0, fr + .018 + i * .013, .656), c['acero'], .001)
        for dx, col in ((-.055, c['azul']), (.055, c['rojo'])):
            caja('gr', (.034, .055, .036), (dx, fr + .118, .868), c['gris'], .006, 4); cilindro('cano', .008, .028, (dx, fr + .100, .840), c['cromo'], .001); caja('pal', (.030, .010, .030), (dx, fr + .086, .880), col, .004, 4)
        caja('fpanel', (W - .06, .004, .055), (0, fr - .001, .960), c['negro'], .003, 3)
        for k in range(3): cilindro('pil', .004, .002, (-.03 + k * .03, fr - .004, .960), mat('pil%d' % k, ((.2, .7, 1), (.3, 1, .5), (1, .35, .2))[k], .3, emision=4), .0003, (PI / 2, 0, 0), 24)
        caja('fbajo', (W - .06, .004, .50), (0, fr - .0005, .33), mat('fb', (.58, .60, .61), .35, capa=.2), .010, 5)
        for k in range(5): caja('ranu', (.12, .002, .004), (0, fr - .003, .13 + k * .012), c['gris'], .0008)
        if vaso_: vaso(-.055, fr + .088, .659, c['agua'], .060, .030, .095); chorro_recto(-.055, fr + .100, .828, .715, .0036, c['agua'])
        if botella:
            pl = mat('agua_bot', (.55, .80, .95), .03, trans=1, ior=1.12); pf = [(.0, .40), (.10, .40), (.128, .385), (.135, .365)]
            for z in (.34, .27, .20): pf += [(.135, z), (.128, z - .008), (.128, z - .020), (.135, z - .028)]
            pf += [(.135, .12), (.125, .09), (.07, .045), (.032, .02), (.030, -.03)]; torno(pf, pl, (0, 0, H + .02)); torno([(0, .30), (.1265, .30), (.1265, .125), (.115, .092), (.06, .045), (.028, .02), (0, .02)], mat('agua_dentro', (.62, .86, .97), 0, trans=1, ior=1.33), (0, 0, H + .02))
            torno([(.09, 0), (.115, .004), (.12, .022), (.10, .034), (.05, .036)], c['gris'], (0, 0, H + .008))
        else: caja('ftapa', (W - .02, D - .02, .012), (0, 0, H + .016), c['gris'], .005, 4)
    return grupo(f, (x, y, 0))
def planta(x, y, z=0, h=.9, n=26):
    hoja = mat('hojag', (.045, .19, .05), .4, sss=.1); torno([(0, 0), (.13, 0), (.165, .30), (.170, .31), (.155, .31), (.150, .27), (0, .27)], mat('maceton', (.70, .67, .62), .7), (x, y, z))
    for i in range(n):
        a = i * 2.4 + random.uniform(-.2, .2); t = random.uniform(.12, .85); l = random.uniform(.45, .8) * h; d = Vector((math.cos(a) * math.sin(t), math.sin(a) * math.sin(t), math.cos(t))); b = Vector((x, y, z + .27)); la = d.cross(Vector((0, 0, 1))).normalized()
        rejilla('h', lambda u, v: tuple(b + d * l * u - Vector((0, 0, .30 * l * u * u * t)) + la * (v - .5) * .11 * math.sin(PI * min(1, u ** 1.4 * .97 + .03))), 18, 6, hoja)
def cartucho(pos, sucio, rot=(0, 0, 0), kind='pp'):
    """Cartucho de sedimentos nuevo (blanco) o usado (marron)."""
    m = mat('cn', (.90, .90, .87), .9, bump=.35, escala=620) if not sucio else mat('cs', (.17, .075, .025), .92, bump=.45, escala=620, color2=(.52, .30, .13), escala2=11, contraste=(.34, .68))
    if kind == 'carbon': m = mat('cc', (.025, .025, .028), .7, bump=.3, escala=620)
    def f():
        torno([(.014, .254), (.0315, .254), (.033, .252)] + [q for k in range(40) for q in ((.033, .250 - k * .0062), (.0322, .247 - k * .0062))] + [(.0315, 0), (.014, 0), (.014, .254)], m, (0, 0, 0))
    g = grupo(f, pos); g.rotation_euler = rot; return g
def charco(cx, cy, rx, ry):
    def f(u, v):
        a = u * 2 * PI; q = 1 + .30 * noise.noise(Vector((math.cos(a) * 1.3, math.sin(a) * 1.3, 4))) + .10 * noise.noise(Vector((math.cos(a) * 3.5, math.sin(a) * 3.5, 1))); k = v * q
        return (cx + rx * k * math.cos(a), cy + ry * k * math.sin(a), .0012 + .0055 * (1 - v ** 7) ** .5)
    return rejilla('charco', f, 220, 40, mat('agua_charco', (.80, .92, .97), 0, trans=1, ior=1.33))
def calculadora(c, pos, giro=0, esc=1.0):
    def f():
        caja('cal', (.078, .140, .012), (0, 0, .006), c['negro'], .004, 4); caja('pant', (.062, .024, .002), (0, .048, .0125), mat('lcd', (.42, .52, .42), .2, capa=.5), .001)
        for i in range(4): caja('dig', (.0060, .012, .0004), (.004 + i * .0072, .048, .0138), c['negro'], 0)
        for i in range(20): caja('tec', (.0115, .0115, .004), (-.024 + i % 4 * .016, .022 - i // 4 * .0175, .0135), c['azul'] if i == 19 else (c['gris'] if i % 4 == 3 or i < 4 else c['blanco']), .0014, 3)
    return grupo(f, pos, giro, esc)
def encimera_madera(): return caja('mesa', (6, 1.4, .04), (0, -.2, -.02), madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .004)
def luz_mesa(k=1.0): luz((-1.0, -.9, .9), (0, 0, .1), .45, 19 * k, (1, .96, .91)); luz((1.1, -.8, .6), (0, 0, .1), .45, 7 * k, (.88, .95, 1)); luz((0, -.4, 1.2), (0, .1, .1), .7, 6 * k); ambiente((.80, .88, .92), .30 * k)

# --- escenas ---
def inicio():
    def ex(c, Z): vaso(.13, -.50, Z, c['agua'], .098, .040, .140)
    cocina(False, ((.34, -2.35, 1.32), (.05, -.25, 1.03), 66), None)
def sal_descalcificador():
    """Descalcificador abierto y, en un mueble al lado, los formatos de sal: saco, pastillas y bloques."""
    c = comunes(); random.seed(6); habitacion(c); descalc(c, -.30, abierta=True, sal_z=.075); T = .93
    caja('mueble', (1.10, .50, T - .04), (.52, -.27, (T - .04) / 2), mat('mueble', (.055, .16, .20), .38, capa=.1), .004, 3); caja('tablero', (1.14, .54, .04), (.52, -.27, T - .02), madera('tablero', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .004, 3)
    grupo(lambda: saco(c, 0, 0), (.80, -.17, T), -.10, .80)
    # cuenco de cristal con pastillas
    vid = mat('cuenco', (.93, .97, 1), .01, trans=1, ior=1.12); x, y = .16, -.30; torno([(0, .004), (.058, .004), (.085, .030), (.104, .085), (.1065, .085), (.088, .028), (.060, 0), (0, 0)], vid, (x, y, T)); pm = pastilla(c['sal'])
    for i in range(330):
        z = random.random(); rr = (.055 + .040 * min(1, z / .6)) * (1 if z < .72 else max(.05, 1 - (z - .72) / .30)); a = random.uniform(0, 2 * PI); q = rr * math.sqrt(random.random()); objeto('p', pm, None, (x + q * math.cos(a), y + q * math.sin(a), T + .016 + z * .105), [random.uniform(0, 3) for _ in range(3)], False)
    # bloques
    for px, py, pz, g in ((.475, -.31, 0, .12), (.485, -.30, .084, -.06)): caja('bloque', (.215, .125, .082), (px, py, T + pz + .042), c['sal'], .012, 5, (0, 0, g))
    for px, py in ((.285, -.40), (.315, -.43), (.265, -.445), (.345, -.395)): objeto('p', pm, None, (px, py, T + .0078), (0, 0, random.uniform(0, 3)), False)
    luz_habitacion(1.05); luz((.2, -1.3, 2.1), (.1, -.3, 1.0), .5, 10); camara((.38, -2.50, 1.96), (.245, -.24, 1.065), 50)
def jarra_grifo_osmosis():
    """Las tres opciones en la misma encimera: filtro en la boca del grifo, grifo de osmosis y jarra."""
    def ex(c, Z):
        gx, gy, gz = -.20, -.305, Z + .192   # boca del grifo principal
        cilindro('ad', .021, .034, (gx, gy, gz + .004), c['cromo'], .003); caja('cuello', (.075, .030, .026), (gx + .032, gy, gz - .004), c['blanco'], .008, 4)
        cilindro('cuerpo', .034, .108, (gx + .082, gy, gz + .004), c['blanco'], .010); cilindro('aro', .0347, .016, (gx + .082, gy, gz - .026), c['azul'], .002); cilindro('sal', .012, .020, (gx, gy, gz - .022), c['gris'], .002)
        caja('pal', (.012, .034, .010), (gx, gy - .030, gz + .006), c['azul'], .004, 4)
        x, y = .455, -.36; vid = mat('jarra_v', (.90, .96, 1), .01, trans=1, ior=1.15); emb = mat('embudo', (.55, .78, .95), .04, trans=.88, ior=1.12)
        def jarra():
            torno([(0, 0), (.052, 0), (.056, .004), (.068, .225), (.066, .225), (.054, .007), (0, .006)], vid, (0, 0, 0))
            torno([(0, .0065), (.0537, .0072), (.0585, .098), (.0565, .0975), (0, .0972)], c['agua'], (0, 0, 0))
            torno([(.024, .128), (.030, .126), (.060, .150), (.0645, .222), (.0625, .222), (.058, .152), (.028, .130), (.024, .132)], emb, (0, 0, 0))
            cilindro('cart', .0235, .082, (0, 0, .128), c['blanco'], .006); cilindro('cart2', .0240, .014, (0, 0, .112), c['azul'], .002); cilindro('cart3', .015, .020, (0, 0, .178), c['azul'], .004)
            torno([(0, .246), (.050, .245), (.066, .239), (.0705, .230), (.0705, .220), (0, .220)], c['blanco'], (0, 0, 0)); caja('tapita', (.050, .034, .006), (-.020, 0, .247), c['azul'], .003, 4)
            tubo([(.060, 0, .222), (.112, 0, .214), (.116, 0, .120), (.108, 0, .062), (.058, 0, .050)], .0085, c['blanco'], .030, 8)
        g = grupo(jarra, (x, y, Z), -.35); g.scale = (1.12, .95, 1.0)
    cocina(False, ((.42, -2.35, 1.30), (.11, -.25, 1.035), 66), ex)
def filtros_agua():
    c = comunes(); random.seed(2); pared(azulejo('pared', (.36, .55, .60), (.78, .80, .78), .30, .10), 0, (0, 1.2)); clar = mat('agua_v', (.72, .88, .97), .02, trans=1, ior=1.15)
    for i, k in enumerate(('pp', 'carbon')):
        x = -.13 + i * .26; torno([(0, .075), (.030, .075), (.050, .068), (.066, .060), (.070, .052), (.070, .004), (.066, 0), (.05, 0)], c['azul'], (x, -.13, .86))
        for q in range(14): a = q * 2 * PI / 14; caja('ner', (.006, .012, .044), (x + .070 * math.cos(a), -.13 + .070 * math.sin(a), .888), c['azul'], .002, 2, (0, 0, a + PI / 2))
        torno([(.060, .002), (.060, -.02), (.057, -.05), (.054, -.29), (.050, -.312), (.036, -.324), (0, -.326)], clar, (x, -.13, .86)); cartucho((x, -.13, .578), False, kind=k)
        caja('so', (.05, .12, .05), (x, -.06, .915), c['acero'], .004)
    for a, b in ((-.9, -.20), (-.06, .06), (.20, .9)): tubo([(a, -.13, .895), (b, -.13, .895)], .014, c['cobre'])
    for x in (-.205, -.055, .055, .205): cilindro('rac', .020, .030, (x, -.13, .895), c['laton'], .002, (0, PI / 2, 0), 6)
    cilindro('va', .021, .06, (-.36, -.13, .895), c['laton'], .003, (0, PI / 2, 0), 6); caja('mn', (.085, .014, .018), (-.335, -.13, .930), c['azul'], .004, 4)
    luz((-1.2, -1.5, 1.7), (0, 0, .8), .6, 42, (1, .96, .9)); luz((1.4, -1.4, 1.1), (0, 0, .8), .7, 16, (.86, .94, 1)); luz((0, -1.8, .7), (0, 0, .75), 1, 7); ambiente((.9, .95, 1), .30); camara((.28, -1.95, .90), (0, -.08, .745), 72)
def oficina(botella=False, extra=None):
    c = comunes(); random.seed(6); pared(mat('pinta', (.62, .66, .66), .8)); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), madera('suelo', (.34, .21, .11), (.52, .35, .20), (1, 9, 1))); caja('rodapie', (9, .015, .10), (0, -.0075, .05), c['mate'], .003)
    caja('friso', (9, .012, .95), (0, -.006, .55), mat('friso', (.05, .20, .25), .6), .002)
    return c
def fuentes_empresas():
    c = oficina(); fuente(c, .0, -.24); planta(-.62, -.30, 0, .95); 
    # mesa con portatil
    r_ = madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)); caja('mesa', (1.3, .65, .03), (1.05, -.42, .735), r_, .004)
    for x in (.45, 1.65): 
        for y in (-.70, -.14): caja('pata', (.035, .035, .72), (x, y, .36), c['negro'], .003)
    caja('pbase', (.32, .22, .012), (.72, -.44, .757), c['acero'], .005, 3, (0, 0, .25)); caja('ppan', (.32, .008, .21), (.70, -.315, .86), c['negro'], .005, 3, (math.radians(-14), 0, .25)); vaso(.50, -.56, .75, c['agua'], .075)
    luz_habitacion(1.0); camara((.55, -3.55, 1.22), (.06, -.2, .64), 52)
def fuente_alquiler():
    c = oficina(); fuente(c, .0, -.24, True); planta(.66, -.30, 0, .85); calendario(c, (-.52, -.012, 1.16), 17, 1.15)
    caja('mesa', (.62, .45, .03), (-.62, -.30, .72), madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .004)
    for x in (-.89, -.35): caja('pata', (.03, .40, .71), (x, -.30, .355), c['negro'], .003)
    hoja_papel(c, (-.60, -.34, .735), .15); boli(c, (-.47, -.40, .736), .9)
    luz_habitacion(1.0); camara((.45, -3.7, 1.35), (-.02, -.2, .84), 52)
def mantenimiento_reparacion():
    c = comunes(); random.seed(3); habitacion(c); descalc(c, 0, abierta=True, sal_z=None); herramientas(c, (.50, -.42, 0), .25); llave(c, (.33, -.66, .006), (0, 0, .3), .30); llave(c, (.50, -.74, .006), (0, 0, .2), .22)
    lavadora(c, -.62); luz_habitacion(); camara((.62, -3.6, 1.50), (.05, -.30, .53), 44.5)
def hosteleria():
    c = comunes(); random.seed(8); pared(azulejo('pared', (.09, .16, .17), (.42, .44, .43), .15, .075), 0); m = caja('barra', (6, .70, .05), (0, -.35, -.025), madera('barra', (.26, .14, .07), (.42, .25, .13), (1.2, 16, 16)), .006); caja('bf', (6, .02, 1), (0, -.68, -.55), mat('bf', (.05, .16, .20), .4), 0)
    def cafetera():
        ac = c['acero']; caja('b', (.62, .46, .075), (0, 0, .070), ac, .012, 4); caja('t', (.62, .20, .24), (0, .13, .225), ac, .010, 4); caja('h', (.62, .46, .11), (0, 0, .395), ac, .020, 5); caja('fr', (.56, .004, .045), (0, -.231, .400), c['negro'], .004, 3); caja('bdj', (.56, .22, .006), (0, -.11, .110), c['negro'], .001)
        for i in range(22): caja('rj', (.004, .22, .004), (-.27 + i * .0257, -.11, .115), c['cromo'], .001)
        for x in (-.16, .16):
            cilindro('g', .036, .05, (x, -.12, .322), c['cromo'], .004); cilindro('p', .034, .028, (x, -.12, .284), c['cromo'], .003); tubo([(x, -.15, .284), (x + .02, -.29, .268)], .0125, c['negro']); caja('pic', (.034, .014, .016), (x, -.12, .263), c['cromo'], .004)
            for q in range(3): cilindro('bt', .007, .004, (x - .03 + q * .03, -.234, .400), c['blanco'], .001, (PI / 2, 0, 0), 32)
        for x in (-.285, .285): tubo([(x, -.20, .36), (x, -.235, .33), (x * 1.02, -.25, .20)], .0045, c['cromo'], .02)
        for i in range(9): taza((-.24 + i % 5 * .115 + (i // 5) * .05, .10 - (i // 5) * .11, .450), False)
        for x in (-.27, .27):
            for y in (-.19, .19): cilindro('pie', .018, .034, (x, y, .017), c['negro'], .002)
    def taza(p, llena=True, e=1.0):
        def f():
            torno([(0, .004), (.020, 0), (.022, .003), (.034, .030), (.0385, .058), (.0370, .059), (.0355, .057), (.031, .030), (.018, .008), (0, .007)], c['blanco'], (0, 0, 0)); tubo([(.034, 0, .046), (.056, 0, .046), (.054, 0, .020), (.030, 0, .020)], .0040, c['blanco'], .012)
            if llena: torno([(0, .048), (.0345, .048)], mat('crema', (.36, .17, .06), .5, color2=(.55, .31, .13), escala2=60), (0, 0, 0)); torno([(0, .002), (.05, .002), (.072, .010), (.073, .0115), (.050, .0045), (0, .0045)], c['blanco'], (0, 0, -.004))
        return grupo(f, p, random.uniform(-.6, .3), e)
    grupo(cafetera, (-.17, -.30, 0)); taza((.265, -.54, .004), True, 1.25); vaso(.42, -.47, 0, c['agua'], .098, .036, .135)
    # grifo de osmosis de la barra
    gx, gy = .42, -.29; cr = c['cromo']; q = .09; H = .34; torno([(0, .06), (.016, .06), (.018, .055), (.018, .006), (.028, .003), (.028, 0)], cr, (gx, gy, 0)); tubo([(gx, gy, .05), (gx, gy, H - q)] + [(gx, gy - q + q * math.cos(t), H - q + q * math.sin(t)) for t in (PI * i / 24 for i in range(1, 25))] + [(gx, gy - 2 * q, H - q - .05)], .008, cr, .001, 2); chorro_recto(gx, gy - 2 * q, H - q - .05, .096, .0052, c['agua'])
    luz((-1.4, -1.6, 1.3), (0, -.3, .2), .6, 40, (1, .92, .82)); luz((1.5, -1.5, .9), (0, -.3, .2), .6, 17, (.88, .94, 1)); luz((0, -.9, 1.4), (0, -.3, .2), .8, 12, (1, .93, .85)); ambiente((.8, .86, .9), .30); camara((.34, -2.15, .52), (.045, -.3, .185), 52)
def tamanos():
    c = comunes(); random.seed(3); habitacion(c)
    for x, e in ((-.52, .66), (0, .84), (.58, 1.06)): grupo(lambda: descalc(c, 0, False), (x, 0, 0), 0, e)
    luz_habitacion(); camara((.50, -3.8, 1.18), (.02, -.15, .575), 47)
def exposicion():
    """Escaparate de una empresa: descalcificador, osmosis y fuente."""
    c = comunes(); random.seed(3); pared(mat('pinta', (.05, .19, .25), .7)); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), madera('suelo', (.40, .27, .16), (.58, .42, .27), (1, 9, 1))); caja('tarima', (2.5, .75, .10), (0, -.40, .05), c['blanco'], .008, 4)
    grupo(lambda: descalc(c, 0, False), (-.62, -.06, .10), 0, .95); fuente(c, .66, -.32).location.z = .10
    caja('panel', (.62, .05, 1.10), (.02, -.03, .72), madera('panel', (.52, .34, .19), (.70, .50, .30), (14, 14, 1.4)), .006, 4); grupo(lambda: osmosis_equipo(c, False), (.02 + .14 * 1.22, .30, .16), 0, 1.22)
    for x in (-.62, .02, .66): cilindro('foco', .035, .07, (x, -.45, 1.50), c['negro'], .004); luz((x, -.50, 1.62), (x, -.25, .5), .10, 9, (1, .93, .84))
    luz_habitacion(.85); camara((.42, -3.85, 1.22), (.02, -.2, .665), 51)
def agua_dura_que_es():
    grifo(3); c = comunes(); cam = bpy.context.scene.camera; bpy.data.objects.remove(cam)
    s = con_cal(c['acero'], 3, (.21, .03, .10), 0, 170, 1); torno([(0, .0), (.055, 0), (.062, .004), (.066, .02), (.062, .085), (.046, .120), (.044, .122), (.044, .128), (.02, .134), (0, .134)], s, (.21, .03, 0)); cilindro('pomo', .010, .016, (.21, .03, .142), c['negro'], .003); tubo([(.255, .03, .112), (.300, .03, .118), (.306, .03, .045), (.268, .03, .032)], .0075, c['negro'], .022); tubo([(.155, .03, .055), (.125, .03, .085), (.112, .03, .108)], .0095, s, .02)
    camara((.30, -1.14, .30), (.055, 0, .130), 62, (.08, -.03, .15), 9)
def alquiler_o_compra():
    c = comunes(); random.seed(4); pared(azulejo('pared', (.80, .81, .79), (.60, .60, .57), .20, .10), .42, (0, .8)); encimera_madera()
    grupo(lambda: osmosis_equipo(c, False), (-.09 + .14 * .92, .10 + .40 * .92, -.245 * .92), 0, .92)
    hoja_papel(c, (.17, -.20, 0), -.18); boli(c, (.265, -.22, .0014), 1.0)
    for i, n in enumerate((3, 6, 10)): grupo(lambda: monedas(c, 0, 0, 0, n, 1 + i % 2), (-.235 + i * .062, -.20 - i * .02, 0), 0, 2.1)
    calendario(c, (.30, .41, .24), 9, .85); luz_mesa(1.25); camara((.14, -1.62, .60), (.02, -.05, .150), 50)
def filtros_usados():
    c = comunes(); random.seed(5); pared(azulejo('pared', (.36, .55, .60), (.78, .80, .78), .15, .075), .30, (0, .8)); encimera_madera()
    cartucho((-.115, 0, 0), True); cartucho((.02, .0, 0), False); cartucho((.135, .035, 0), False, kind='carbon')
    cartucho((-.16, -.150, .034), True, (0, PI / 2, .10)); vaso(.245, -.05, 0, c['agua'], .085, .034, .120)
    luz_mesa(); camara((.12, -1.22, .36), (.02, 0, .120), 70)
def no_gasta_sal():
    c = comunes(); random.seed(3); habitacion(c); descalc(c, 0, abierta=True, sal_z=.085); saco(c, .50, -.34); luz_habitacion(1.05); luz((0, -1.2, 2.1), (0, -.35, 1.0), .5, 9); camara((.44, -2.25, 2.36), (.09, -.24, .90), 47)
def descalcificador_o_osmosis():
    c = comunes(); random.seed(3); habitacion(c, (.62, .68, .68)); caja('zona', (2.2, .010, 2.4), (-1.13, -.005, 1.28), mat('zona', (.05, .24, .32), .6), 0)
    descalc(c, -.32, False); caja('mesa', (.60, .46, .04), (.33, -.27, .40), madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .005)
    for x in (.07, .59): caja('pata', (.04, .42, .38), (x, -.27, .19), c['negro'], .003)
    grupo(lambda: osmosis_equipo(c, False), (.33 + .14 * 1.15, .20, .42 - .245 * 1.15), 0, 1.15); grupo(lambda: deposito(c, 0), (.80, 0, -.129), 0, 1.0)
    luz_habitacion(); camara((.40, -3.6, 1.20), (.14, -.2, .585), 50)
def directa_o_deposito():
    """Los dos tipos de osmosis, sobre la misma mesa: con deposito a la izquierda y de flujo directo a la derecha."""
    c = comunes(); random.seed(3); pared(mat('pinta', (.62, .68, .68), .7)); caja('zona', (2.4, .010, 3.0), (1.42, -.005, 1.4), mat('zona', (.05, .24, .32), .6), 0)
    caja('mesa', (3.2, .62, .045), (0, -.30, .4775), madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .005); plano('suelo', 9, 6, (0, -3, 0), (0, 0, 0), madera('suelo', (.40, .27, .16), (.58, .42, .27), (1, 9, 1)))
    grupo(lambda: osmosis_equipo(c, False), (-.42 + .14, .14, .50 - .245)); grupo(lambda: deposito(c, 0), (0, .02, .50 - .131)); grupo(lambda: osmosis_directa(c, suelta=True), (.52, -.30, .50), -.42)
    luz_habitacion(1.0); luz((.9, -1.6, 1.5), (.5, -.3, .7), .5, 9); camara((.10, -3.0, 1.08), (.055, -.2, .725), 62)
def sin_sal():
    """Descalcificador con su saco de sal frente a una tuberia con imanes y un aparato de bobina."""
    c = comunes(); random.seed(3); habitacion(c); descalc(c, .42); saco(c, .84, -.34); lavadora(c, -.62); r, y, z = .021, -.12, 1.01
    tubo([(-2.6, y, z), (-.12, y, z), (-.12, y, 2.6)], r, c['cobre'], .05)
    for x in (-1.05, -.22): cilindro('m', r + .005, .035, (x, y, z), c['cobre'], .001, (0, PI / 2, 0)); caja('ab', (.012, .10, .05), (x + .03, y + .05, z), c['acero'], .002)
    # imanes abrazados al tubo
    for s, col in ((1, c['azul']), (-1, c['rojo'])): caja('iman', (.27, .115, .072), (-.84, y, z + s * .058), col, .010, 4)
    for x in (-.93, -.75): caja('brida', (.018, .121, .192), (x, y, z), c['negro'], .003)
    # aparato electronico con bobina
    caja('elec', (.22, .055, .27), (-.45, -.03, z + .26), c['blanco'], .014, 5); caja('elp', (.14, .004, .060), (-.45, -.0585, z + .31), c['negro'], .003, 3); caja('led', (.014, .002, .014), (-.45, -.0615, z + .31), mat('ledv', (.3, 1, .5), .3, emision=5), .001)
    n = 150; tubo([(-.55, -.035, z + .13), (-.55, y - .03, z + .06)] + [(-.55 + .20 * i / n, y + (r + .005) * math.cos(i * .42), z + (r + .005) * math.sin(i * .42)) for i in range(n)] + [(-.35, y - .03, z + .06), (-.35, -.035, z + .13)], .0052, c['negro'], .001, 2)
    luz_habitacion(); camara((.30, -3.3, 1.45), (-.02, -.2, .80), 38)
def pierde_agua():
    c = comunes(); random.seed(3); habitacion(c); descalc(c, 0); charco(.12, -.70, .50, .27); lavadora(c, -.62); cubo(c, (.55, -.42, 0)); 
    luz_habitacion(1.05); camara((.60, -3.45, 1.62), (.05, -.40, .465), 42.5)
def mantenimiento_descalcificador():
    c = comunes(); random.seed(3); habitacion(c); descalc(c, 0, abierta=True, sal_z=.082); saco(c, .47, -.34); saco(c, .84, -.26); calendario(c, (-.50, -.004, 1.18), 11, 1.05); cubo(c, (-.46, -.36, 0)); llave(c, (-.20, -.66, .006), (0, 0, .4)); luz_habitacion(1.05); camara((.42, -3.3, 2.05), (.05, -.2, .66), 45)
def osmosis_tira_agua():
    def ex(c, Z):
        cubo(c, (.02, -.60, .131), agua=.17, esc=.72); m = mat('manga2', (.75, .06, .04), .3, trans=.25, capa=.3)
    c = comunes(); cocina(True, ((.26, -2.65, .84), (-.02, -.30, .435), 60), ex, desague=False)
    m = mat('manga2', (.75, .06, .04), .3, trans=.25, capa=.3); tubo([(-.24, -.47, .693), (-.36, -.56, .66), (-.30, -.64, .47), (-.06, -.61, .43), (.01, -.60, .40), (.012, -.60, .372)], .0055, m, .06); chorro_recto(.012, -.60, .372, .256, .0040, mat('agua_ch', (.95, .99, 1), 0, trans=1, ior=1.33))
def precio():
    c = comunes(); random.seed(4); habitacion(c); descalc(c, -.18); caja('mesa', (1.0, .50, .035), (.55, -.62, .70), madera('mesa', (.42, .25, .12), (.62, .42, .24), (1.2, 16, 16)), .005)
    for x in (.10, 1.0): caja('pata', (.035, .45, .68), (x, -.62, .34), c['negro'], .003)
    Z = .7185; hoja_papel(c, (.36, -.70, Z), -.12, tabla=True); calculadora(c, (.57, -.70, Z), -.2, 1.25); boli(c, (.225, -.74, Z), 1.2)
    for i, n in enumerate((4, 8, 13)): grupo(lambda: monedas(c, 0, 0, 0, n, 1 + i % 2), (.28 + i * .060, -.50, Z), 0, 2.0)
    luz_habitacion(); luz((.3, -1.6, 1.7), (.4, -.6, .7), .4, 9); camara((.56, -2.55, 1.50), (.14, -.4, .815), 54)

def medir_dureza():
    """Vaso de agua, tiras reactivas y carta de colores."""
    c = comunes(); random.seed(5); pared(azulejo('pared', (.36, .55, .60), (.78, .80, .78), .15, .075), .30, (0, .8)); encimera_madera(); pap = mat('papel', (.88, .88, .86), .6)
    cols = [mat('t%d' % i, q, .6) for i, q in enumerate(((.05, .36, .16), (.42, .50, .07), (.78, .40, .04), (.62, .07, .04)))]
    vaso(.0, .02, 0, c['agua'], .118, .046, .155)
    def tira(pos, rot, k):
        def f():
            caja('tira', (.0075, .110, .0010), (0, 0, 0), pap, 0)
            for i in range(3): caja('rc', (.0070, .0070, .0008), (0, .047 - i * .011, .0008), cols[k if i < 2 else max(0, k - 1)], 0)
        g = grupo(f, pos); g.rotation_euler = rot; return g
    def carta():
        caja('carta', (.150, .105, .0016), (0, 0, .0008), pap, 0)
        for i, m in enumerate(cols): caja('mu', (.027, .040, .0008), (-.051 + i * .034, .012, .0018), m, 0); caja('ra', (.018, .003, .0004), (-.051 + i * .034, -.022, .0018), c['gris'], 0)
        caja('ra', (.12, .004, .0004), (0, .043, .0018), c['azul'], 0)
    grupo(carta, (.128, -.105, 0), -.18); tira((-.080, -.110, .0012), (0, 0, -1.05), 2); tira((-.050, -.150, .0012), (0, 0, -1.2), 1)
    torno([(0, 0), (.021, 0), (.022, .002), (.022, .078), (.0215, .080), (0, .080)], c['blanco'], (-.125, .03, 0)); torno([(.0222, .018), (.0224, .019), (.0224, .058), (.0222, .059)], c['azul'], (-.125, .03, 0)); torno([(.023, .080), (.0235, .082), (.0235, .098), (.022, .100), (0, .100)], c['azul'], (-.125, .03, 0))
    luz_mesa(); camara((.12, -1.02, .42), (.012, -.02, .064), 70)

WEB = {'inicio': inicio, 'descalcificadores': lavadero, 'osmosis-inversa': cocina, 'filtros-agua': filtros_agua, 'fuentes-agua-empresas': fuentes_empresas, 'mantenimiento-reparacion': mantenimiento_reparacion,
       'osmosis-hosteleria': hosteleria, 'calculadora-descalcificador': tamanos, 'dureza-agua': medir_dureza, 'dureza-blanda': lambda: grifo(0), 'dureza-media': lambda: grifo(1), 'dureza-dura': lambda: grifo(2), 'dureza-muy-dura': lambda: grifo(3),
       'empresas': exposicion, 'agua-dura-que-es': agua_dura_que_es, 'alquiler-o-compra-osmosis': alquiler_o_compra, 'cada-cuanto-cambiar-filtros-osmosis': filtros_usados, 'descalcificador-no-gasta-sal': no_gasta_sal,
       'descalcificador-o-osmosis': descalcificador_o_osmosis, 'flujo-directo': lambda: cocina('directa', ((.30, -3.10, 1.00), (.02, -.25, .580), 52)), 'osmosis-flujo-directo-o-deposito': directa_o_deposito, 'descalcificador-pierde-agua': pierde_agua, 'descalcificador-sin-sal': sin_sal, 'fuente-agua-oficina-alquiler': fuente_alquiler, 'mantenimiento-descalcificador': mantenimiento_descalcificador,
       'osmosis-no-para-de-tirar-agua': osmosis_tira_agua, 'precio-descalcificador': precio, 'jarra-filtro-grifo-u-osmosis': jarra_grifo_osmosis, 'sal-para-descalcificador': sal_descalcificador}
if __name__ == '__main__':
    ancho, muestras, hilos = map(int, sys.argv[1:4])
    for nombre in sys.argv[4:] or WEB:
        try:
            limpiar(); t = time.time(); WEB[nombre](); e = round(time.time() - t, 1)
            renderizar(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'out', nombre + '.png'), ancho, muestras, hilos); print('OK', nombre, e, round(time.time() - t, 1), flush=True)
        except Exception as x:
            import traceback; print('FALLO', nombre, repr(x), traceback.format_exc().splitlines()[-3:], flush=True)
