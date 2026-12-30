
import json
from PIL import Image
W,H,YC,P=700,440,-30,6; m={}
key={'s1':'snooker:262,85,120,220','s2':'snooker:408,85,120,220','p1':'pool:68,93,142,80','p2':'pool:70,232,142,80'}
for k,n in key.items():
    m[n]={'file':k}
    for part in('table','lamp'):
        a=[Image.open(f'out/{k}-{part}-{s}.png').convert('RGBA') for s in('off','on')]; b=[i.getchannel('A').point(lambda v:255*(v>8)).getbbox() for i in a]
        b=(min(x[0] for x in b)-2,min(x[1] for x in b)-2,max(x[2] for x in b)+2,max(x[3] for x in b)+2)
        m[n][part]=[round(b[0]/P-W/2,2),round(b[1]/P-H/2+YC,2),round((b[2]-b[0])/P,2),round((b[3]-b[1])/P,2)]
        for i,s in zip(a,('off','on')): i.crop(b).save(f'resources/images/tables/{k}-{part}-{s}.webp',quality=80,method=6)
json.dump(m,open('resources/js/tables.json','w'),indent=1); print(m)
