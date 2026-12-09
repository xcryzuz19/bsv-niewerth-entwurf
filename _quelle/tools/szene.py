#!/usr/bin/env python3
"""Aufruf: python3 tools/szene.py startseite.html
Erzeugt die Vektor-Szenen (Logo, Leuchten, Lichtlinie, Schimmer) für
Über-mich-Kopf (hp-) und Startseiten-Karte (st-) und setzt sie in startseite.html ein."""
import re, sys

SRC = sys.argv[1]
s = open(SRC, encoding="utf-8").read()

# Buchstaben "BSV" aus dem Kopf-Logo übernehmen (gleiche Geometrie wie die Marke)
hdr = s[s.index('<svg class="brand-mark"'):]
hdr = hdr[:hdr.index("</svg>")]
LET = re.findall(r'<path d="([^"]+)" style="fill:var\(--logo-ink\)"', hdr)[0]
LET = re.sub(r"(\d+\.\d{2})\d+", r"\1", LET)          # 2 Nachkommastellen reichen

ROOF = "M-242.6 -175.46 L0 -293.78 L242.6 -175.46 L242.6 -145.42 L0 -263.74 L-242.6 -145.42 Z"
ROOF_TOP = "M-242.6 -175.46 L0 -293.78 L242.6 -175.46 L242.6 -170.46 L0 -288.78 L-242.6 -170.46 Z"
ROOF_UNDER = "M-242.6 -145.42 L0 -263.74 L242.6 -145.42 L242.6 -137.42 L0 -255.74 L-242.6 -137.42 Z"
MX, MY = 268.6, -145.46
CHECK = "M251.6 -144.46 L263.6 -132.46 L286.6 -157.46"


def scene(p, vb, tf, *, card=False, sub=None, dim=1.0, flare=(-390, 390), glow=None, beam=None, person=None, contact=None):
    W, H = vb
    gx, gy, gr = glow
    o = []
    a = o.append
    # ---------- statische Ebene ----------
    a(f'<svg class="ls-static" viewBox="0 0 {W} {H}" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">')
    a("<defs>")
    a(f'<path id="{p}L" d="{LET}"/>')
    a(f'<path id="{p}R" d="{ROOF}"/>')
    a(f'<radialGradient id="{p}g1" gradientUnits="userSpaceOnUse" cx="{gx}" cy="{gy}" r="{gr}" gradientTransform="translate({gx} {gy}) scale(1 .82) translate({-gx} {-gy})">'
      '<stop offset="0" stop-color="#2b7cff" stop-opacity=".62"/><stop offset=".28" stop-color="#1c5cd0" stop-opacity=".34"/>'
      '<stop offset=".62" stop-color="#123a80" stop-opacity=".12"/><stop offset="1" stop-color="#0f1d2e" stop-opacity="0"/></radialGradient>')
    a(f'<radialGradient id="{p}g2"><stop offset="0" stop-color="#6fb4ff" stop-opacity=".75"/><stop offset=".35" stop-color="#2f7cff" stop-opacity=".32"/><stop offset="1" stop-color="#1c5cd0" stop-opacity="0"/></radialGradient>')
    a(f'<radialGradient id="{p}g3"><stop offset="0" stop-color="#d9ecff" stop-opacity=".9"/><stop offset=".25" stop-color="#7cbcff" stop-opacity=".45"/><stop offset="1" stop-color="#2f7cff" stop-opacity="0"/></radialGradient>')
    a(f'<linearGradient id="{p}rf" gradientUnits="userSpaceOnUse" x1="-243" y1="-300" x2="243" y2="-140"><stop offset="0" stop-color="#62aeff"/><stop offset=".48" stop-color="#3f8ef6"/><stop offset="1" stop-color="#2468d0"/></linearGradient>')
    a(f'<linearGradient id="{p}lf" gradientUnits="userSpaceOnUse" x1="0" y1="-142" x2="0" y2="2"><stop offset="0" stop-color="#f6f9fd"/><stop offset=".5" stop-color="#dbe4ef"/><stop offset="1" stop-color="#a8b8cd"/></linearGradient>')
    a(f'<linearGradient id="{p}mf" gradientUnits="userSpaceOnUse" x1="225" y1="-190" x2="320" y2="-90"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#cdd8e7"/></linearGradient>')
    a(f'<radialGradient id="{p}lens" cx=".38" cy=".34" r=".75"><stop offset="0" stop-color="#7fbaff" stop-opacity=".28"/><stop offset="1" stop-color="#173d78" stop-opacity=".1"/></radialGradient>')
    a(f'<linearGradient id="{p}fl" x1="0" x2="1"><stop offset="0" stop-color="#3f8cff" stop-opacity="0"/><stop offset=".22" stop-color="#3f8cff" stop-opacity=".55"/>'
      '<stop offset=".5" stop-color="#ffffff"/><stop offset=".78" stop-color="#3f8cff" stop-opacity=".55"/><stop offset="1" stop-color="#3f8cff" stop-opacity="0"/></linearGradient>')
    a(f'<radialGradient id="{p}fg"><stop offset="0" stop-color="#3d8bff" stop-opacity=".7"/><stop offset=".5" stop-color="#2a6fe0" stop-opacity=".25"/><stop offset="1" stop-color="#2a6fe0" stop-opacity="0"/></radialGradient>')
    a(f'<filter id="{p}b16" x="-30%" y="-60%" width="160%" height="220%"><feGaussianBlur stdDeviation="16"/></filter>')
    a(f'<filter id="{p}b8" x="-30%" y="-60%" width="160%" height="220%"><feGaussianBlur stdDeviation="8"/></filter>')
    a(f'<filter id="{p}b5" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="5"/></filter>')
    a(f'<mask id="{p}rm" maskUnits="userSpaceOnUse" x="-400" y="-400" width="800" height="600"><rect x="-400" y="-400" width="800" height="600" fill="#fff"/><circle cx="{MX}" cy="{MY}" r="57" fill="#000"/></mask>')
    if card:
        a(f'<radialGradient id="{p}bg" gradientUnits="userSpaceOnUse" cx="{W/2}" cy="{H*.42}" r="{W*.78}"><stop offset="0" stop-color="#16345f"/><stop offset=".55" stop-color="#0f2240"/><stop offset="1" stop-color="#0a1424"/></radialGradient>')
    a("</defs>")
    if card:
        a(f'<rect width="{W}" height="{H}" fill="url(#{p}bg)"/>')
    # großes Leuchten hinter dem Logo
    a(f'<rect x="{gx-gr}" y="{gy-gr}" width="{2*gr}" height="{2*gr}" fill="url(#{p}g1)"/>')
    if beam:  # Lichtkegel von oben auf den Dachfirst
        bx, by, brx, bry = beam
        a(f'<ellipse cx="{bx}" cy="{by}" rx="{brx}" ry="{bry}" fill="url(#{p}g2)"/>')
        a(f'<ellipse cx="{bx}" cy="{by + bry*.18}" rx="{brx*.3}" ry="{bry*.72}" fill="url(#{p}g3)" opacity=".55"/>')
    a(f'<g transform="{tf}">')
    # Dach: Leuchten, Unterkante, Fläche, Lichtkante
    a(f'<g mask="url(#{p}rm)">')
    a(f'<use href="#{p}R" fill="#2f7cff" opacity=".85" filter="url(#{p}b16)"/>')
    a(f'<path d="{ROOF_UNDER}" fill="#0d3270"/>')
    a(f'<use href="#{p}R" fill="url(#{p}rf)"/>')
    a(f'<path d="{ROOF_TOP}" fill="#bfe0ff" opacity=".5"/>')
    a("</g>")
    # Buchstaben: Schatten, Tiefe, Fläche
    a(f'<g opacity="{dim}">')
    a(f'<use href="#{p}L" transform="translate(-6 16)" fill="#01060f" opacity=".6" filter="url(#{p}b8)"/>')
    depth = ["#122036", "#16263f", "#1b2d48", "#223654", "#2b4163", "#365077"]
    for k, col in zip(range(6, 0, -1), depth):
        a(f'<use href="#{p}L" x="{-0.6*k:.1f}" y="{1.3*k:.1f}" fill="{col}"/>')
    a(f'<use href="#{p}L" fill="url(#{p}lf)"/>')
    # Lupe
    a(f'<circle cx="{MX-2.4}" cy="{MY+5.2}" r="40.5" fill="none" stroke="#1b2d48" stroke-width="15"/>')
    a(f'<path d="M{301.13-2.4} {-112.93+5.2} L{309.61-2.4} {-104.45+5.2}" stroke="#1b2d48" stroke-width="13"/>')
    a(f'<path d="M{309.61-2.4} {-104.45+5.2} L{340.72-2.4} {-73.33+5.2}" stroke="#1b2d48" stroke-width="24" stroke-linecap="round"/>')
    a(f'<circle cx="{MX}" cy="{MY}" r="33" fill="url(#{p}lens)"/>')
    a(f'<circle cx="{MX}" cy="{MY}" r="40.5" fill="none" stroke="url(#{p}mf)" stroke-width="15"/>')
    a(f'<path d="M301.13 -112.93 L309.61 -104.45" stroke="url(#{p}mf)" stroke-width="13"/>')
    a(f'<path d="M309.61 -104.45 L340.72 -73.33" stroke="url(#{p}mf)" stroke-width="24" stroke-linecap="round"/>')
    a(f'<path d="M{MX-25} {MY-12} A28 28 0 0 1 {MX-8} {MY-26}" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" opacity=".55"/>')
    a(f'<path d="{CHECK}" fill="none" stroke="#3d95ff" stroke-width="17" stroke-linecap="round" stroke-linejoin="round" opacity=".9" filter="url(#{p}b5)"/>')
    a(f'<path d="{CHECK}" fill="none" stroke="#4da2ff" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/>')
    a(f'<path d="{CHECK}" fill="none" stroke="#cfe6ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" opacity=".7"/>')
    a("</g>")
    # Lichtlinie unter den Buchstaben (statischer Teil)
    f0, f1 = flare
    fy = 30
    a(f'<ellipse cx="{(f0+f1)/2}" cy="{fy}" rx="{(f1-f0)/2}" ry="16" fill="url(#{p}fg)"/>')
    a(f'<rect x="{f0}" y="{fy-1.2}" width="{f1-f0}" height="2.4" fill="url(#{p}fl)"/>')
    if sub:
        sy, size, length = sub
        a(f'<text x="0" y="{sy}" text-anchor="middle" font-size="{size}" textLength="{length}" lengthAdjust="spacing" fill="#e8eef7" '
          f'style="font-family:var(--font-head);font-weight:600">Bausachverständigenbüro Niewerth</text>')
    a("</g>")
    if contact:  # weicher Schatten, wo der Arm auf dem Dach liegt
        cx_, cy_, rx_, ry_, ang = contact
        a(f'<ellipse cx="{cx_}" cy="{cy_}" rx="{rx_}" ry="{ry_}" transform="rotate({ang} {cx_} {cy_})" fill="#020913" opacity=".55" filter="url(#{p}b5)"/>')
    a("</svg>")
    # ---------- bewegte Ebene (ohne Filter, eigene Ebene) ----------
    a(f'<svg class="ls-fx" viewBox="0 0 {W} {H}" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">')
    a("<defs>")
    a(f'<linearGradient id="{p}sh" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".95"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>')
    a(f'<radialGradient id="{p}hs"><stop offset="0" stop-color="#ffffff"/><stop offset=".3" stop-color="#bfe0ff" stop-opacity=".8"/><stop offset="1" stop-color="#3f8cff" stop-opacity="0"/></radialGradient>')
    a(f'<mask id="{p}sm" maskUnits="userSpaceOnUse" x="-400" y="-400" width="800" height="600">'
      f'<use href="#{p}L" fill="#fff"/><use href="#{p}R" fill="#fff" mask="url(#{p}rm)"/>'
      f'<circle cx="{MX}" cy="{MY}" r="40.5" fill="none" stroke="#fff" stroke-width="15"/>'
      f'<path d="M301.13 -112.93 L340.72 -73.33" stroke="#fff" stroke-width="24" stroke-linecap="round"/></mask>')
    a("</defs>")
    a(f'<g transform="{tf}">')
    a(f'<g mask="url(#{p}sm)" opacity="{min(1, dim + .25):.2f}"><g class="ls-shine"><rect x="-70" y="-330" width="110" height="420" transform="skewX(-24)" fill="url(#{p}sh)"/></g></g>')
    cx = (f0 + f1) / 2 if not card else 0
    a(f'<g class="ls-pulse"><ellipse cx="{cx}" cy="{fy}" rx="110" ry="7" fill="url(#{p}hs)"/><ellipse cx="{cx}" cy="{fy}" rx="22" ry="12" fill="url(#{p}hs)"/></g>')
    a(f'<g class="ls-glint"><ellipse cx="0" cy="{fy}" rx="46" ry="3.2" fill="url(#{p}hs)"/></g>')
    # Funkeln: am Glas der Lupe und auf dem First
    for i, (x, y, r) in enumerate([(MX + 22, MY - 30, 15), (0, -293.78, 19)]):
        a(f'<g class="ls-star ls-star--{i}" transform="translate({x} {y})"><ellipse rx="{r}" ry="1.3" fill="#e6f3ff"/><ellipse rx="1.3" ry="{r}" fill="#e6f3ff"/><circle r="{r*.32:.1f}" fill="url(#{p}hs)"/></g>')
    a("</g></svg>")
    # ---------- André, freigestellt ----------
    x0, y0, x1, y1 = person
    a(f'<div class="ls-person" data-photo="{p == "hp" and "andre-ueber" or "andre-start"}" style="left:{x0/W*100:.3f}%;top:{y0/H*100:.3f}%;width:{(x1-x0)/W*100:.3f}%;height:{(y1-y0)/H*100:.3f}%"></div>')
    return "".join(o)


# Über mich: Aufbau wie Andrés Bild (er lehnt mit dem Arm auf dem Dach)
HP = scene("hp", (1536, 1024), "translate(1015 660) scale(1.2)",
           sub=(88, 33, 652), glow=(1030, 430, 640), beam=(1035, 250, 150, 300),
           person=(142, 87, 831, 1024), contact=(772, 432, 62, 9, -26))
# Startseite: Logo mittig hinter ihm, Buchstaben gedämpft (wie Andrés zweites Bild)
sc = 1.4
ST = scene("st", (1000, 1000), f"translate({500 - 49*sc:.1f} 520) scale({sc})", card=True, dim=.55,
           flare=(-420, 480), glow=(500, 330, 560), beam=(500, 150, 150, 260),
           person=(500 - 425 * 1234 / 1570, 150, 500 + 425 * 1234 / 1570, 1000))

old_hp = '<div class="hero-portrait" data-photo="andre-ueber"></div>'
old_st = '<div class="statement-photo" data-photo="andre-start"></div>'
if old_hp in s:
    s = s.replace(old_hp, f'<div class="hero-portrait logo-scene">{HP}</div>')
else:
    s = re.sub(r'<div class="hero-portrait logo-scene">.*?<div class="ls-person"[^>]*></div></div>', lambda m: f'<div class="hero-portrait logo-scene">{HP}</div>', s, count=1, flags=re.S)
if old_st in s:
    s = s.replace(old_st, f'<div class="statement-photo logo-scene">{ST}</div>')
else:
    s = re.sub(r'<div class="statement-photo logo-scene">.*?<div class="ls-person"[^>]*></div></div>', lambda m: f'<div class="statement-photo logo-scene">{ST}</div>', s, count=1, flags=re.S)
open(SRC, "w", encoding="utf-8").write(s)
print("hp", len(HP), "st", len(ST))
