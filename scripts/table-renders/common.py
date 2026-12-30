import bpy,os,math
from mathutils import Vector
def load(which,S):
    if which=='snk':
        bpy.ops.wm.open_mainfile(filepath=S+'/snooker/source/snooker_table_5.blend',load_ui=False,use_scripts=False)
        T=S+'/snooker/textures/'; have=os.listdir(T)
        for i in bpy.data.images:
            n=os.path.basename(i.filepath.replace('\\','/')).replace(' ','_')
            if n in have: i.filepath=T+n; i.reload()
        gone=[i.name for i in bpy.data.images if i.source=='FILE' and not os.path.exists(bpy.path.abspath(i.filepath))]
        for m in bpy.data.materials:           # unplug textures that did not come with the download
            if m.use_nodes:
                for nd in list(m.node_tree.nodes):
                    if nd.type=='TEX_IMAGE' and (not nd.image or nd.image.name in gone): m.node_tree.nodes.remove(nd)
        for o in list(bpy.data.objects):
            if o.type in('LIGHT','CAMERA') or o.name.startswith('Cylinder.0') and o.data.materials[0].name=='Cues' or o.name in('Cube.002','Plane.006'): bpy.data.objects.remove(o)
        print('missing',gone)
    else:
        bpy.ops.wm.read_factory_settings(use_empty=True); bpy.ops.import_scene.fbx(filepath=S+'/pool/source/Pool-table.fbx')
def bounds(obs):
    v=[o.matrix_world@Vector(c) for o in obs for c in o.bound_box]
    return Vector([min(a[i] for a in v) for i in range(3)]),Vector([max(a[i] for a in v) for i in range(3)])
def setup(samples):
    s=bpy.context.scene; s.render.engine='CYCLES'; s.cycles.device='CPU'; s.cycles.samples=samples; s.cycles.use_denoising=True; s.render.film_transparent=True
    s.render.threads_mode='FIXED'; s.render.threads=2; s.view_settings.view_transform='ACES 2.0' if False else 'AgX'
    return s
