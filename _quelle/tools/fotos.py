#!/usr/bin/env python3
"""Fotos in startseite.html einbetten (const PHOTOS = {...}).

Quelle: _quelle/fotos/fotos.json  ->  { key: { "file": "name.jpg", "alt": "...", "quelle": "pexels:12345" | "ki" | "andre", "ar": "B / H" (optional) } }
Die Dateien in _quelle/fotos/ sind die fertigen Ausschnitte. Breite: Startbild 2000 px, sonst 1400 px.
PNG mit Transparenz (freigestellte Porträts) wird als WebP mit Alphakanal eingebettet.
Aufruf: python3 tools/fotos.py
"""
import base64, io, json, os, re
from PIL import Image

Q = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
F = os.path.join(Q, "fotos")
cfg = json.load(open(os.path.join(F, "fotos.json"), encoding="utf-8"))
out = {}
for key, c in cfg.items():
    im = Image.open(os.path.join(F, c["file"]))
    alpha = im.mode in ("RGBA", "LA") or "transparency" in im.info   # freigestellt -> WebP mit Transparenz
    im = im.convert("RGBA" if alpha else "RGB")
    w = 2000 if key == "hero" else 1400
    if im.width > w: im = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
    b = io.BytesIO()
    if alpha: im.save(b, "WEBP", quality=86, method=6)
    else: im.save(b, "JPEG", quality=74, optimize=True, progressive=True)
    out[key] = {"src": f"data:image/{'webp' if alpha else 'jpeg'};base64," + base64.b64encode(b.getvalue()).decode(), "alt": c["alt"], "quelle": c["quelle"]}
    if c.get("ar"): out[key]["ar"] = c["ar"]   # eigenes Seitenverhältnis (Bild wird ganz gezeigt)
    print(f"{key:22} {im.width}x{im.height} {len(b.getvalue()) // 1024} kB")
p = os.path.join(Q, "startseite.html"); s = open(p, encoding="utf-8").read()
i = s.index("const PHOTOS = ") + len("const PHOTOS = ")
_, end = json.JSONDecoder().raw_decode(s[i:])
s = s[:i] + json.dumps(out, ensure_ascii=False, separators=(",", ":")) + s[i + end:]
open(p, "w", encoding="utf-8").write(s)
print(len(out), "Fotos eingebettet")
