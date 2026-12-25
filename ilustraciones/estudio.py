"""Estudio fotografico: materiales, luces, camara y piezas comunes de las ilustraciones (Blender/Cycles)."""
import bpy, math, random
from mathutils import Vector, Matrix, noise

def limpiar():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    return bpy.context.scene

def mat(nombre, color, rug=0.5, metal=0.0, trans=0.0, ior=1.5, capa=0.0, sss=0.0, bump=0.0, escala=50.0, color2=None, escala2=3.0, emision=0.0, contraste=(0.35, 0.65)):
    m = bpy.data.materials.new(nombre); m.use_nodes = True
    n, l = m.node_tree.nodes, m.node_tree.links
    b = next(x for x in n if x.type == 'BSDF_PRINCIPLED')
    b.inputs['Base Color'].default_value = (*color, 1); b.inputs['Roughness'].default_value = rug
    b.inputs['Metallic'].default_value = metal; b.inputs['Transmission Weight'].default_value = trans
    b.inputs['IOR'].default_value = ior; b.inputs['Coat Weight'].default_value = capa; b.inputs['Coat Roughness'].default_value = 0.06
    if sss:
        b.inputs['Subsurface Weight'].default_value = sss; b.inputs['Subsurface Radius'].default_value = (1, .5, .25); b.inputs['Subsurface Scale'].default_value = 0.02
    if emision:
        b.inputs['Emission Color'].default_value = (*color, 1); b.inputs['Emission Strength'].default_value = emision
    co = n.new('ShaderNodeTexCoord')
    if color2:
        t = n.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = escala2; t.inputs['Detail'].default_value = 10; t.inputs['Roughness'].default_value = .65
        r = n.new('ShaderNodeValToRGB'); r.color_ramp.elements[0].position, r.color_ramp.elements[1].position = contraste
        r.color_ramp.elements[0].color = (*color, 1); r.color_ramp.elements[1].color = (*color2, 1)
        l.new(co.outputs['Object'], t.inputs['Vector']); l.new(t.outputs['Fac'], r.inputs['Fac']); l.new(r.outputs['Color'], b.inputs['Base Color'])
    if bump:
        t = n.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = escala; t.inputs['Detail'].default_value = 8
        k = n.new('ShaderNodeBump'); k.inputs['Strength'].default_value = bump; k.inputs['Distance'].default_value = 0.01
        l.new(co.outputs['Object'], t.inputs['Vector']); l.new(t.outputs['Fac'], k.inputs['Height']); l.new(k.outputs['Normal'], b.inputs['Normal'])
    return m

def objeto(nombre, malla, material=None, pos=(0, 0, 0), rot=(0, 0, 0), suave=True):
    o = bpy.data.objects.new(nombre, malla); bpy.context.collection.objects.link(o)
    o.location = pos; o.rotation_euler = rot
    if material and not malla.materials: malla.materials.append(material)
    if suave and malla.polygons: malla.polygons.foreach_set('use_smooth', [True] * len(malla.polygons))
    return o

def rejilla(nombre, f, nu, nv, material=None, cerrar=False, uv=None, **k):
    """Superficie parametrica f(u, v) con u, v en 0..1"""
    vs = [f(i / nu, j / nv) for i in range(nu + 1) for j in range(nv + 1)]; w = nv + 1
    fs = [(i * w + j, (i + 1) * w + j, (i + 1) * w + j + 1, i * w + j + 1) for i in range(nu) for j in range(nv)]
    m = bpy.data.meshes.new(nombre); m.from_pydata(vs, [], fs)
    if uv:
        capa = m.uv_layers.new(name='uv'); d = []
        for p in m.polygons:
            for vi in p.vertices: d += uv(vi // w / nu, vi % w / nv)
        capa.data.foreach_set('uv', d)
    return objeto(nombre, m, material, **k)

def capa(nombre, re, ri, a0, a1, z0, z1, material, nt=96, nz=60, **k):
    """Solido de revolucion hueco y cortado: radios exterior e interior como funciones de (angulo, z)."""
    fe = re if callable(re) else lambda a, z: re
    fi = ri if callable(ri) else lambda a, z: ri
    P = lambda r, a, z: (r * math.cos(a), r * math.sin(a), z)
    A = lambda u: a0 + (a1 - a0) * u; Z = lambda v: z0 + (z1 - z0) * v
    partes = [
        rejilla(nombre + 'e', lambda u, v: P(fe(A(u), Z(v)), A(u), Z(v)), nt, nz, material),
        rejilla(nombre + 'i', lambda u, v: P(fi(A(1 - u), Z(v)), A(1 - u), Z(v)), nt, nz, material),
        rejilla(nombre + 'b', lambda u, v: P(fi(A(u), z0) + (fe(A(u), z0) - fi(A(u), z0)) * v, A(u), z0), nt, 6, material),
        rejilla(nombre + 't', lambda u, v: P(fi(A(1 - u), z1) + (fe(A(1 - u), z1) - fi(A(1 - u), z1)) * v, A(1 - u), z1), nt, 6, material)]
    if a1 - a0 < 2 * math.pi - 1e-4:
        for s, a in (('c', a0), ('d', a1)):
            partes.append(rejilla(nombre + s, lambda u, v, a=a: P(fi(a, Z(v)) + (fe(a, Z(v)) - fi(a, Z(v))) * u, a, Z(v)), 6, nz, material))
    g = bpy.data.objects.new(nombre, None); bpy.context.collection.objects.link(g)
    for p in partes: p.parent = g
    g.location = k.get('pos', (0, 0, 0)); g.rotation_euler = k.get('rot', (0, 0, 0))
    return g

def bisel(o, ancho, seg=4):
    b = o.modifiers.new('bisel', 'BEVEL'); b.width = ancho; b.segments = seg; b.limit_method = 'ANGLE'; b.harden_normals = False
    return o

def caja(nombre, tam, pos, material, r=0.01, seg=5, rot=(0, 0, 0)):
    x, y, z = (t / 2 for t in tam)
    m = bpy.data.meshes.new(nombre)
    m.from_pydata([(-x, -y, -z), (x, -y, -z), (x, y, -z), (-x, y, -z), (-x, -y, z), (x, -y, z), (x, y, z), (-x, y, z)], [],
                  [(0, 3, 2, 1), (4, 5, 6, 7), (0, 1, 5, 4), (1, 2, 6, 5), (2, 3, 7, 6), (3, 0, 4, 7)])
    o = objeto(nombre, m, material, pos, rot)
    return bisel(o, r, seg) if r else o

def cilindro(nombre, r, alto, pos, material, bis=0.0, rot=(0, 0, 0), lados=64):
    import bmesh
    bm = bmesh.new(); bmesh.ops.create_cone(bm, cap_ends=True, segments=lados, radius1=r, radius2=r, depth=alto)
    m = bpy.data.meshes.new(nombre); bm.to_mesh(m); bm.free()
    o = objeto(nombre, m, material, pos, rot)
    return bisel(o, bis or r * 0.01, 3)

def esfera(nombre, r, material, sub=3):
    import bmesh
    bm = bmesh.new(); bmesh.ops.create_icosphere(bm, subdivisions=sub, radius=r)
    m = bpy.data.meshes.new(nombre); bm.to_mesh(m); bm.free(); m.materials.append(material)
    m.polygons.foreach_set('use_smooth', [True] * len(m.polygons))
    return m

def restar(o, *cortes):
    for c in cortes:
        b = o.modifiers.new('corte', 'BOOLEAN'); b.operation = 'DIFFERENCE'; b.object = c; b.solver = 'EXACT'
        c.hide_render = True; c.hide_viewport = True
    return o

def fondo(color, suelo_rug=0.45, y=3.0, z=0.0, bump=0.0):
    """Ciclorama: suelo que sube en curva, como en un plato de fotografia."""
    R = 1.5
    def f(u, v):
        s = u * 12
        if s < 7: return (-14 + 28 * v, y - R - 7 + s, z)
        t = (s - 7) / R
        if t < math.pi / 2: return (-14 + 28 * v, y - R + R * math.sin(t), z + R - R * math.cos(t))
        return (-14 + 28 * v, y, z + R + (s - 7 - R * math.pi / 2) * 3)
    return rejilla('fondo', f, 120, 2, mat('fondo', color, suelo_rug, bump=bump, escala=30))

def luz(pos, hacia, tam, potencia, color=(1, 1, 1), alto=None):
    d = bpy.data.lights.new('luz', 'AREA'); d.energy = potencia; d.color = color; d.size = tam
    if alto: d.shape = 'RECTANGLE'; d.size_y = alto
    o = bpy.data.objects.new('luz', d); bpy.context.collection.objects.link(o); o.location = pos
    o.rotation_euler = (Vector(hacia) - Vector(pos)).to_track_quat('-Z', 'Y').to_euler()
    return o

def camara(pos, hacia, lente=70, foco=None, f=5.6):
    d = bpy.data.cameras.new('cam'); d.lens = lente; d.clip_start = 0.01
    o = bpy.data.objects.new('cam', d); bpy.context.collection.objects.link(o); o.location = pos
    o.rotation_euler = (Vector(hacia) - Vector(pos)).to_track_quat('-Z', 'Y').to_euler()
    if foco: d.dof.use_dof = True; d.dof.focus_distance = (Vector(foco) - Vector(pos)).length; d.dof.aperture_fstop = f
    bpy.context.scene.camera = o

def ambiente(color=(0.5, 0.6, 0.7), fuerza=0.25):
    w = bpy.data.worlds.new('w'); bpy.context.scene.world = w; w.use_nodes = True
    b = next(x for x in w.node_tree.nodes if x.type == 'BACKGROUND')
    b.inputs[0].default_value = (*color, 1); b.inputs[1].default_value = fuerza

def renderizar(salida, ancho=1200, muestras=96, hilos=0, exposicion=0.32, proporcion=630 / 1200):
    for o in bpy.data.objects:  # el agua no proyecta sombra opaca
        if o.type == 'MESH' and o.data.materials and o.data.materials[0] and o.data.materials[0].name.startswith('agua'): o.visible_shadow = False
    s = bpy.context.scene; s.render.engine = 'CYCLES'; c = s.cycles
    c.device = 'CPU'; c.samples = muestras; c.use_denoising = True; c.use_adaptive_sampling = True; c.adaptive_threshold = 0.03
    c.max_bounces = 10; c.transmission_bounces = 8; c.caustics_refractive = False; c.caustics_reflective = False; c.sample_clamp_indirect = 4
    if hilos: s.render.threads_mode = 'FIXED'; s.render.threads = hilos
    s.render.resolution_x = ancho; s.render.resolution_y = round(ancho * proporcion); s.render.resolution_percentage = 100
    s.view_settings.view_transform = 'AgX'; s.view_settings.look = 'AgX - Medium High Contrast'; s.view_settings.exposure = exposicion
    s.render.image_settings.file_format = 'PNG'; s.render.filepath = salida
    bpy.ops.render.render(write_still=True)

def asentar(objetos, fijos, pasos=70):
    """Deja caer los objetos con fisica real para que se amontonen de forma natural."""
    s = bpy.context.scene; vl = bpy.context.view_layer
    bpy.ops.rigidbody.world_add(); s.rigidbody_world.time_scale = 1.0; s.rigidbody_world.substeps_per_frame = 6
    for lista, tipo, forma in ((objetos, 'ACTIVE', 'CYLINDER'), (fijos, 'PASSIVE', 'BOX')):
        bpy.ops.object.select_all(action='DESELECT')
        for o in lista: o.select_set(True)
        vl.objects.active = lista[0]; bpy.ops.rigidbody.objects_add(type=tipo)
        for o in lista:
            o.rigid_body.collision_shape = forma; o.rigid_body.friction = .6; o.rigid_body.use_margin = True; o.rigid_body.collision_margin = 0.0005
    s.rigidbody_world.point_cache.frame_end = pasos + 5
    for f in range(1, pasos + 1): s.frame_set(f)
    dg = bpy.context.evaluated_depsgraph_get(); ms = [o.evaluated_get(dg).matrix_world.copy() for o in objetos]
    bpy.ops.rigidbody.world_remove()
    for o, m in zip(objetos, ms): o.matrix_world = m
