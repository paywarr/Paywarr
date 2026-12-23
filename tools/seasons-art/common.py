import bpy, bmesh, math, random, sys, os
from mathutils import Vector, Matrix, noise
D=bpy.data
R=os.path.dirname(os.path.abspath(__file__))
def start(w,h,samples,scale=1.0):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s=bpy.context.scene; s.render.engine='CYCLES'; c=s.cycles
    c.device='CPU'; c.samples=samples; c.use_adaptive_sampling=True; c.adaptive_threshold=.02; c.use_denoising=True; c.denoiser='OPENIMAGEDENOISE'
    c.max_bounces=10; c.glossy_bounces=6; c.transmission_bounces=8; c.sample_clamp_indirect=6; c.caustics_reflective=False; c.caustics_refractive=False
    s.render.threads_mode='FIXED'; s.render.threads=12; s.render.resolution_x=int(w*scale); s.render.resolution_y=int(h*scale)
    s.view_settings.view_transform='AgX'; s.view_settings.look='AgX - Medium High Contrast'; s.render.image_settings.file_format='PNG'
    return s
def link(o): bpy.context.scene.collection.objects.link(o); return o
def mat(name,color=(1,1,1),rough=.4,metal=0,coat=0,coat_rough=.03,emit=None,strength=0,transmission=0,ior=1.5,sheen=0,sheen_tint=(1,1,1),aniso=0):
    m=D.materials.new(name); m.use_nodes=True; b=m.node_tree.nodes['Principled BSDF']; i=b.inputs
    i['Base Color'].default_value=(*color,1); i['Roughness'].default_value=rough; i['Metallic'].default_value=metal; i['Coat Weight'].default_value=coat; i['Coat Roughness'].default_value=coat_rough
    i['Transmission Weight'].default_value=transmission; i['IOR'].default_value=ior; i['Sheen Weight'].default_value=sheen; i['Sheen Tint'].default_value=(*sheen_tint,1); i['Anisotropic'].default_value=aniso
    if emit: i['Emission Color'].default_value=(*emit,1); i['Emission Strength'].default_value=strength
    return m
def bsdf(m): return m.node_tree.nodes['Principled BSDF']
def node(m,t,**k):
    n=m.node_tree.nodes.new(t)
    for a,v in k.items(): setattr(n,a,v)
    return n
def wire(m,a,b): m.node_tree.links.new(a,b)
def tex(m,name,scale=1,tint=None,nor=.6,coord='Object',rot=(0,0,0),rough=True):
    tc=node(m,'ShaderNodeTexCoord'); mp=node(m,'ShaderNodeMapping'); mp.inputs['Scale'].default_value=(scale,)*3; mp.inputs['Rotation'].default_value=rot; wire(m,tc.outputs[coord],mp.inputs[0])
    def img(kind,cs):
        n=node(m,'ShaderNodeTexImage',projection='BOX',projection_blend=.2); n.image=D.images.load(f'{R}/tex/{name}_{kind}.jpg',check_existing=True); n.image.colorspace_settings.name=cs; wire(m,mp.outputs[0],n.inputs[0]); return n
    d=img('diff','sRGB'); out=d.outputs[0]
    if tint:
        x=node(m,'ShaderNodeMix',data_type='RGBA',blend_type='MULTIPLY'); x.inputs[0].default_value=1; wire(m,out,x.inputs[6]); x.inputs[7].default_value=(*tint,1); out=x.outputs[2]
    wire(m,out,bsdf(m).inputs['Base Color'])
    if rough: wire(m,img('rough','Non-Color').outputs[0],bsdf(m).inputs['Roughness'])
    if nor: nm=node(m,'ShaderNodeNormalMap'); nm.inputs[0].default_value=nor; wire(m,img('nor','Non-Color').outputs[0],nm.inputs[1]); wire(m,nm.outputs[0],bsdf(m).inputs['Normal'])
    return mp
def noisy(m,scale,dist,detail=6,lo=None,hi=None):
    """bump from noise; optionally roughness from the same noise"""
    n=node(m,'ShaderNodeTexNoise'); n.inputs['Scale'].default_value=scale; n.inputs['Detail'].default_value=detail; tc=node(m,'ShaderNodeTexCoord'); wire(m,tc.outputs['Object'],n.inputs[0])
    if dist: b=node(m,'ShaderNodeBump'); b.inputs['Distance'].default_value=dist; wire(m,n.outputs[0],b.inputs['Height']); wire(m,b.outputs[0],bsdf(m).inputs['Normal'])
    if lo is not None: r=node(m,'ShaderNodeMapRange'); r.inputs[3].default_value=lo; r.inputs[4].default_value=hi; wire(m,n.outputs[0],r.inputs[0]); wire(m,r.outputs[0],bsdf(m).inputs['Roughness'])
def box(name,x,y,z,w,d,h,m,bevel=.004,seg=3):
    """x,y,z: centre"""
    bm=bmesh.new(); bmesh.ops.create_cube(bm,size=1); bmesh.ops.scale(bm,vec=(w,d,h),verts=bm.verts)
    if bevel: bmesh.ops.bevel(bm,geom=bm.edges[:],offset=bevel,segments=seg,profile=.5,affect='EDGES')
    return done(bm,name,m,(x,y,z))
def done(bm,name,m,loc=(0,0,0),smooth=True):
    me=D.meshes.new(name); bm.to_mesh(me); bm.free(); o=link(D.objects.new(name,me)); o.location=loc
    if m: me.materials.append(m)
    if smooth:
        for p in me.polygons: p.use_smooth=True
        me.set_sharp_from_angle(angle=math.radians(35))
    return o
def lathe(name,prof,m,n=96,loc=(0,0,0),a0=0,a1=2*math.pi):
    """prof: [(r,z)] from the bottom up"""
    bm=bmesh.new(); full=abs(a1-a0-2*math.pi)<1e-6; cols=n if full else n+1; rings=[]
    for i in range(cols):
        a=a0+(a1-a0)*i/n; rings.append([bm.verts.new((r*math.cos(a),r*math.sin(a),z)) for r,z in prof])
    for i in range(n if full else n):
        A,B=rings[i],rings[(i+1)%cols]
        for j in range(len(prof)-1):
            try: bm.faces.new((A[j],B[j],B[j+1],A[j+1]))
            except ValueError: pass
    bmesh.ops.remove_doubles(bm,verts=bm.verts,dist=1e-6); bmesh.ops.recalc_face_normals(bm,faces=bm.faces)
    return done(bm,name,m,loc)
def curve(name,pts,m,r=.01,closed=False,smooth=True,res=6,tilt=None):
    c=D.curves.new(name,'CURVE'); c.dimensions='3D'; c.bevel_depth=r; c.bevel_resolution=res; s=c.splines.new('NURBS' if smooth else 'POLY'); s.points.add(len(pts)-1)
    for p,q in zip(s.points,pts): p.co=(*q,1)
    s.use_cyclic_u=closed; s.use_endpoint_u=True; s.order_u=4 if smooth else 2; s.resolution_u=8
    o=link(D.objects.new(name,c)); c.materials.append(m); return o
def text(s,m,size,loc,rot=(math.pi/2,0,0),depth=.002,font='bodoni',align='CENTER'):
    c=D.curves.new('t','FONT'); c.body=str(s); c.size=size; c.extrude=depth; c.bevel_depth=depth*.35; c.align_x=align; c.align_y='CENTER'; c.font=D.fonts.load(f'{R}/fonts/{font}.ttf',check_existing=True); c.materials.append(m)
    o=link(D.objects.new('t',c)); o.location=loc; o.rotation_euler=rot; return o
def area(loc,target,size,power,color=(1,1,1),size_y=None,spread=None):
    l=D.lights.new('a','AREA'); l.energy=power; l.color=color; l.size=size
    if size_y: l.shape='RECTANGLE'; l.size_y=size_y
    if spread: l.spread=spread
    o=link(D.objects.new('a',l)); o.location=loc; o.rotation_euler=(Vector(target)-Vector(loc)).to_track_quat('-Z','Y').to_euler(); return o
def point(loc,power,color=(1,.55,.22),r=.02):
    l=D.lights.new('p','POINT'); l.energy=power; l.color=color; l.shadow_soft_size=r; o=link(D.objects.new('p',l)); o.location=loc; return o
def cam(loc,target,lens=50,fstop=None,focus=None,shift=(0,0)):
    c=D.cameras.new('c'); c.lens=lens; c.shift_x,c.shift_y=shift; o=link(D.objects.new('c',c)); o.location=loc; o.rotation_euler=(Vector(target)-Vector(loc)).to_track_quat('-Z','Y').to_euler()
    if fstop: c.dof.use_dof=True; c.dof.aperture_fstop=fstop; c.dof.focus_distance=(Vector(focus or target)-Vector(loc)).length
    bpy.context.scene.camera=o; return o
def world(color=(0,0,0),strength=1,hdr=None,rot=0):
    w=D.worlds.new('w'); bpy.context.scene.world=w; w.use_nodes=True; b=w.node_tree.nodes['Background']; b.inputs[0].default_value=(*color,1); b.inputs[1].default_value=strength
    if hdr:
        n=w.node_tree.nodes; e=n.new('ShaderNodeTexEnvironment'); e.image=D.images.load(f'{R}/hdr/{hdr}.hdr'); mp=n.new('ShaderNodeMapping'); tc=n.new('ShaderNodeTexCoord'); mp.inputs['Rotation'].default_value=(0,0,rot); l=w.node_tree.links; l.new(tc.outputs['Generated'],mp.inputs[0]); l.new(mp.outputs[0],e.inputs[0]); l.new(e.outputs[0],b.inputs[0])
def gltf(name):
    old=set(D.objects); bpy.ops.import_scene.gltf(filepath=f'{R}/mod/{name}/{name}.gltf'); return [o for o in D.objects if o not in old]
def inst(o,loc,scale=1,rz=0,rot=None):
    n=link(D.objects.new(o.name+'_i',o.data)); n.location=loc; n.scale=(scale,)*3; n.rotation_mode='XYZ'; n.rotation_euler=rot or (0,0,rz); return n
def glow(s,threshold=1.2,size=.6,strength=.6):
    """bloom in the compositor"""
    try:
        t=D.node_groups.new('comp','CompositorNodeTree'); s.compositing_node_group=t; t.interface.new_socket('Image',in_out='OUTPUT',socket_type='NodeSocketColor')
        rl=t.nodes.new('CompositorNodeRLayers'); g=t.nodes.new('CompositorNodeGlare'); out=t.nodes.new('NodeGroupOutput')
        g.inputs['Type'].default_value='Bloom'; g.inputs['Threshold'].default_value=threshold; g.inputs['Size'].default_value=size; g.inputs['Strength'].default_value=strength
        t.links.new(rl.outputs[0],g.inputs[0]); t.links.new(g.outputs[0],out.inputs[0])
    except Exception as e: print('no glow',e)
def go(s,name): s.render.filepath=f'{R}/out/{name}.png'; bpy.ops.render.render(write_still=True); print('SAVED',name)
