"""Baut aus der Vorschau (startseite.html + capture.json) das WordPress-Theme „bsv-niewerth“
und die Seiteninhalte für WordPress (wp/pages.json).

Aufruf: python3 -I build-theme.py <startseite.html> <capture.json> <ausgabe-ordner>
"""
import base64, hashlib, io, json, os, re, shutil, sys, zipfile
from PIL import Image

SRC, CAP, OUT = sys.argv[1:4]
VERSION = "1.0." + __import__("time").strftime("%y%m%d%H%M")
THEME = "bsv-niewerth"
TDIR = os.path.join(OUT, THEME)
ASSET_URL = f"/wp-content/themes/{THEME}/assets/"
shutil.rmtree(TDIR, ignore_errors=True)
for d in ("assets/img", "assets/fonts", "inc"):
    os.makedirs(os.path.join(TDIR, d), exist_ok=True)

src = open(SRC, encoding="utf-8").read()
cap = json.load(open(CAP, encoding="utf-8"))
R = cap["routes"]
LEISTUNG_KEYS = [k for k, v in R.items() if v["page"] == "leistung"]

def url(k):
    if k == "start": return "/"
    if k in LEISTUNG_KEYS: return f"/leistungen/{k}/"
    if k.startswith("ratgeber-"): return f"/ratgeber/{k[len('ratgeber-'):]}/"
    if k.startswith("checkliste-"): return f"/checklisten/{k[len('checkliste-'):]}/"
    return f"/{k}/"
URLS = {k: url(k) for k in R}

# ---------- Bilder: eingebettete Daten -> WebP-Dateien im Theme ----------
def data_to_file(m):
    data = base64.b64decode(m.group(2))
    name = hashlib.sha1(data).hexdigest()[:12] + ".webp"
    path = os.path.join(TDIR, "assets/img", name)
    if not os.path.exists(path):
        Image.open(io.BytesIO(data)).save(path, "WEBP", quality=80, method=6)
    return ASSET_URL + "img/" + name
DATA_RE = re.compile(r"data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)")

def links(html, here=None):
    def rep(m):
        k = m.group(2)
        if k in URLS: return f'{m.group(1)}href="{URLS[k]}"'
        return m.group(0)
    html = re.sub(r'(<a\b[^>]*?\s)href="#([a-z0-9-]+)"', rep, html)
    return html

def fix(html):
    return links(DATA_RE.sub(data_to_file, html))

# ---------- Texte zum Selbst-Bearbeiten markieren (Bearbeiten-Modus in WordPress) ----------
# Jedes Element mit eigenem Text bekommt data-t="SEITE~TEXT" als erstes Attribut:
#   SEITE = genau diese Stelle (Bereich, Text, wievieltes Vorkommen), TEXT = alle Stellen mit gleichem Inhalt.
# Ausgenommen: Formulare, Rechner/Checklisten (data-tool), Fotos, Logo, Brotkrumen, Telefon-/Mail-Links und Listen, die das Skript neu zeichnet.
from html.parser import HTMLParser
T_VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"}
T_BLOCK = {"div", "p", "ul", "ol", "li", "section", "article", "aside", "header", "footer", "nav", "main", "h1", "h2", "h3", "h4", "h5", "h6",
           "table", "thead", "tbody", "tfoot", "tr", "td", "th", "form", "input", "textarea", "select", "option", "button", "img", "picture",
           "video", "audio", "iframe", "figure", "figcaption", "details", "summary", "dl", "dt", "dd", "blockquote", "hr", "label", "canvas",
           "fieldset", "legend", "address", "pre", "template", "object", "embed", "dialog", "menu"}
T_SKIP_TAGS = {"script", "style", "svg", "noscript", "template", "form", "header", "nav", "textarea", "select", "iframe", "video", "audio", "canvas"}
T_SKIP_CLASS = {"brand", "crumbs", "callbar", "curtain"}
T_SKIP_ID = {"kb-h", "kb-p", "kb-b", "kb-s", "list-ms", "list-ruhr", "cases", "mnav"}

# <!--ws--> = beim Erfassen gesetzter Merker für ein unsichtbares Leerzeichen zwischen zwei Elementen (für Suchmaschinen).
# Er zählt für die Text-Schlüssel nicht mit, damit gespeicherte Änderungen aus dem Bearbeiten-Modus weiter passen.
WS = "<!--ws-->"
def tnorm(h):
    return re.sub(r"[ \t\n\r\f]+", " ", h.replace(WS, "").replace("­", "").replace("&shy;", "")).strip(" \t\n\r\f")

class _Tagger(HTMLParser):
    def __init__(self, src):
        super().__init__(convert_charrefs=False)
        self.src = src; self.stack = []; self.hosts = []
        self.lines = [0]
        for m in re.finditer("\n", src): self.lines.append(m.end())
    def pos(self):
        l, c = self.getpos(); return self.lines[l - 1] + c
    def skipped(self, tag, attrs):
        a = dict(attrs)
        if tag in T_SKIP_TAGS or a.get("id") in T_SKIP_ID or "data-tool" in a or "data-photo" in a: return True
        if tag == "a" and re.match(r"(tel|mailto):", a.get("href") or ""): return True
        return bool(T_SKIP_CLASS & set((a.get("class") or "").split()))
    def handle_starttag(self, tag, attrs):
        start = self.pos(); txt = self.get_starttag_text()
        parent_skip = self.stack[-1]["skip"] if self.stack else False
        if self.stack and tag in T_BLOCK:
            for e in self.stack: e["block"] = True
        if tag in T_VOID: return
        self.stack.append({"tag": tag, "start": start, "inner": start + len(txt), "skip": parent_skip or self.skipped(tag, attrs),
                           "text": False, "block": False})
    def handle_startendtag(self, tag, attrs):
        if self.stack and tag in T_BLOCK:
            for e in self.stack: e["block"] = True
    def handle_endtag(self, tag):
        if tag in T_VOID: return
        idx = next((i for i in range(len(self.stack) - 1, -1, -1) if self.stack[i]["tag"] == tag), None)
        if idx is None: return
        end = self.pos()
        while len(self.stack) > idx + 1: self.stack.pop()  # nicht geschlossene Elemente
        e = self.stack.pop()
        if e["text"] and not e["block"] and not e["skip"]:
            self.hosts.append((e["start"], e["inner"], end, tag))
    def _text(self, data):
        if self.stack and data.replace("­", "").strip(" \t\n\r\f"): self.stack[-1]["text"] = True
    def handle_data(self, data): self._text(data)
    def handle_entityref(self, name): self._text("&" + name + ";")
    def handle_charref(self, name): self._text("&#" + name + ";")

T_ALL = {}   # Text-Schlüssel -> {"routes": set(), "n": Anzahl Stellen}
T_KEYS = {}  # Bereich -> [Stellen-Schlüssel]
def tag_texts(html, scope):
    # Wort-Animation der Startseite (vom Skript erzeugt, beim Abgreifen mitgekommen) zurück zu normalem Text,
    # sonst wäre jedes Wort der Hauptüberschrift einzeln zu bearbeiten. Das Skript zerlegt sie im Browser wieder.
    html = re.sub(r'<span class="w"><span style="--i:\d+">([^<]*)</span></span>', r'\1', html)
    p = _Tagger(html); p.feed(html); p.close()
    hosts = sorted(p.hosts)
    outer = []
    for h in hosts:  # nur äußerste Elemente (keine verschachtelten Schlüssel)
        if outer and h[0] < outer[-1][2]: continue
        outer.append(h)
    seen = {}; out = []; last = 0
    for start, inner, end, tag in outer:
        n = tnorm(html[inner:end])
        occ = seen.get(n, 0); seen[n] = occ + 1
        pk = hashlib.sha1(f"{scope}|{occ}|{n}".encode()).hexdigest()[:10]
        gk = hashlib.sha1(n.encode()).hexdigest()[:10]
        g = T_ALL.setdefault(gk, {"routes": set(), "n": 0}); g["routes"].add(scope); g["n"] += 1
        T_KEYS.setdefault(scope, []).append(pk)
        at = start + 1 + len(tag)
        out.append(html[last:at] + f' data-t="{pk}~{gk}"'); last = at
    out.append(html[last:])
    return "".join(out).replace(WS, " ")

# ---------- CSS ----------
css = src[src.index("<style>") + 7: src.index("</style>")]
fonts_css = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "fonts-cache", "fonts.css")).read()
faces = []
for subset, block in re.findall(r"/\* ([a-z-]+) \*/\s*(@font-face \{.*?\})", fonts_css, re.S):
    if subset not in ("latin", "latin-ext"): continue
    u = re.search(r"url\((https://[^)]+)\)", block).group(1)
    fn = hashlib.sha1(u.encode()).hexdigest()[:12] + ".woff2"
    shutil.copy(os.path.join(os.path.dirname(os.path.abspath(__file__)), "fonts-cache", fn), os.path.join(TDIR, "assets/fonts", fn))
    faces.append(block.replace(u, "fonts/" + fn))
extra_css = """
/* WordPress */
html { background: #0f1d2e; -webkit-text-size-adjust: 100%; }
body { margin: 0; }
img { max-width: 100%; }
body.admin-bar .site-header { top: var(--wp-admin--admin-bar--height, 0px); }
.cu-arrive .curtain { transform: none; }
.cu-arrive .curtain svg { opacity: 1; }
.cu-arrive .curtain path { stroke-dashoffset: 0; }
.hp { position: absolute !important; left: -9999px !important; width: 1px; height: 1px; overflow: hidden; }
.form-msg.ok { color: #1b6b3a; font-weight: 600; }
.form-msg.err { color: #a12a2a; font-weight: 600; }
button[disabled] { opacity: .7; cursor: wait; }
.wp-prose { max-width: 48rem; display: grid; gap: 16px; }
.wp-prose h2 { font-size: 1.5rem; margin-top: 18px; }
.wp-prose h3 { font-size: 1.2rem; margin-top: 10px; }
.wp-prose p, .wp-prose li { color: #2c3a4f; font-size: 1.08rem; }
.wp-prose img { height: auto; border-radius: var(--r); }
.wp-prose ul, .wp-prose ol { padding-left: 1.2em; display: grid; gap: 6px; }
"""
open(os.path.join(TDIR, "assets/site.css"), "w", encoding="utf-8").write("\n".join(faces) + "\n" + DATA_RE.sub(data_to_file, css) + extra_css)

# ---------- JavaScript ----------
a = src.index("<script>", src.index('<script type="application/ld+json">')) + 8
js = src[a: src.index("</script>", a)]
js = DATA_RE.sub(lambda m: data_to_file(m), js)
# Bildpfade im Fotoverzeichnis (PHOTOS) bleiben absolute Theme-Pfade
def cut(s, start, end, new):
    i = s.index(start); j = s.index(end, i)
    return s[:i] + new + s[j:]
# Router der Vorschau entfernen (WordPress liefert echte Seiten)
js = cut(js, "/* Seitenwechsel (in WordPress echte Seiten) */", "/* Situationsbezogene Schaltflächen", "")
js = cut(js, "/* Link auf die gerade offene Seite", 'document.getElementById("f-file")', "/*__NAV__*/\n\n")
js = js.replace('if ((location.hash.slice(1) || "start") === "kontakt") {', 'try { sessionStorage.setItem("bsvAnliegen", JSON.stringify(pendingAnliegen)); } catch (_) {}\n  if (BSV.route === "kontakt") {')
js = js.replace("""if (e.target.closest('a[href="#kontakt"]')) pendingAnliegen = null; return; }""",
                """if (e.target.closest('a[href="#kontakt"], a[href$="/kontakt/"]')) { pendingAnliegen = null; try { sessionStorage.removeItem("bsvAnliegen"); } catch (_) {} } return; }""")
js = cut(js, 'document.getElementById("kontaktformular").addEventListener("submit"', "/* ---------- Hero:", r'''(function () {
  const form = document.getElementById("kontaktformular"); if (!form) return;
  const ts = form.querySelector('[name="ts"]'); if (ts) ts.value = Math.floor(Date.now() / 1000);
  form.addEventListener("submit", async e => {
    e.preventDefault();
    const msg = document.getElementById("form-msg"), btn = form.querySelector('button[type="submit"]');
    msg.classList.remove("ok", "err");
    if (!form.reportValidity()) return;
    const old = btn.innerHTML; btn.disabled = true; btn.textContent = "Wird gesendet …";
    try {
      const fd = new FormData(form), inp = form.querySelector('input[type="file"]');
      if (inp && inp.files.length) {
        btn.textContent = "Fotos werden vorbereitet …";
        const small = await shrinkPhotos(inp.files);
        fd.delete(inp.name); small.forEach(f => fd.append(inp.name, f, f.name));
        btn.textContent = "Wird gesendet …";
      }
      const r = await fetch(BSV.rest, { method: "POST", body: fd, credentials: "same-origin" });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.message || "");
      form.reset(); if (ts) ts.value = Math.floor(Date.now() / 1000);
      document.getElementById("f-file-txt").textContent = "Fotos auswählen";
      msg.textContent = "Vielen Dank, Ihre Anfrage ist angekommen. Ich melde mich kurzfristig bei Ihnen."; msg.classList.add("ok");
    } catch (err) {
      msg.textContent = (err.message ? err.message + " " : "Das hat leider nicht geklappt. ") + "Sie erreichen mich auch telefonisch unter 0179 6933684."; msg.classList.add("err");
    }
    btn.disabled = false; btn.innerHTML = old;
  });
})();

''')
NAV = r'''/* Seitenwechsel in WordPress: Vorhang, dann echte Seite laden */
(function () {
  const c = document.getElementById("curtain"), root = document.documentElement, U = BSV.urls;
  const fix = scope => scope.querySelectorAll && scope.querySelectorAll('a[href^="#"]').forEach(a => {
    const k = a.getAttribute("href").slice(1); if (U[k]) a.setAttribute("href", U[k]);
  });
  fix(document);
  new MutationObserver(ms => ms.forEach(m => fix(m.target))).observe(document.body, { childList: true, subtree: true });
  if (root.classList.contains("cu-arrive")) requestAnimationFrame(() => requestAnimationFrame(() => {
    root.classList.remove("cu-arrive"); c.classList.add("leave"); setTimeout(() => c.classList.remove("leave"), 1100);
  }));
  document.addEventListener("click", e => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest("a[href]"); if (!a || a.target || a.hasAttribute("download")) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || /^\/wp-(admin|login|content|json)/.test(u.pathname)) return;
    if (u.pathname === location.pathname) {
      if (u.hash && u.hash.length > 1) return;
      e.preventDefault(); scrollTo({ top: 0, behavior: REDUCED ? "auto" : "smooth" }); return;
    }
    if (REDUCED) return;
    e.preventDefault();
    try { sessionStorage.setItem("bsvNav", "1"); } catch (_) {}
    c.classList.remove("leave"); c.classList.add("cover");
    setTimeout(() => { location.href = u.href; }, 950);
  });
  addEventListener("pageshow", e => { if (e.persisted) { c.classList.remove("cover", "leave"); root.classList.remove("cu-arrive"); } });
  document.querySelectorAll("[data-nav]").forEach(a => { if (a.dataset.nav === BSV.nav) a.setAttribute("aria-current", "page"); });
  if (BSV.route === "kontakt") {
    try {
      const s = sessionStorage.getItem("bsvAnliegen"); sessionStorage.removeItem("bsvAnliegen");
      if (s) { pendingAnliegen = JSON.parse(s); if (applyAnliegen()) setTimeout(() => document.getElementById("kontaktformular").scrollIntoView(), 60); }
    } catch (_) {}
  }
  applyReveal(document);
})();
'''
js = js.replace("/*__NAV__*/", NAV)
# Elemente, die es nur auf einzelnen Seiten gibt: fehlende Elemente ersetzt ein leerer Platzhalter
js = js.replace("document.getElementById(", "$id(")
for lid in ("home-tiles", "all-tiles", "dd-list", "m-list", "f-list", "f-chips", "rg-list", "rg-home", "needs"):
    a_ = f'$id("{lid}").innerHTML ='
    assert a_ in js, lid
    js = js.replace(a_, f'if (!$id("{lid}").children.length) $id("{lid}").innerHTML =')
js = 'const $id = id => document.getElementById(id) || document.createElement("div");\n' + js
js = js.replace('const h1 = document.querySelector(".hero h1");', 'const h1 = document.querySelector(".hero h1"); if (!h1) return;')
# Startseite: Intro nur dort, sonst sofort Hero/Seite aufbauen
open(os.path.join(TDIR, "assets/site.js"), "w", encoding="utf-8").write(js)

# ---------- Seiteninhalte ----------
pages = {}
for k, v in R.items():
    html = fix(v["html"])
    if k == "kontakt":
        html = html.replace('name="fotos" type="file"', 'name="fotos[]" type="file"')
        html = html.replace('<input id="f-ds" type="checkbox" required="">', '<input id="f-ds" name="einwilligung" value="ja" type="checkbox" required="">')
        html = html.replace('<form id="kontaktformular" novalidate="">', '<form id="kontaktformular" novalidate="" enctype="multipart/form-data"><div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div><input type="hidden" name="ts" value="">')
        assert 'name="fotos[]"' in html and 'name="einwilligung"' in html and 'name="website"' in html
    html = tag_texts(html, k)
    meta = {"key": k, "page": v["page"], "title": v["title"], "desc": v["desc"], "ld": v["ld"], "nav": v["nav"], "kb": v["kb"]}
    marker = "<!-- bsv:seo " + base64.b64encode(json.dumps(meta, ensure_ascii=False).encode()).decode() + " -->"
    pages[k] = {"url": URLS[k], "title": v["name"].strip(), "content": "<!-- wp:html -->\n" + marker + "\n" + html.strip() + "\n<!-- /wp:html -->"}
os.makedirs(os.path.join(OUT, "wp"), exist_ok=True)
json.dump(pages, open(os.path.join(OUT, "wp", "pages.json"), "w", encoding="utf-8"), ensure_ascii=False)

# ---------- Text-Schlüssel fürs Theme (Bearbeiten-Modus: wo kommt ein Text vor, welche Schlüssel gibt es) ----------
def esc_html(t):  # wie esc_html() in WordPress
    return t.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace('"', "&quot;").replace("'", "&#039;")
def write_texte():
    n_routes = len(R)
    # Kontaktbereich unten: Überschrift und Text je Seite (Schlüssel wie bsv_tkey() in texte.php)
    for k, v in R.items():
        kbt = v.get("kb") or {"h": "Klarheit beginnt mit einem Gespräch.", "p": "Schildern Sie mir Ihr Anliegen. Ich freue mich auf Ihre Anfrage."}
        if k == "kontakt": continue
        for f in ("h", "p"):
            gk = hashlib.sha1(tnorm(esc_html(kbt[f])).encode()).hexdigest()[:10]
            e = T_ALL.setdefault(gk, {"routes": set(), "n": 0}); e["routes"].add(k); e["n"] += 1
    g = {gk: [v["n"], n_routes if "chrome" in v["routes"] else len(v["routes"])] for gk, v in T_ALL.items() if v["n"] > 1 or "chrome" in v["routes"]}
    json.dump({"g": g, "gall": sorted(T_ALL), "keys": T_KEYS}, open(os.path.join(TDIR, "inc/texte.json"), "w", encoding="utf-8"), separators=(",", ":"))
    print(sum(len(x) for x in T_KEYS.values()), "bearbeitbare Textstellen,", len(g), "davon mehrfach")

# ---------- Routen-Daten fürs Theme ----------
routes = {}
for k, v in R.items():
    routes[k] = {"page": v["page"], "title": v["title"], "desc": v["desc"], "ld": v["ld"], "nav": v["nav"], "kb": v["kb"], "url": URLS[k]}
hero = re.search(r'"hero":\s*\{"src":\s*"([^"]+)"', js)
ldb = json.loads(cap["chrome"]["ldStatic"])
ldb["logo"] = "https://bsv-niewerth.de" + ASSET_URL + "icons/icon-512.png"
ldb["image"] = "https://bsv-niewerth.de" + ASSET_URL + "og/start.jpg"
json.dump({"routes": routes, "ld": json.dumps(ldb, ensure_ascii=False), "urls": URLS, "hero": hero.group(1) if hero else ""}, open(os.path.join(TDIR, "inc/routes.json"), "w", encoding="utf-8"), ensure_ascii=False)

# ---------- Fotos zum Austauschen im WordPress-Menü „Fotos“ ----------
pm = re.search(r"const PHOTOS = ", js)
PH, _ = json.JSONDecoder().raw_decode(js[pm.end():])
def page_name(k):
    fixed = {"start": "Startseite", "ueber-mich": "Über mich", "kontakt": "Kontakt", "leistungen": "Leistungen"}
    if k in fixed: return fixed[k]
    h = R[k].get("h1", "").replace("\u00ad", "").strip()
    return ("Ratgeber: " + h.split(":")[0]) if k.startswith("ratgeber-") else h
SLOT = {
    "hero": ("Großes Bild oben auf der Startseite", "Querformat, mindestens 2000 Pixel breit. Das Bild wird je nach Bildschirm beschnitten."),
    "about": ("Porträt im Abschnitt „André Niewerth“", "Hochformat 4:5, Gesicht im oberen Drittel."),
    "andre-ueber": ("André am Logo, Kopfbereich „Über mich“", "Nur ein freigestelltes Bild (PNG mit durchsichtigem Hintergrund) verwenden, sonst erscheint ein Rechteck vor dem gezeichneten Logo."),
    "andre-start": ("André vor dem Logo, Bild „Mein Anspruch“", "Nur ein freigestelltes Bild (PNG mit durchsichtigem Hintergrund) verwenden, sonst erscheint ein Rechteck vor dem gezeichneten Logo."),
    "andre-avatar": ("Rundes Profilbild", "Quadratisch, Gesicht mittig. Erscheint im Kontaktbereich unten auf fast allen Seiten, auf der Kontaktseite und bei den Ratgeber-Artikeln."),
    "z-ortstermin": ("Bild im Abschnitt „Ortstermin“", ""), "z-ursache": ("Bild im Abschnitt „Ursache“", ""),
    "z-baustelle": ("Bild im Abschnitt „Baustelle“", ""), "z-mess": ("Bild im Abschnitt „Messung vor Ort“", ""),
}
chrome_keys = set()
for v in cap["chrome"].values():
    if isinstance(v, str): chrome_keys |= set(re.findall(r'data-photo="([^"]+)"', v))
used = {}
for k, v in R.items():
    for key in re.findall(r'data-photo="([^"]+)"', v["html"]):
        used.setdefault(key, [])
        if k not in used[key]: used[key].append(k)
slots = {}
for key in list(used) + [k for k in PH if k not in used]:
    if key not in PH: continue
    f = PH[key]; fn = os.path.join(TDIR, "assets/img", os.path.basename(f["src"]))
    im = Image.open(fn) if os.path.exists(fn) else None
    if key in SLOT: label, hint = SLOT[key]
    elif key.endswith("-3"): label, hint = "Zweites Bild „Im Detail“ (klein, überlappend)", ""
    elif key.endswith("-2"): label, hint = "Bild „Im Detail“", ""
    else: label, hint = "Hauptbild der Leistungsseite", ""
    if f.get("ar") and not hint: hint = "Das Bild wird vollständig im eigenen Seitenverhältnis gezeigt."
    slots[key] = {"label": label, "hint": hint, "src": f["src"], "alt": f.get("alt", ""),
                  "w": im.width if im else 0, "h": im.height if im else 0,
                  "alpha": bool(im and im.mode in ("RGBA", "LA")), "all": key in chrome_keys, "ar": bool(f.get("ar")),
                  "pages": [[k, page_name(k), URLS[k]] for k in used.get(key, [])]}
json.dump(slots, open(os.path.join(TDIR, "inc/fotos.json"), "w", encoding="utf-8"), ensure_ascii=False)
print(len(slots), "Foto-Plätze für das Menü „Fotos“")

# ---------- Rahmen (Kopf/Fuß) ----------
ch = {k: fix(v) for k, v in cap["chrome"].items() if k != "ldStatic"}
for k_ in ch:
    if k_ not in ("footer", "kontaktband"): ch[k_] = ch[k_].replace(WS, " ")   # nicht bearbeitbar: Merker gleich umwandeln
favicon = re.search(r'<link rel="icon"[^>]*>', src).group(0)
ch["footer"] = tag_texts(ch["footer"], "chrome")
kb = tag_texts(ch["kontaktband"], "chrome")
kb = kb.replace('<h2 id="kb-h">Klarheit beginnt mit einem Gespräch.</h2>', '<h2 data-t="<?php echo bsv_tkey(esc_html($kb["h"])); ?>" id="kb-h"><?php echo esc_html($kb["h"]); ?></h2>')
kb = kb.replace('<p id="kb-p">Schildern Sie mir Ihr Anliegen. Ich freue mich auf Ihre Anfrage.</p>', '<p data-t="<?php echo bsv_tkey(esc_html($kb["p"])); ?>" id="kb-p"><?php echo esc_html($kb["p"]); ?></p>')
kb = kb.replace('id="kb-cta"', 'id="kb-cta"<?php if (!empty($kb["thema"])) echo \' data-thema="\' . esc_attr($kb["thema"]) . \'"\'; ?>')
kb = kb.replace('<b id="kb-b">Anfrage senden</b>', '<b id="kb-b"><?php echo esc_html($kb["b"]); ?></b>')
kb = kb.replace('<small id="kb-s">info@bsv-niewerth.de</small>', '<small id="kb-s"><?php echo esc_html($kb["s"]); ?></small>')
assert kb.count("<?php") == 7, kb[:400]

header = f'''<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f1d2e">
<script>(function(){{var r=document.documentElement,n=null;try{{n=sessionStorage.getItem("bsvNav");sessionStorage.removeItem("bsvNav")}}catch(e){{}}if(n&&!matchMedia("(prefers-reduced-motion: reduce)").matches)r.classList.add("cu-arrive");<?php if (bsv_route_key() === 'start' && !bsv_bearbeiten_aktiv()) : ?>if(!n)r.classList.add("intro-on");<?php endif; ?>}})();</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?> data-route="<?php echo esc_attr(bsv_route_key() ?: 'seite'); ?>">
<?php wp_body_open(); ?>
{ch["sprite"]}
<?php if (bsv_route_key() === 'start') : ?>
{ch["intro"]}
<?php endif; ?>
{ch["curtain"]}
{ch["header"]}
{ch["mnav"]}
<main id="inhalt">
'''
footer = f'''</main>
{ch["zoom"]}
<?php $kb = bsv_kontaktband(); if ($kb) : ?>
{kb}
<?php endif; ?>
{ch["footer"]}
{ch["callbar"]}
<?php wp_footer(); ?>
</body>
</html>
'''
write_texte()
assert WS not in header and WS not in footer and not any(WS in v_["content"] for v_ in pages.values()), "Merker übrig"
open(os.path.join(TDIR, "header.php"), "w", encoding="utf-8").write(header)
open(os.path.join(TDIR, "footer.php"), "w", encoding="utf-8").write(footer)

# Statische Dateien
here = os.path.dirname(os.path.abspath(__file__))
pages_root = os.path.dirname(os.path.dirname(here))
for f in ("apple-touch-icon.png", "og-image.jpg"):
    shutil.copy(os.path.join(pages_root, f), os.path.join(TDIR, "assets", f))
for f in os.listdir(os.path.join(here, "theme-php")):
    t = open(os.path.join(here, "theme-php", f), encoding="utf-8").read().replace("{{VERSION}}", VERSION)
    if "{{BRAND}}" in t:
        t = t.replace("{{BRAND}}", re.search(r'<a class="brand"[\s\S]*?</a>', ch["header"]).group(0).replace('<a class="brand"', '<span class="brand"').replace("</a>", "</span>"))
    open(os.path.join(TDIR, f), "w", encoding="utf-8").write(t)
Image.open(os.path.join(pages_root, "og-image.jpg")).convert("RGB").resize((1200, 900)).save(os.path.join(TDIR, "screenshot.png"))

gen = os.path.join(here, "generated")
for sub in ("icons", "og", "pdf"):
    if os.path.isdir(os.path.join(gen, sub)):
        shutil.copytree(os.path.join(gen, sub), os.path.join(TDIR, "assets", sub), dirs_exist_ok=True)
json.dump({"name": "BSV Niewerth – Bau-Sachverständigenbüro", "short_name": "BSV Niewerth", "start_url": "/", "display": "browser",
           "background_color": "#0f1d2e", "theme_color": "#0f1d2e", "lang": "de",
           "icons": [{"src": "icon-192.png", "sizes": "192x192", "type": "image/png"}, {"src": "icon-512.png", "sizes": "512x512", "type": "image/png"},
                     {"src": "icon-maskable-512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable"}]},
          open(os.path.join(TDIR, "assets", "icons", "site.webmanifest"), "w", encoding="utf-8"), ensure_ascii=False)
zp = os.path.join(OUT, "wp", THEME + ".zip")
with zipfile.ZipFile(zp, "w", zipfile.ZIP_DEFLATED) as z:
    for root, _, files in os.walk(TDIR):
        for f in files:
            p = os.path.join(root, f)
            z.write(p, os.path.relpath(p, OUT))
import hashlib as _h
open(os.path.join(OUT, "wp", THEME + ".sha256"), "w").write(_h.sha256(open(zp, "rb").read()).hexdigest())
print("Theme", VERSION, "->", zp, os.path.getsize(zp) // 1024, "KB;", len(pages), "Seiten")
