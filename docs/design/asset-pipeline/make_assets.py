"""Build lightweight web assets (table tops, ball sprites, wood strip) from the
uploaded snooker / pool 3D-model textures.

usage: python3 make_assets.py <models_dir> <out_dir>
"""
import sys, math, pathlib
import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageEnhance

MODELS = pathlib.Path(sys.argv[1])
OUT = pathlib.Path(sys.argv[2]); OUT.mkdir(parents=True, exist_ok=True)
SN = MODELS / "snooker" / "textures"
PO = MODELS / "pool" / "textures"


def load(p):
    return Image.open(p).convert("RGB")


def save(im, name, q=82):
    path = OUT / name
    im.save(path, "WEBP", quality=q, method=6)
    print(f"{name:22s} {im.size}  {path.stat().st_size/1024:.1f} KB")


def wood_strip(src, box, size, rotate=0, dark=1.0):
    w = load(src).crop(box)
    if rotate:
        w = w.rotate(rotate, expand=True)
    w = w.resize(size, Image.LANCZOS)
    if dark != 1.0:
        w = ImageEnhance.Brightness(w).enhance(dark)
    return w


def rounded_mask(size, r):
    m = Image.new("L", size, 0)
    ImageDraw.Draw(m).rounded_rectangle((0, 0, size[0] - 1, size[1] - 1), r, fill=255)
    return m


def bevel(img, box, light=(255, 255, 255, 40), dark=(0, 0, 0, 90), w=2):
    """thin highlight on top/left, shadow on bottom/right of a rect"""
    d = ImageDraw.Draw(img, "RGBA")
    x0, y0, x1, y1 = box
    for i in range(w):
        d.line((x0 + i, y0 + i, x1 - i, y0 + i), fill=light)
        d.line((x0 + i, y0 + i, x0 + i, y1 - i), fill=light)
        d.line((x0 + i, y1 - i, x1 - i, y1 - i), fill=dark)
        d.line((x1 - i, y0 + i, x1 - i, y1 - i), fill=dark)


def pocket(img, cx, cy, r, rim=(52, 34, 20), metal=None):
    d = ImageDraw.Draw(img, "RGBA")
    if metal:
        d.ellipse((cx - r - 5, cy - r - 5, cx + r + 5, cy + r + 5), fill=metal)
    d.ellipse((cx - r - 2, cy - r - 2, cx + r + 2, cy + r + 2), fill=rim)
    # hole with soft gradient
    hole = Image.new("L", (2 * r, 2 * r), 0)
    hd = ImageDraw.Draw(hole)
    for k in range(r, 0, -1):
        hd.ellipse((r - k, r - k, r + k, r + k), fill=int(18 + 30 * (k / r) ** 3))
    img.paste(Image.merge("RGB", (hole, hole, hole)), (cx - r, cy - r), rounded_mask((2 * r, 2 * r), r))


def build_table(kind):
    if kind == "snooker":
        W, H = 640, 349
        rail, cush = 24, 10
        # baize bed: playing area of the cloth texture (baulk line + D included), rotated so baulk is on the left
        bed = load(SN / "snooker_table_Baize_BaseColor.png").crop((80, 640, 1760, 4020)).rotate(90, expand=True)
        wood_src, wood_box = SN / "snooker_table_cushion_BaseColor.png", (0, 1600, 4096, 2600)
        cush_col = None
        pockets_r = (12, 10)
        metal = (150, 120, 70, 255)
    else:
        W, H = 340, 604
        rail, cush = 30, 8
        bed = load(SN / "snooker_table_Baize_BaseColor.png").crop((80, 1400, 1380, 4000))  # same bright baize as snooker, no markings
        wood_src, wood_box = PO / "pool_table_low_pool_table_mat_BaseColor.png", (0, 300, 860, 1280)
        pockets_r = (13, 11)
        metal = None
    img = Image.new("RGB", (W, H), (30, 18, 10))
    # wood frame: horizontal grain on long rails, vertical on short ones
    long_horizontal = W > H
    wh = wood_strip(wood_src, wood_box, (W, H))
    img.paste(wh, (0, 0))
    if not long_horizontal:  # pool: long rails are vertical -> rotate grain
        wv = wood_strip(wood_src, wood_box, (H, W), rotate=0).rotate(90, expand=True)
        side = Image.new("L", (W, H), 0)
        sd = ImageDraw.Draw(side)
        sd.rectangle((0, rail, rail + cush, H - rail), fill=255)
        sd.rectangle((W - rail - cush, rail, W, H - rail), fill=255)
        img.paste(wv, (0, 0), side)
    else:
        wv = wood_strip(wood_src, wood_box, (H, W)).rotate(90, expand=True)
        side = Image.new("L", (W, H), 0)
        sd = ImageDraw.Draw(side)
        sd.rectangle((0, rail, rail, H - rail), fill=255)
        sd.rectangle((W - rail, rail, W, H - rail), fill=255)
        img.paste(wv, (0, 0), side)
    # polish: subtle warm sheen + darken outer edge
    img = ImageEnhance.Contrast(img).enhance(1.08)
    # cushions + bed
    bx0, by0, bx1, by1 = rail + cush, rail + cush, W - rail - cush, H - rail - cush
    bed_img = bed.resize((bx1 - bx0, by1 - by0), Image.LANCZOS)
    felt_mean = tuple(int(v) for v in np.asarray(bed_img).reshape(-1, 3).mean(0))
    cushion_col = tuple(int(v * 0.72) for v in felt_mean)
    d = ImageDraw.Draw(img, "RGBA")
    d.rectangle((rail, rail, W - rail - 1, H - rail - 1), fill=cushion_col)
    # cushion nose highlight
    d.rectangle((rail, rail, W - rail - 1, rail + 2), fill=tuple(min(255, int(c * 1.5)) for c in cushion_col) + (255,))
    img.paste(bed_img, (bx0, by0))
    # vignette on bed edges (cushion shadow)
    sh = Image.new("L", (bx1 - bx0, by1 - by0), 0)
    sdraw = ImageDraw.Draw(sh)
    sdraw.rectangle((0, 0, bx1 - bx0 - 1, by1 - by0 - 1), outline=110, width=4)
    sh = sh.filter(ImageFilter.GaussianBlur(5))
    img.paste(Image.new("RGB", sh.size, (0, 0, 0)), (bx0, by0), sh)
    bevel(img, (0, 0, W - 1, H - 1), w=2)
    bevel(img, (rail - 1, rail - 1, W - rail, H - rail), light=(0, 0, 0, 80), dark=(255, 255, 255, 30), w=1)
    # pockets
    rc, rm = pockets_r
    o = rail + cush // 2
    for cx, cy in [(o, o), (W - o, o), (o, H - o), (W - o, H - o)]:
        pocket(img, cx, cy, rc, metal=metal)
    if long_horizontal:
        for cx, cy in [(W // 2, rail - 1), (W // 2, H - rail + 1)]:
            pocket(img, cx, cy, rm, metal=metal)
    else:
        for cx, cy in [(rail - 1, H // 2), (W - rail + 1, H // 2)]:
            pocket(img, cx, cy, rm, metal=metal)
    # diamond sights on pool rails
    if kind == "pool":
        dd = ImageDraw.Draw(img, "RGBA")
        for i in (1, 2, 3, 5, 6, 7):
            y = rail + (H - 2 * rail) * i / 8
            for x in (rail / 2, W - rail / 2):
                dd.ellipse((x - 3, y - 3, x + 3, y + 3), fill=(238, 228, 205, 255))
        for i in (1, 2, 3):
            x = rail + (W - 2 * rail) * i / 4
            for y in (rail / 2, H - rail / 2):
                dd.ellipse((x - 3, y - 3, x + 3, y + 3), fill=(238, 228, 205, 255))
    # rounded outer corners
    out = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    out.paste(img, (0, 0), rounded_mask((W, H), 16 if kind == "snooker" else 18))
    return out, felt_mean


def sphere_sprite(sample, N=64, lon0=0.0, lat0=0.0, ss=3):
    """Render a lit sphere; sample(lon, lat) -> rgb arrays (lon,lat in radians)."""
    M = N * ss
    ys, xs = np.mgrid[0:M, 0:M].astype(np.float64)
    r = M / 2 - 0.5 * ss
    x = (xs - M / 2 + .5) / r
    y = (M / 2 - ys - .5) / r
    rr = x * x + y * y
    inside = rr <= 1
    z = np.sqrt(np.clip(1 - rr, 0, 1))
    # rotate view -> ball coords
    cl, sl = math.cos(-lat0), math.sin(-lat0)
    y1 = y * cl - z * sl
    z1 = y * sl + z * cl
    x1 = x
    cy, sy = math.cos(lon0), math.sin(lon0)
    px = x1 * cy + z1 * sy
    pz = -x1 * sy + z1 * cy
    py = y1
    lon = np.arctan2(px, pz)
    lat = np.arcsin(np.clip(py, -1, 1))
    base = sample(lon, lat)  # (M,M,3) floats 0..1
    L = np.array([-0.45, 0.62, 0.64]); L /= np.linalg.norm(L)
    ndl = np.clip(x * L[0] + y * L[1] + z * L[2], 0, 1)
    Hh = L + np.array([0, 0, 1.0]); Hh /= np.linalg.norm(Hh)
    ndh = np.clip(x * Hh[0] + y * Hh[1] + z * Hh[2], 0, 1)
    spec = ndh ** 90 * 1.0 + ndh ** 12 * 0.08
    fres = (1 - z) ** 3 * 0.18
    col = base * (0.30 + 0.82 * ndl)[..., None] + (spec + fres)[..., None]
    # floor bounce: slight dark at bottom
    col *= (0.82 + 0.18 * np.clip(y + 0.6, 0, 1))[..., None]
    col = np.clip(col, 0, 1)
    a = np.clip((1 - np.sqrt(rr)) * r / ss + 0.5, 0, 1) * inside
    rgba = np.dstack([col, a[..., None]]) * 255
    im = Image.fromarray(rgba.astype(np.uint8), "RGBA").resize((N, N), Image.LANCZOS)
    return im


def snooker_balls(N):
    atlas = np.asarray(load(SN / "balls_BaseColor.png")).astype(np.float64) / 255
    t = 4096 / 3
    order = {  # name: tile (col,row)
        "red": (2, 0), "yellow": (1, 0), "green": (1, 2), "brown": (1, 1),
        "blue": (0, 2), "pink": (0, 0), "black": (0, 1), "white": (2, 1)}
    sprites = {}
    for name, (c, rw) in order.items():
        cx, cy = int((c + .5) * t), int((rw + .5) * t)
        colr = atlas[cy - 60:cy + 60, cx - 60:cx + 60].reshape(-1, 3).mean(0)
        if name == "black":
            colr = np.maximum(colr, 0.035)
        sprites[name] = sphere_sprite(lambda lo, la, c=colr: np.broadcast_to(c, lo.shape + (3,)).copy(), N)
    return sprites


def pool_balls(N):
    atlas = np.asarray(Image.open(PO / "billiard_balls_diffuse.png").convert("RGB")).astype(np.float64) / 255
    tw, th = 2048 / 3, 2048 / 6
    rng = np.random.default_rng(7)
    sprites = {}
    for i in range(16):
        c, rw = (i % 3, i // 3) if i < 15 else (0, 5)
        x0, y0 = c * tw, rw * th

        def sample(lo, la, x0=x0, y0=y0):
            u = (lo + math.pi) / (2 * math.pi)
            v = 0.5 - la / math.pi
            xi = np.clip((x0 + u * (tw - 1)).astype(int), 0, 2047)
            yi = np.clip((y0 + v * (th - 1)).astype(int), 0, 2047)
            return atlas[yi, xi]
        # number circle sits at u=.75 -> lon=+90deg. turn it towards the viewer, with some variety
        lon0 = math.radians(90 + rng.uniform(-38, 38))
        lat0 = math.radians(rng.uniform(-10, 32))
        sprites["cue" if i == 15 else str(i + 1)] = sphere_sprite(sample, N, lon0, lat0)
    return sprites


if __name__ == "__main__":
    sn, sn_felt = build_table("snooker")
    save(sn, "snooker-top.webp", 80)
    po, po_felt = build_table("pool")
    save(po, "pool-top.webp", 80)
    print("felt colours", sn_felt, po_felt)
    # wood strip for the table sides (vertical faces)
    w = wood_strip(SN / "snooker_table_Legs_BaseColor.png", (0, 1200, 4096, 1700), (512, 64), dark=0.8)
    save(w, "wood.webp", 75)
    N = 64
    sb, pb = snooker_balls(N), pool_balls(N)
    names = list(sb) + list(pb)
    sheet = Image.new("RGBA", (N * len(names), N), (0, 0, 0, 0))
    for k, nm in enumerate(names):
        sheet.paste((sb | pb)[nm], (k * N, 0))
    save(sheet, "balls.webp", 88)
    (OUT / "balls.txt").write_text(",".join(("s-" + n if n in sb else "p-" + n) for n in names))
    print("ball order:", (OUT / "balls.txt").read_text())

if __name__ == "__main__":
    # horizontal pool top for the booking-sheet close-up
    Image.open(OUT / "pool-top.webp").rotate(90, expand=True).save(OUT / "pool-top-h.webp", "WEBP", quality=80, method=6)
    print("pool-top-h.webp", (OUT / "pool-top-h.webp").stat().st_size // 1024, "KB")
