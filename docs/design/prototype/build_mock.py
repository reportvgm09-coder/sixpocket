import base64, sys, pathlib
src, out, fontdir = sys.argv[1], sys.argv[2], pathlib.Path(sys.argv[3])
LATIN = "U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD"
RUPEE = "U+20B9"
faces = []
def face(fam, pkg, w, sub, rng):
    f = fontdir / pkg / "files" / f"{pkg}-{sub}-{w}-normal.woff2"
    b = base64.b64encode(f.read_bytes()).decode()
    faces.append(f"@font-face{{font-family:'{fam}';font-weight:{w};font-display:swap;src:url(data:font/woff2;base64,{b}) format('woff2');unicode-range:{rng}}}")
for w in (700, 800, 900):
    face("Saira Condensed", "saira-condensed", w, "latin", LATIN)
    face("Saira Condensed", "saira-condensed", w, "latin-ext", RUPEE)
for w in (400, 500, 600):
    face("Saira", "saira", w, "latin", LATIN)
    face("Saira", "saira", w, "latin-ext", RUPEE)
html = pathlib.Path(src).read_text().replace("/*FONTS*/", "\n".join(faces))
import re
if len(sys.argv) > 4:
    adir = pathlib.Path(sys.argv[4])
    def uri(m):
        f = adir / (m.group(1) + ".webp")
        return "data:image/webp;base64," + base64.b64encode(f.read_bytes()).decode()
    html = re.sub(r"__ASSET_([A-Za-z0-9-]+)__", uri, html)
pathlib.Path(out).write_text(html)
print(len(html)//1024, "KB")
