# Photographs each table model from the counter map's camera. Usage: tables.py <models dir> <samples> <px per unit> <station> ...
import sys,os; S=sys.argv[1]; sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)))
from common import *
import numpy as np
TILT,K,D=52,130,1300; W,H,YC=700,440,-30
ST={'s1':('snk',262,85,120,220,49),'s2':('snk',408,85,120,220,49),'p1':('pool',68,93,142,80,43),'p2':('pool',70,232,142,80,43)}
SAMP,PPU=int(sys.argv[2]),float(sys.argv[3])
def tex(img,fn):
    a=np.empty(len(img.pixels),dtype=np.float32); img.pixels.foreach_get(a); a=a.reshape(-1,4); fn(a); img.pixels.foreach_set(a.ravel()); img.update(); img.pack()
def bright(a):
    r,g,b=a[:,0],a[:,1],a[:,2]; m=(g>r*1.25)&(g>b*1.08)&(g>.08); l=g[m]/max(1e-3,np.median(g[m])); l=np.clip(l,.45,1.5)
    a[m,0]=.03*l; a[m,1]=.52*l; a[m,2]=.05*l
    n=(~m)&(abs(r-g)<.12)&(r<.42); a[n,:3]*=np.array([2.5,1.75,1.25]); a[n,:3]=np.clip(a[n,:3],0,1)
for key in sys.argv[4:]:
    kind,x,y,w,h,hg=ST[key]; load(kind,S); sc=setup(SAMP); sc.view_settings.view_transform='Standard'
    if kind=='pool':
        tex(bpy.data.images['Image_0'],bright)
        o=[o for o in bpy.data.objects if o.type=='MESH' and not o.name.endswith('.001_bida_0.001')][0]; lamp=[p for p in bpy.data.objects if p.type=='MESH' and p!=o][0]
        for ob,loose in((o,1),(lamp,1)):
            bpy.ops.object.select_all(action='DESELECT'); bpy.context.view_layer.objects.active=ob; ob.select_set(True); bpy.ops.object.mode_set(mode='EDIT'); bpy.ops.mesh.select_all(action='SELECT'); bpy.ops.mesh.separate(type='LOOSE'); bpy.ops.object.mode_set(mode='OBJECT')
        bpy.context.view_layer.update()
        ms=[p for p in bpy.data.objects if p.type=='MESH']; T,L=[],[]
        for p in ms:
            lo,hi=bounds([p]); c=(lo+hi)/2; d=hi-lo
            if lo.z>5.4:
                import bmesh
                b=bmesh.new(); b.from_mesh(p.data); bmesh.ops.delete(b,geom=[v for v in b.verts if (p.matrix_world@v.co).z>8],context='VERTS'); b.to_mesh(p.data); b.free(); p.data.update()
                if len(p.data.vertices): L.append(p)
                else: p.hide_render=True
                continue
            clutter=(lo.z>=2.95 and abs(c.x)<3.9 and abs(c.y)<1.85 and max(d.x,d.y)<3.3) or (-2.6<c.x<-1.1 and c.y<-1.9 and d.x<.6 and (hi.z>3.2 or lo.z<.2 and d.y<.3))
            p.hide_render=clutter
            if not clutter: T.append(p)
        cloth=2.97; rot=0
    else:
        L=[bpy.data.objects['Lamp']]; T=[p for p in bpy.data.objects if p.type=='MESH' and p.data.materials[0].name not in('Balls','Lamp')]
        for p in bpy.data.objects:
            if p.type=='MESH' and p.data.materials[0].name=='Balls': p.hide_render=True
        cloth=.87; rot=math.pi
    from mathutils import Matrix
    lo,hi=bounds(T); c=(lo+hi)/2
    cx,cy=x+w/2-270,-(y+h/2-165)
    M=Matrix.Translation((cx,cy,0))@Matrix.Diagonal((w/(hi.x-lo.x),h/(hi.y-lo.y),hg/(cloth-lo.z),1))@Matrix.Rotation(rot,4,'Z')@Matrix.Translation((-c.x,-c.y,-lo.z))
    bpy.context.view_layer.update(); llo,lhi=bounds(L); None; lc=(llo+lhi)/2; ls=(.62 if kind=='pool' else .7)*(w/(hi.x-lo.x)+h/(hi.y-lo.y))/2; lz=hg+(30 if kind=='pool' else 34)
    ML=Matrix.Translation((cx,cy,lz))@Matrix.Scale(ls,4)@Matrix.Translation((-lc.x,-lc.y,-llo.z))
    mw={p:p.matrix_world.copy() for p in T+L}
    for p in T+L: p.parent=None; p.matrix_world=(M if p in T else ML)@mw[p]
    wd=bpy.data.worlds.new('w'); sc.world=wd; wd.use_nodes=True; bg=wd.node_tree.nodes['Background']
    cam=bpy.data.cameras.new('c'); co=bpy.data.objects.new('c',cam); sc.collection.objects.link(co); sc.camera=co
    t=math.radians(TILT); co.location=(0,K*math.cos(t)-D*math.sin(t),K*math.sin(t)+D*math.cos(t)); co.rotation_euler=(t,0,0)
    cam.sensor_width=36; cam.lens=36*D/W; cam.shift_y=-(YC+K)/W; cam.clip_end=5000; cam.clip_start=10
    sc.render.resolution_x=int(W*PPU); sc.render.resolution_y=int(H*PPU); sc.render.resolution_percentage=100
    def light(n,loc,sx,sy,e,col,rotx=0):
        l=bpy.data.lights.new(n,'AREA'); l.shape='RECTANGLE'; l.size,l.size_y=sx,sy; l.energy=e; l.color=col; ob=bpy.data.objects.new(n,l); ob.location=loc; ob.rotation_euler=(rotx,0,0); sc.collection.objects.link(ob); return l
    front=light('front',(cx,cy-420,260),300,200,2.2e6,(.86,.86,1),math.radians(58))
    key_l=light('lamp',(cx,cy,lz+(2 if kind=='pool' else 3)),w*.45 if kind=='pool' else 16,h*.2 if kind=='pool' else h*.5,1,(1,.86,.62))
    for lit in (0,1):
        bg.inputs[0].default_value=(.62,.6,.78,1); bg.inputs[1].default_value=.5 if lit else .34; front.energy=1.9e6 if lit else 1.2e6; key_l.energy=1.7e5 if lit else 0
        for part in('table','lamp'):
            for p in T: p.visible_camera=part=='table'
            bpy.context.view_layer.update(); from bpy_extras.object_utils import world_to_camera_view as wv
            q=[wv(sc,co,p.matrix_world@Vector(c)) for p in (T if part=='table' else L) for c in p.bound_box]; r=sc.render; r.use_border=True; r.use_crop_to_border=False
            r.border_min_x,r.border_max_x=max(0,min(v.x for v in q)-.01),min(1,max(v.x for v in q)+.01); r.border_min_y,r.border_max_y=max(0,min(v.y for v in q)-.01),min(1,max(v.y for v in q)+.01)
            for p in L: p.visible_camera=part=='lamp'; p.visible_shadow=False; p.visible_diffuse=False; p.visible_glossy=False
            sc.render.filepath=f'{S}/work/out/{key}-{part}-{"on" if lit else "off"}.png'; bpy.ops.render.render(write_still=True)
