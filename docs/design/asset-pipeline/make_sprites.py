"""Pack rendered character frames into horizontal WebP sprite sheets.
usage: python3 -I make_sprites.py <frames_dir> <out_dir>"""
import sys, json, pathlib
from PIL import Image
src, out = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
info = json.loads((src / 'info.json').read_text())
meta = {}
for name, n in [('shot', 10), ('sitSide', 4), ('sitBack', 4)]:
    fr = [Image.open(src / f'{name}-{i}.png').convert('RGBA') for i in range(n)]
    fw, fh = fr[0].size
    sheet = Image.new('RGBA', (fw * n, fh), (0, 0, 0, 0))
    for i, f in enumerate(fr): sheet.paste(f, (i * fw, 0))
    p = out / f'man-{name.lower()}.webp'
    sheet.save(p, 'WEBP', quality=82, method=6, alpha_quality=90)
    a = info[name]['anchor']
    meta[name] = {'fw': fw, 'fh': fh, 'n': n, 'ax': round(a[0], 1), 'ay': round(a[1], 1), 'ppc': info[name]['pxPerCm']}
    print(p.name, sheet.size, f'{p.stat().st_size/1024:.1f} KB')
(out / 'man.json').write_text(json.dumps(meta))
print(json.dumps(meta))
