import sys,os; sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)))
from common import *
# front on, 4 wide by 5 high; the opening is 2.3 wide. Two pictures a door: what stands, and the leaf that swings.
which=sys.argv[-2]; q=int(sys.argv[-1])
T={ # metal, leaf, second leaf colour, light
 'sun':((1,.66,.24),(.015,.03,.12),(.03,.06,.22),(1,.62,.2)),'ice':((.75,.86,1),(.02,.13,.25),(.05,.26,.42),(.35,.8,1)),
 'fir':((1,.70,.30),(.004,.09,.05),(.01,.17,.09),(.4,1,.55)),'wine':((1,.62,.28),(.16,.006,.02),(.30,.012,.035),(1,.32,.25)),
 'plum':((1,.62,.48),(.07,.012,.16),(.14,.03,.30),(.78,.4,1)),'teal':((.95,.50,.28),(.004,.10,.12),(.012,.19,.21),(.25,1,.9)),
 'pearl':((1,.72,.36),(.62,.58,.55),(.80,.74,.68),(1,.8,.5)),'night':((.55,.62,.85),(.012,.014,.03),(.03,.035,.07),(.45,.6,1))}
# day: opening, theme, leaf work, emblem, frame
DOORS={1:('round','fir','planks','anchor','pillar'),2:('point','ice','lattice','fish','step'),3:('flat','wine','rays','cup','scroll'),4:('ogee','sun','scales','mitten','pillar'),5:('round','plum','chevron','cone','step'),6:('cut','teal','rings','moon','scroll'),
7:('point','wine','planks','heart','pillar'),8:('flat','pearl','lattice','candle','step'),9:('ogee','fir','chevron','tree','scroll'),10:('cut','sun','rays','bell','pillar'),11:('round','ice','scales','bird','scroll'),12:('point','plum','rings','drum','step'),
13:('flat','teal','rays','sun','pillar'),14:('ogee','wine','lattice','apple','step'),15:('cut','night','planks','skate','scroll'),16:('round','ice','rings','flake','step'),17:('point','pearl','chevron','bow','pillar'),18:('flat','sun','scales','key','scroll'),
19:('ogee','night','rays','lantern','pillar'),20:('cut','fir','lattice','horn','step'),21:('round','wine','chevron','flame','scroll'),22:('point','sun','rings','crown','pillar'),23:('ogee','teal','planks','gift','step'),24:('point','sun','eve','star','eve')}
W=1.15; B=-2.2
def shape(k,o=0,n=20):
    """the outline of the opening, from the lower left round to the lower right, grown by o"""
    w=W+o; b=B-o*.0; P=[]
    if k=='round': y=.75; P=[(-w*math.cos(t),y+w*math.sin(t)) for t in [math.pi*i/(2*n) for i in range(2*n+1)]]
    elif k=='point':
        y=.13; r=2*w*.94; cx=w-r; h=math.sqrt(r*r-cx*cx); a=math.atan2(h,-cx)
        L=[(-(cx+r*math.cos(t)),y+r*math.sin(t)) for t in [a*i/n for i in range(n+1)]]; P=L+[(-x,yy) for x,yy in L[::-1][1:]]
    elif k=='ogee':
        y=.65; L=[]
        for i in range(n+1): t=i/n; x=-w*(1-t)**.62 if t<1 else 0; L.append((-w*(math.cos(t*math.pi/2)**.75 if t<1 else 0),y+(1.02+o*.95)*(.62*math.sin(t*math.pi/2)+.38*t**5)*1.1))
        P=L+[(-x,yy) for x,yy in L[::-1][1:]]
    elif k=='cut': c=.55; y=1.75+o; P=[(-w,y-c-o*.4),(-w+c,y),(w-c,y),(w,y-c-o*.4)]
    else:
        c=.26; y=1.62+o; P=[(-w,y-c)]+[(-w+c-c*math.cos(t),y-c+c*math.sin(t)) for t in [math.pi/2*i/8 for i in range(1,9)]]; P+=[(-x,yy) for x,yy in P[::-1]]
    return [(-w,b)]+P+[(w,b)]
def slab(name,pts,m,z0,z1,bev=.03,hole=None):
    c=D.curves.new(name,'CURVE'); c.dimensions='2D'; c.fill_mode='BOTH'; c.extrude=max(.0005,(z1-z0)/2-bev); c.bevel_depth=bev; c.bevel_resolution=3; c.offset=-bev
    for p in [pts]+([hole] if hole else []):
        s_=c.splines.new('POLY'); s_.points.add(len(p)-1); s_.use_cyclic_u=True
        for a,b_ in zip(s_.points,p): a.co=(b_[0],b_[1],0,1)
    o=link(D.objects.new(name,c)); c.materials.append(m); o.location=(0,0,(z0+z1)/2); return o
def rail(pts,m,r,z,closed=False): return curve('rail',[(x,y,z) for x,y in pts],m,r,closed,False,4)
def gem(x,y,z,r,m,sq=1.0):
    bm=bmesh.new(); k=8; a=[bm.verts.new((r*math.cos(2*math.pi*(i+.5)/k),r*sq*math.sin(2*math.pi*(i+.5)/k),0)) for i in range(k)]; b=[bm.verts.new((r*.58*math.cos(2*math.pi*(i+.5)/k),r*.58*sq*math.sin(2*math.pi*(i+.5)/k),r*.5)) for i in range(k)]; bm.faces.new(b)
    for i in range(k): bm.faces.new((a[i],a[(i+1)%k],b[(i+1)%k],b[i]))
    return done(bm,'gem',m,(x,y,z),False)
def emblem(n,size,m,z,depth,bev,y=0):
    old=set(D.objects); bpy.ops.import_curve.svg(filepath=f'{R}/cuts/{n}.svg'); new=[o for o in D.objects if o not in old]
    pts=[]; e=link(D.objects.new('em',None))
    for o in new: o.data.materials.clear(); o.data.materials.append(m); o.data.dimensions='2D'; o.data.fill_mode='BOTH'
    bpy.context.view_layer.update()
    for o in new: pts+=[o.matrix_world@Vector(c) for c in o.bound_box]
    x0,x1=min(p.x for p in pts),max(p.x for p in pts); y0,y1=min(p.y for p in pts),max(p.y for p in pts); k=size/max(x1-x0,y1-y0)
    for o in new: o.data.extrude=depth/k; o.data.bevel_depth=bev/k; o.data.bevel_resolution=3; o.parent=e
    e.scale=(k,)*3; e.location=(-(x0+x1)/2*k,y-(y0+y1)/2*k,z); return e
def scene(w,h):
    s=start(w,h,q); s.render.film_transparent=True; s.render.image_settings.color_mode='RGBA'; s.view_settings.look='AgX - High Contrast'; s.view_settings.exposure=.35
    c=D.cameras.new('c'); c.type='ORTHO'; c.ortho_scale=float(__import__('os').environ.get('ORTHO',5.42)); o=link(D.objects.new('c',c)); o.location=(0,float(__import__('os').environ.get('CY',.10)),12); s.camera=o
    world(strength=.35,hdr='studio_small_09',rot=.9); area((-3.4,4.2,5.5),(0,.2,0),1.6,420,(1,.86,.68)); area((4.6,1.5,3.2),(0,0,0),1.2,170,(.45,.62,1)); area((0,-5.5,3.5),(0,-.6,0),2.5,70,(.7,.6,1)); return s
def snowcap(pts,snow,seed):
    r=random.Random(seed); made=[]
    for i in range(len(pts)-1):
        (x0,y0),(x1,y1)=pts[i],pts[i+1]; L=math.hypot(x1-x0,y1-y0); 
        if L<1e-4 or abs(x1-x0)/L<.62: continue
        for j in range(max(1,int(L/.045))):
            t=(j+r.random())/max(1,int(L/.045)); rr=r.uniform(.055,.10); bpy.ops.mesh.primitive_uv_sphere_add(segments=14,ring_count=8,radius=1,location=(x0+(x1-x0)*t,y0+(y1-y0)*t+rr*.35,r.uniform(.12,.42))); o=bpy.context.object; o.scale=(rr*1.5,rr*r.uniform(.7,1.15),rr*1.4); made.append(o)
    if made:   # one soft body instead of a row of balls
        bpy.ops.object.select_all(action='DESELECT'); [o.select_set(True) for o in made]; bpy.context.view_layer.objects.active=made[0]; bpy.ops.object.join(); o=made[0]; bpy.ops.object.transform_apply(location=True,rotation=True,scale=True); m=o.modifiers.new('r','REMESH'); m.mode='VOXEL'; m.voxel_size=.022; m.use_smooth_shade=True; m=o.modifiers.new('s','SMOOTH'); m.factor=.6; m.iterations=9; o.data.materials.clear(); o.data.materials.append(snow)
def build(day,part):
    k,th,work,em,fr=DOORS[day]; me,c1,c2,lt=T[th]; s=scene(800,1000); eve=day==24
    metal=mat('metal',me,.22,1); noisy(metal,9,.004,4,.14,.34); dark=mat('dark',tuple(a*.42 for a in me),.38,1); noisy(dark,14,.006,5,.28,.5)
    leafm=mat('leaf',c1,.3,.35,1,.05); noisy(leafm,5,.006,5); leaf2=mat('leaf2',c2,.26,.45,1,.04); noisy(leaf2,6,.005,5)
    lamp=mat('lamp',(0,0,0),emit=tuple(x**1.5 for x in lt),strength=4.2); gemm=mat('gem',tuple(a**2.2*.8+.01 for a in lt),.05,0,1,.0,emit=tuple(x**2.2 for x in lt),strength=.8); snow=mat('snow',(.86,.92,1),.5,emit=(.5,.65,1),strength=.06)
    if part=='frame':
        o1=shape(k,.46); hole=shape(k,0); hole=[(hole[0][0],B-.3)]+hole[1:-1]+[(hole[-1][0],B-.3)]
        slab('stone',[(o1[0][0],B-.02)]+o1[1:-1]+[(o1[-1][0],B-.02)],dark,-.25,.16,.05,shape(k,0))
        rail(shape(k,.02),metal,.055,.20); rail(shape(k,.44),metal,.045,.14); rail(shape(k,.23),lamp,.016,.17)
        if fr=='pillar':
            for sx in (-1,1):
                x=sx*(W+.24); box('col',x,-.75,.18,.26,2.7,.26,leafm,.06,4)
                for y in (-2.05,-1.95,.52,.62): box('band',x,y,.2,.40,.07,.34,metal,.025,3)
                gem(x,-.75,.32,.10,gemm,1.7)
        elif fr=='step':
            for sx in (-1,1):
                for j in range(6): box('blk',sx*(W+.24),-1.95+j*.44,.17,.40,.37,.18,dark if j%2 else leafm,.045,3)
                gem(sx*(W+.24),.62,.27,.12,gemm)
        elif fr=='scroll':
            for sx in (-1,1):
                for y0,d in ((-1.45,1),(-.1,-1)):
                    P=[(sx*(W+.24)+sx*.17*math.cos(t)*(1-t/9.5),y0+d*(.30*(t/6.3)-.15+.17*math.sin(t)*(1-t/9.5)),.23) for t in [i/28*9 for i in range(29)]]; curve('sc',P,metal,.028,res=4)
                gem(sx*(W+.24),-.78,.26,.09,gemm)
        else:
            for sx in (-1,1):
                x=sx*(W+.25); box('col',x,-.62,.2,.34,3.0,.32,leaf2,.07,4)
                for y in (-2.05,-1.93,-.62,.72,.84): box('band',x,y,.24,.50,.08,.42,metal,.03,3)
                for y in (-1.28,.05): gem(x,y,.38,.13,gemm,1.8)
                lathe('fin',[(0,0),(.12,.02),(.05,.08),(.14,.2),(.06,.34),(0,.6)],metal,32,(x,.88,.22)).rotation_euler=(-math.pi/2,0,0)
        top=max(y for x,y in shape(k,.46)); r_=.20 if not eve else .30
        lathe('key',[(0,0),(r_,0),(r_*1.05,.05),(r_*.85,.11),(r_*.72,.09),(0,.09)],metal,48,(0,top-.24 if not eve else top-.10,.18)); gem(0,top-.24 if not eve else top-.10,.27,r_*.66,gemm)
        box('sill',0,B-.10,.2,3.5,.22,.62,dark,.05,4); box('sill2',0,B+.03,.24,3.1,.07,.52,metal,.02,3)
        for j in range(7): gem(-1.2+j*.4,B-.10,.52,.045,gemm) 
        # what is behind the leaf: a deep place with light far in
        bk=slab('in',shape(k,.0),mat('in',(.004,.005,.012),.8),-1.3,-1.25,.001); 
        for j in range(1,6): rail(shape(k,-.09*j),mat('l%d'%j,(0,0,0),emit=lt,strength=.28*(6-j)/5),.010,-.2-.2*j)
        snowcap(shape(k,.47)[1:-1],snow,day)
        for sx in (-1,1): snowcap([(sx*1.75-.2,B+.05),(sx*1.75+.2,B+.05)],snow,day+sx)
    else:
        S=shape(k,-.03); slab('leaf',S,leafm,-.08,.10,.035); rail(shape(k,-.10),metal,.036,.12); rail(shape(k,-.19),lamp,.009,.115); In=shape(k,-.26); ytop=max(y for x,y in In); ey=.38
        def inside(x,y,mg=.0):
            c=False; P_=shape(k,-.27-mg)
            for i in range(len(P_)):
                (xa,ya),(xb,yb)=P_[i],P_[i-1]
                if (ya>y)!=(yb>y) and x<(xb-xa)*(y-ya)/(yb-ya)+xa: c=not c
            return c and y>B+.12+mg
        def seg(a,b,m,r,z=.11,n=60):
            """the parts of a line that lie on the leaf"""
            run=[]
            for i in range(n+1):
                p=(a[0]+(b[0]-a[0])*i/n,a[1]+(b[1]-a[1])*i/n)
                if inside(*p): run.append(p)
                if (not inside(*p) or i==n) and run:
                    if len(run)>1: rail([run[0],run[-1]],m,r,z)
                    run=[]
        if work=='planks':
            for j in range(-3,4): seg((j*.28,B),(j*.28,2.4),dark,.022)
            for y in (-1.55,-.45): box('st',0,y,.12,1.95,.17,.07,metal,.02); [lathe('bolt',[(0,.06),(.035,.05),(.05,0)],metal,16,(x,y,.14)) for x in (-.82,-.41,0,.41,.82)]
        elif work=='lattice':
            for j in range(-9,10): seg((j*.36-3,-3),(j*.36+3,3),metal,.016); seg((j*.36-3,3),(j*.36+3,-3),metal,.016)
        elif work in('rays','eve'):
            for j in range(48 if work=='eve' else 32): a=j/(48 if work=='eve' else 32)*2*math.pi+.03; seg((.62*math.cos(a),ey+.62*math.sin(a)),((1.35 if j%2 else 4)*math.cos(a),ey+(1.35 if j%2 else 4)*math.sin(a)),metal,.017 if j%2 else .024,n=90)
        elif work=='chevron':
            for j in range(-9,8): y=j*.30; seg((-1.2,y-.4),(0,y+.35),metal if j%2 else leaf2,.024 if j%2 else .05); seg((0,y+.35),(1.2,y-.4),metal if j%2 else leaf2,.024 if j%2 else .05)
        elif work=='scales':
            for r in range(-9,9):
                for c in range(-4,5):
                    x=c*.30+(r%2)*.15; y=r*.24
                    if inside(x,y,.10) : curve('sl',[(x+.15*math.cos(t),y-.15*math.sin(t),.108) for t in [math.pi*i/10 for i in range(11)]],metal,.014,res=2,smooth=False); 
        elif work=='rings':
            for r in (.72,.90,1.12,1.4,1.72,2.08,2.46):
                run=[]
                for i in range(181):
                    p=(r*math.cos(i/180*2*math.pi),ey+r*math.sin(i/180*2*math.pi))
                    if inside(*p): run.append(p)
                    if (not inside(*p) or i==180) and run:
                        if len(run)>2: rail(run,metal if r!=.90 else lamp,.018,.11)
                        run=[]
        emb=mat('emb',tuple(min(1,a*1.05+.1) for a in me),.34,.75,emit=me,strength=.35)
        # the emblem on its shield, and the number on a plate
        R_=.60 if not eve else .74
        lathe('sh',[(0,.0),(R_,0),(R_*1.03,.05),(R_*.97,.11),(R_*.88,.12),(R_*.84,.075),(0,.06)],metal,96,(0,ey,.10)); lathe('en',[(0,.085),(R_*.82,.085),(R_*.83,.07)],leaf2,96,(0,ey,.10)); lathe('gl',[(R_*.845,.082),(R_*.865,.092),(R_*.885,.082)],lamp,96,(0,ey,.108))
        for j in range(8 if not eve else 16): a=(j+.5)/(8 if not eve else 16)*2*math.pi; gem(R_*1.0*math.cos(a),ey+R_*1.0*math.sin(a),.21,.045,gemm)
        emblem(em,R_*1.16,emb,.225,.03,.018,ey)
        n=str(day); pw=.60 if day<10 else .98
        box('pl',0,-1.42,.15,pw*1.36,.92,.10,dark,.05,4); rail([(-pw*.62,-1.83),(pw*.62,-1.83),(pw*.62,-1.01),(-pw*.62,-1.01)],metal,.022,.20,True); 
        nm=mat('num',(1,.86,.58),.25,.6,emit=(1,.78,.42),strength=.55); text(n,nm,.88,(0,-1.415,.225),(0,0,0),.03,'gilda')
        if not eve: lathe('ring',[(.11+.022*math.cos(t),.022*math.sin(t)) for t in [i/12*2*math.pi for i in range(13)]],metal,40,(.86,-.62,.15)); lathe('rb',[(0,.09),(.05,.07),(.065,0)],metal,24,(.86,-.51,.10))
    s.render.filepath=f'{R}/d/{day}-{part}.png'; bpy.ops.render.render(write_still=True); print('SAVED',day,part)
def prize(name):
    s=scene(512,512); s.camera.data.ortho_scale=2.3; s.camera.location=(0,0,12); gold=mat('g',(1,.68,.26),.2,1,emit=(1,.6,.2),strength=.10); noisy(gold,7,.004,4,.12,.3)
    e=emblem(name,1.75,gold,0,.10,.055); e.rotation_euler=(math.radians(-14),math.radians(20),0); s.render.filepath=f'{R}/d/gift-{name}.png'; bpy.ops.render.render(write_still=True); print('SAVED',name)
def rank(i):
    # how rare a gift is shows in the shape too, not only in the colour
    nm,col,lt=[('common',(.09,.11,.15),(.62,.72,.88)),('uncommon',(.005,.10,.05),(.25,1,.5)),('rare',(.005,.05,.20),(.22,.6,1)),('epic',(.09,.01,.19),(.72,.3,1)),('legendary',(.20,.07,.005),(1,.62,.12))][i]
    s=scene(640,640); s.camera.data.ortho_scale=4.6; s.camera.location=(0,0,12); me=[(.62,.66,.74),(.75,.80,.72),(.72,.82,1),(1,.70,.62),(1,.70,.28)][i]; metal=mat('m',me,.2,1); noisy(metal,8,.004,4,.12,.32); face=mat('f',col,.25,.4,1,.03); noisy(face,4,.01,5); lamp=mat('l',(0,0,0),emit=tuple(x**1.5 for x in lt),strength=5); gemm=mat('gem',tuple(a**2.2*.8 for a in lt),.05,0,1,0,emit=tuple(x**2.2 for x in lt),strength=1)
    def star(n,a,b,rot=0): return [((a if j%2==0 else b)*math.sin(j*math.pi/n+rot),(a if j%2==0 else b)*math.cos(j*math.pi/n+rot)) for j in range(2*n)]
    ring=lambda n,r,rot=0: [(r*math.sin(j*2*math.pi/n+rot),r*math.cos(j*2*math.pi/n+rot)) for j in range(n)]
    sh=[ring(72,1.3),ring(6,1.5),ring(8,1.55,math.pi/8),star(4,1.95,1.22),star(12,1.9,1.45)][i]; k=lambda f:[(x*f,y*f) for x,y in sh]
    if i>=3:
        for j in range(8 if i==3 else 24): a=(j+.5)*2*math.pi/(8 if i==3 else 24); L=2.05 if j%2 else 1.75; o=lathe('ray',[(.075,0),(0,L-1.1)],metal,4,(1.15*math.sin(a),1.15*math.cos(a),-.05)); o.rotation_euler=Vector((math.sin(a),math.cos(a),0)).to_track_quat('Z','Y').to_euler()
    slab('a',k(1),metal,-.1,.12,.06); slab('b',k(.86),face,.05,.17,.03); rail(k(.88),lamp,.018,.17,True); rail(k(.72),metal,.022,.17,True)
    if i>=1:
        for x,y in (ring([0,6,8,4,12][i],[0,1.36,1.43,1.55,1.62][i],[0,0,math.pi/8,0,0][i])): gem(x,y,.13,.10 if i<3 else .12,gemm)
    if i>=2:
        for sx in (-1,1):
            for j in range(4): lf=lathe('leaf',[(0,0),(.10,.12),(.12,.24),(0,.48)],metal,8,(sx*(.95+.14*j),-1.25+j*.36,.2)); lf.rotation_euler=(-math.pi/2,0,-sx*(.9-.2*j)); lf.scale=(1,1,1)
    s.render.filepath=f'{R}/d/rank-{nm}.png'; bpy.ops.render.render(write_still=True); print('SAVED',nm)
def bars():
    # what holds a missed door shut: two iron chains under ice
    s=scene(800,1000); iron=mat('iron',(.30,.36,.46),.32,1); noisy(iron,16,.01,5,.25,.5); snow=mat('snow',(.86,.92,1),.5)
    for sg in (1,-1):
        a,b=Vector((-1.35*sg,1.15,.5+.12*sg)),Vector((1.35*sg,-1.45,.5+.12*sg)); d=b-a; n=17
        for i in range(n):
            p=a+d*(i/(n-1)); p.z+=.10*math.sin(i/(n-1)*math.pi); bpy.ops.mesh.primitive_torus_add(major_radius=.115,minor_radius=.036,major_segments=32,minor_segments=12,location=p); o=bpy.context.object; o.scale=(1.45,.9,1); o.rotation_euler=(0,0,math.atan2(d.y,d.x)); o.rotation_euler.rotate_axis('X',math.pi/2*(i%2)*.8+.2); o.data.materials.append(iron); o.data.polygons.foreach_set('use_smooth',[True]*len(o.data.polygons))
    box('lk',0,-.22,.82,.62,.52,.22,iron,.07,5); curve('sk',[(.19*math.cos(t),.03+.30*math.sin(t)+.05,.80) for t in [math.pi*i/16 for i in range(17)]],iron,.055); lathe('kh',[(0,.02),(.07,.02),(.075,0)],mat('k',(.01,.012,.02),.6),24,(0,-.16,.93)); box('kh2',0,-.28,.935,.05,.17,.01,D.materials['k'],0)
    s.render.filepath=f'{R}/d/chain.png'; bpy.ops.render.render(write_still=True)
if which=='chain': bars(); sys.exit()
if which=='extra':
    for n in ('sun','gift','tag','key','bird','candle','star'): prize(n)
    for i in range(5): rank(i)
    sys.exit()
if __name__=='__main__':
    for d in (range(1,25) if which=='all' else [int(x) for x in which.split(',')]):
        for p in ('frame','leaf'): build(d,p)
