/* BSV Niewerth – Bearbeiten-Modus
   Texte anklicken und tippen, Fotos aus der Mediathek austauschen, speichern.
   Wird nur für angemeldete Redakteure geladen (texte.php), Besucher bekommen davon nichts. */
(() => {
  "use strict";
  const E = window.BSVE;
  if (!E || !E.rest) return;
  const D = document, root = D.documentElement;
  const read = id => { try { return JSON.parse(D.getElementById(id).textContent || "{}"); } catch (_) { return {}; } };
  const ORIG = read("bsve-orig");          // "STELLE~TEXT" -> { k: "p"|"g", o: ursprüngliches HTML }
  const STATE = new Map();                 // Element -> Zustand
  const FOTOS = {};                        // Foto-Platz -> neue Mediathek-ID (0 = Original)
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  const unwrap = x => x.replaceWith(...x.childNodes);
  const norm = h => String(h).replace(/­|&shy;|​/g, "").replace(/[ \t\n\r\f]+/g, " ").trim();
  const ICON = {
    cam: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.6"/></svg>',
    pen: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>'
  };
  let aktiv = null, gespeichert = false, verlassen = false;

  /* ---------- Seite vorbereiten ---------- */
  root.classList.add("bsv-edit");
  D.querySelectorAll(".reveal").forEach(x => x.classList.add("in"));
  try { D.querySelectorAll(REVEAL).forEach(x => x.classList.add("in")); } catch (_) {}
  D.querySelectorAll("details").forEach(d => { d.open = true; });
  // In Knöpfen kann man nicht tippen: Knöpfe mit Text darin werden zu neutralen Kästen (nur im Bearbeiten-Modus)
  D.querySelectorAll("button").forEach(b => {
    if (b.closest(".bsve-ui, #wpadminbar") || !(b.matches("[data-t]") || b.querySelector("[data-t]"))) return;
    const d = D.createElement("div");
    [...b.attributes].forEach(a => { if (!/^(type|disabled|name|value|form\w*|data-zoom|data-print)$/.test(a.name)) d.setAttribute(a.name, a.value); });
    d.append(...b.childNodes);
    b.replaceWith(d);
  });

  function prep(el) {
    el.querySelectorAll('span.w, span[style*="--i"]').forEach(unwrap);   // Wort-Animation der Startseite
    const tw = D.createTreeWalker(el, NodeFilter.SHOW_TEXT); let n;
    while ((n = tw.nextNode())) if (n.data.indexOf("­") >= 0) n.data = n.data.replace(/­/g, "");
    el.querySelectorAll('svg, a[href^="tel:"], a[href^="mailto:"], [data-photo]').forEach(x => { x.contentEditable = "false"; });
  }
  function html(el) {
    const c = el.cloneNode(true);
    c.querySelectorAll('span.w, span[style*="--i"], font, span[style]:not([class])').forEach(unwrap);
    c.querySelectorAll("div, p").forEach(x => { x.before(D.createElement("br")); unwrap(x); });
    c.querySelectorAll("[contenteditable]").forEach(x => x.removeAttribute("contenteditable"));
    return c.innerHTML.replace(/­|&shy;|​/g, "")
      .replace(/ &nbsp;|&nbsp; /g, " ")                               // Reste vom Tippen (Leerzeichen am Ende)
      .replace(/^(\s|&nbsp;|<br\s*\/?>)+|(\s|&nbsp;|<br\s*\/?>)+$/gi, "");
  }
  const textOf = h => { const t = D.createElement("template"); t.innerHTML = h; return norm(t.content.textContent || ""); };

  const els = [...D.querySelectorAll("[data-t]")].filter(el => !el.closest(".bsve-ui"));
  els.forEach(el => {
    prep(el);
    const [p, g] = el.dataset.t.split("~");
    const o = ORIG[el.dataset.t];
    const mehr = E.g[g] || [1, 1];
    const art = p === g ? "kb" : (mehr[0] > 1 ? "mehr" : "");
    STATE.set(el, { p, g, mehr, art, start: html(el), orig: o ? o.o : null, over: o ? o.k : "", scope: o ? o.k : (art === "mehr" ? "g" : "p"), changed: false });
    el.contentEditable = "true";
    el.spellcheck = true;
    el.setAttribute("aria-label", "Text bearbeiten");
  });

  /* ---------- Bedienelemente ---------- */
  const ui = (cls, inner) => { const d = D.createElement("div"); d.className = cls + " bsve-ui"; d.innerHTML = inner; D.body.append(d); return d; };
  const bar = ui("bsve-bar", `
    <span class="bsve-badge">${ICON.pen}Bearbeiten</span>
    <span class="bsve-msg" aria-live="polite"></span>
    <span class="bsve-acts">
      <button type="button" class="bsve-b bsve-ghost" data-b="hilfe">Hilfe</button>
      <button type="button" class="bsve-b bsve-ghost" data-b="verwerfen" hidden>Verwerfen</button>
      <button type="button" class="bsve-b bsve-primary" data-b="speichern" disabled>Speichern</button>
      <button type="button" class="bsve-b bsve-ghost" data-b="fertig">Fertig</button>
    </span>`);
  bar.setAttribute("role", "region"); bar.setAttribute("aria-label", "Bearbeiten-Modus");
  const msg = bar.querySelector(".bsve-msg");
  const pop = ui("bsve-pop", `
    <div class="bsve-row">
      <button type="button" data-a="b" title="Fett (Strg + B)" aria-label="Fett"><b>B</b></button>
      <button type="button" data-a="i" title="Kursiv (Strg + I)" aria-label="Kursiv"><i>I</i></button>
      <span class="bsve-sep"></span>
      <button type="button" data-a="orig" class="bsve-txt" title="Ursprünglichen Text wiederherstellen">↺ Original</button>
      <button type="button" data-a="ok" class="bsve-txt bsve-ok">Fertig</button>
    </div>
    <div class="bsve-scope" hidden><span class="bsve-where"></span>
      <span class="bsve-seg" role="group" aria-label="Wo ändern?"><button type="button" data-s="g">Überall ändern</button><button type="button" data-s="p">Nur hier</button></span>
    </div>
    <div class="bsve-info" hidden></div>`);
  pop.hidden = true;
  const note = ui("bsve-note", "");
  note.hidden = true;
  const layer = ui("bsve-flayer", "");
  const fmenu = ui("bsve-fmenu", "");
  fmenu.hidden = true;

  let noteT = 0;
  function zeige(htmlText, opt = {}) {
    clearTimeout(noteT);
    note.className = "bsve-note bsve-ui" + (opt.fehler ? " is-fehler" : "");
    note.innerHTML = `<div>${htmlText}</div>` + (opt.knopf ? `<button type="button" class="bsve-b bsve-primary" data-n="go">${esc(opt.knopf)}</button>` : "") + '<button type="button" class="bsve-x" data-n="x" aria-label="Schließen">×</button>';
    note.hidden = false;
    note.querySelector('[data-n="x"]').onclick = () => { note.hidden = true; };
    if (opt.knopf) note.querySelector('[data-n="go"]').onclick = opt.tun;
    if (!opt.bleibt) noteT = setTimeout(() => { note.hidden = true; }, opt.fehler ? 12000 : 5000);
  }

  function offen() {
    let n = 0;
    STATE.forEach(s => { if (s.changed) n++; });
    return n + Object.keys(FOTOS).length;
  }
  function update() {
    const n = offen();
    msg.textContent = n ? `${n} ${n === 1 ? "Änderung" : "Änderungen"} noch nicht gespeichert`
      : gespeichert ? "Gespeichert. Alles ist online." : (matchMedia("(hover: none)").matches ? "Tippen Sie auf einen Text oder ein Foto." : "Klicken Sie auf einen Text oder ein Foto.");
    bar.classList.toggle("is-offen", n > 0);
    bar.classList.toggle("is-ok", !n && gespeichert);
    bar.querySelector('[data-b="speichern"]').disabled = !n;
    bar.querySelector('[data-b="verwerfen"]').hidden = !n;
  }
  function check(el) {
    const s = STATE.get(el);
    s.changed = norm(html(el)) !== norm(s.start);
    el.classList.toggle("bsve-neu", s.changed);
    update();
  }

  /* ---------- Text bearbeiten ---------- */
  function wo(s) {
    if (s.art === "kb") return "Kontaktbereich: gilt für alle Seiten mit diesem Text.";
    const [n, seiten] = s.mehr;
    if (seiten >= Object.keys(BSV.urls || {}).length && seiten > 3) return `Dieser Text steht auf allen Seiten.`;
    return seiten > 1 ? `Dieser Text steht ${n}-mal auf ${seiten} Seiten.` : `Dieser Text steht ${n}-mal auf dieser Seite.`;
  }
  function popFuellen() {
    const s = STATE.get(aktiv);
    const sc = pop.querySelector(".bsve-scope"), info = pop.querySelector(".bsve-info");
    sc.hidden = s.art !== "mehr";
    info.hidden = s.art !== "kb";
    if (s.art === "mehr") {
      sc.querySelector(".bsve-where").textContent = wo(s);
      sc.querySelectorAll("[data-s]").forEach(b => b.setAttribute("aria-pressed", String(b.dataset.s === s.scope)));
    }
    if (s.art === "kb") info.textContent = wo(s);
    pop.querySelector('[data-a="orig"]').hidden = !(s.orig != null || s.changed);
  }
  function platz() {
    if (!aktiv || pop.hidden) return;
    const r = aktiv.getBoundingClientRect(), pw = pop.offsetWidth, ph = pop.offsetHeight;
    const hd = D.querySelector(".site-header"), ab = D.getElementById("wpadminbar");
    const oben = Math.max(hd ? hd.getBoundingClientRect().bottom : 0, ab ? ab.getBoundingClientRect().bottom : 0, 0) + 8;
    const unten = innerHeight - bar.offsetHeight - 8;
    let top = r.top - ph - 10;
    if (top < oben) top = r.bottom + 10;
    if (top + ph > unten) top = Math.max(oben, unten - ph);
    const left = Math.min(Math.max(8, r.left), innerWidth - pw - 8);
    pop.style.transform = `translate(${Math.round(left)}px, ${Math.round(top)}px)`;
  }
  function oeffnen(el) {
    if (aktiv === el) return;
    aktiv = el;
    const s = STATE.get(el);
    s.focusStart = el.innerHTML;
    fmenu.hidden = true;
    pop.hidden = false;
    popFuellen();
    platz();
  }
  function schliessen(el) {
    const s = STATE.get(el);
    if (!textOf(html(el))) {
      el.innerHTML = s.focusStart;
      zeige("Ein Text kann nicht ganz leer sein. Er wurde wiederhergestellt.", { fehler: true });
    }
    check(el);
    // gleicher Text an weiteren Stellen dieser Seite: gleich mit anzeigen
    if (s.changed && (s.scope === "g" || s.art === "kb")) {
      STATE.forEach((o, x) => { if (x !== el && o.g === s.g && o.over !== "p") { x.innerHTML = el.innerHTML; prep(x); } });
    }
    if (aktiv === el) { aktiv = null; pop.hidden = true; }
  }

  D.addEventListener("focusin", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (el && STATE.has(el)) oeffnen(el);
  });
  D.addEventListener("focusout", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (!el || !STATE.has(el)) return;
    setTimeout(() => { if (D.activeElement !== el && !pop.contains(D.activeElement)) schliessen(el); }, 0);
  });
  D.addEventListener("input", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (el && STATE.has(el)) { check(el); popFuellen(); }
  }, true);
  const ERLAUBT = /^(insertText|insertReplacementText|insertLineBreak|insertCompositionText|insertFromComposition|deleteCompositionText|historyUndo|historyRedo|formatBold|formatItalic|insertFromPaste|delete(?!ByDrag)\w*)$/;
  D.addEventListener("beforeinput", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (el && STATE.has(el) && !ERLAUBT.test(e.inputType)) e.preventDefault();
  }, true);
  D.addEventListener("keydown", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (!el || !STATE.has(el)) return;
    if (e.key === "Enter") {
      e.preventDefault();
      if (e.shiftKey) { if (!D.execCommand("insertLineBreak")) D.execCommand("insertHTML", false, "<br>"); }
      else el.blur();
      return;
    }
    if (e.key === "Escape") { e.preventDefault(); el.innerHTML = STATE.get(el).focusStart; check(el); el.blur(); return; }
    if ((e.ctrlKey || e.metaKey) && /^[uk]$/i.test(e.key)) e.preventDefault();
    if (e.key === " ") {
      e.stopPropagation();
      // In FAQ-Fragen (summary) schluckt der Browser das Leerzeichen zum Auf- und Zuklappen
      if (el.closest("summary")) { e.preventDefault(); D.execCommand("insertText", false, " "); }
    }
  }, true);
  D.addEventListener("keyup", e => {
    if (e.key === " " && e.target.closest && e.target.closest("summary")) e.preventDefault();
  }, true);
  D.addEventListener("paste", e => {
    const el = e.target.closest && e.target.closest("[data-t]");
    if (!el || !STATE.has(el)) return;
    e.preventDefault();
    const t = ((e.clipboardData || window.clipboardData).getData("text/plain") || "").replace(/\s*\n\s*/g, " ");
    D.execCommand("insertText", false, t);
  }, true);
  D.addEventListener("drop", e => { if (e.target.closest && e.target.closest("[data-t]")) e.preventDefault(); }, true);

  // Leiste über dem Text
  pop.addEventListener("mousedown", e => { if (e.target.closest("button")) e.preventDefault(); });
  pop.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b || !aktiv) return;
    const el = aktiv, s = STATE.get(el);
    if (b.dataset.a === "b") D.execCommand("bold");
    if (b.dataset.a === "i") D.execCommand("italic");
    if (b.dataset.a === "orig") {
      el.innerHTML = s.orig != null ? s.orig : s.start;
      prep(el);
      if (s.over) s.scope = s.over;
      check(el);
      if (s.orig != null && s.over === "g" && s.art === "mehr") zeige("Das Original gilt nach dem Speichern wieder überall, wo dieser Text steht.");
    }
    if (b.dataset.a === "ok") { el.blur(); return; }
    if (b.dataset.s) { s.scope = b.dataset.s; check(el); }
    popFuellen();
    el.focus();
  });

  /* ---------- Links führen im Bearbeiten-Modus nicht weiter ---------- */
  D.addEventListener("click", e => {
    const t = e.target;
    if (!t.closest || t.closest(".bsve-ui, #wpadminbar, .media-modal, .media-modal-backdrop, [id^='__wp-uploader']")) return;
    const el = t.closest("[data-t]"), a = t.closest("a[href]");
    if (t.closest("summary")) e.preventDefault();
    if (el && STATE.has(el)) {
      if (a) e.preventDefault();
      e.stopPropagation();
      return;
    }
    if (a) {
      e.preventDefault(); e.stopPropagation();
      const u = new URL(a.href, location.href), intern = u.origin === location.origin;
      if (/^(tel|mailto):/.test(u.protocol)) { zeige(`Dieser Link wählt <b>${esc(decodeURIComponent(u.pathname))}</b>. Telefonnummer und E-Mail lassen sich hier nicht ändern.`); return; }
      if (intern && u.pathname === location.pathname) return;
      const name = (a.textContent || "").replace(/­/g, "").replace(/\s+/g, " ").trim().slice(0, 60);
      zeige(intern ? `Link zur Seite <b>${esc(name || u.pathname)}</b>` : `Link nach außen: <b>${esc(u.hostname)}</b>`,
        { knopf: intern ? "Seite öffnen" : "In neuem Tab öffnen", bleibt: true, tun: () => { note.hidden = true; if (intern) location.href = u.href; else window.open(u.href, "_blank", "noopener"); } });
      return;
    }
    if (t.closest("[data-zoom], [data-print]")) { e.preventDefault(); e.stopPropagation(); }
  }, true);

  /* ---------- Fotos ---------- */
  const fbtns = [];
  D.querySelectorAll("[data-photo]").forEach(el => {
    const slot = el.dataset.photo, f = E.fotos[slot];
    if (!f || el.closest(".bsve-ui, #bsv-intro")) return;
    const b = D.createElement("button");
    b.type = "button"; b.className = "bsve-fbtn";
    b.innerHTML = ICON.cam + "<span>Foto austauschen</span>";
    b.title = f.l;
    b.addEventListener("click", e => { e.preventDefault(); e.stopPropagation(); fotoMenu(slot, b); });
    layer.append(b);
    fbtns.push([el, b]);
  });
  function fotoPlatz() {
    fbtns.forEach(([el, b]) => {
      const r = el.getBoundingClientRect(), cs = getComputedStyle(el);
      if (r.width < 24 || r.height < 24 || cs.visibility === "hidden" || (!el.offsetParent && cs.position !== "fixed")) { b.hidden = true; return; }
      b.hidden = false;
      const klein = r.width < 170 || r.height < 110;
      b.classList.toggle("is-klein", klein);
      // Große Fotos (z. B. Startbild) ragen über den Fensterrand: Knopf in die sichtbare Ecke holen
      const unten = Math.min(r.bottom, bar.getBoundingClientRect().top - 8, innerHeight), rechts = Math.min(r.right, root.clientWidth);
      const sichtbar = unten - Math.max(r.top, 0) > 90 && rechts - Math.max(r.left, 0) > 170;
      const x = klein ? r.left + r.width / 2 : (sichtbar ? rechts : r.right) - 12, y = klein ? r.top + r.height / 2 : (sichtbar ? unten : r.bottom) - 12;
      b.style.transform = `translate(${Math.round(x + scrollX)}px, ${Math.round(y + scrollY)}px) translate(${klein ? "-50%, -50%" : "-100%, -100%"})`;
    });
  }
  let fotoMenuSlot = null;
  function fotoMenu(slot, btn) {
    const f = E.fotos[slot];
    const eigen = slot in FOTOS ? !!FOTOS[slot] : f.eigen;
    fotoMenuSlot = slot;
    if (aktiv) aktiv.blur();
    fmenu.innerHTML = `<b>${esc(f.l)}</b>${f.h ? `<p>${esc(f.h)}</p>` : ""}<p class="bsve-fakt">Zurzeit: ${eigen ? "eigenes Foto" : "ursprüngliches Foto"}</p>
      <button type="button" class="bsve-b bsve-primary" data-f="pick">Foto aus der Mediathek wählen</button>
      ${eigen ? '<button type="button" class="bsve-b bsve-ghost" data-f="orig">Ursprüngliches Foto</button>' : ""}
      <button type="button" class="bsve-b bsve-ghost" data-f="x">Abbrechen</button>`;
    fmenu.hidden = false;
    const r = btn.getBoundingClientRect(), w = fmenu.offsetWidth, h = fmenu.offsetHeight;
    const left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), innerWidth - w - 8);
    let top = r.top - h - 10;
    if (top < 60) top = Math.min(r.bottom + 10, innerHeight - h - bar.offsetHeight - 8);
    fmenu.style.transform = `translate(${Math.round(left)}px, ${Math.round(Math.max(8, top))}px)`;
  }
  fmenu.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b) return;
    const slot = fotoMenuSlot;
    fmenu.hidden = true;
    if (b.dataset.f === "pick") waehlen(slot);
    if (b.dataset.f === "orig") setzeFoto(slot, 0, E.fotos[slot].o);
  });
  function waehlen(slot) {
    if (!window.wp || !wp.media) { zeige("Die Mediathek konnte nicht geladen werden. Bitte laden Sie die Seite neu.", { fehler: true }); return; }
    const f = E.fotos[slot];
    const frame = wp.media({ title: "Foto wählen: " + f.l, button: { text: "Dieses Foto verwenden" }, library: { type: "image" }, multiple: false });
    frame.on("select", () => {
      const a = frame.state().get("selection").first().toJSON();
      const s = a.sizes || {};
      const best = s["2048x2048"] || s["1536x1536"] || s.large || s.full || a;
      if (f.frei && !/png|webp/i.test(a.subtype || a.mime || "")) {
        if (!confirm("Hier gehört ein freigestelltes Bild hin (PNG mit durchsichtigem Hintergrund). Dieses Bild hat vermutlich einen Hintergrund und erscheint dann als Rechteck. Trotzdem verwenden?")) return;
      }
      setzeFoto(slot, a.id, best.url, a.width, a.height);
      if (!a.alt) zeige("Tipp: Tragen Sie in der Mediathek beim Foto einen <b>Alternativtext</b> ein (was zu sehen ist). Das hilft blinden Besuchern und bei Google.");
    });
    frame.open();
  }
  function setzeFoto(slot, id, url, w, h) {
    D.querySelectorAll(`[data-photo="${CSS.escape(slot)}"]`).forEach(el => {
      el.style.backgroundImage = `url("${url.replace(/"/g, "%22")}")`;
      if (E.fotos[slot].ar && w && h) el.style.aspectRatio = `${w} / ${h}`;
      el.classList.add("has-img", "bsve-neu");
    });
    if (!!id === !!E.fotos[slot].eigen && !id) delete FOTOS[slot]; else FOTOS[slot] = id;
    update();
    setTimeout(fotoPlatz, 50);
  }

  /* ---------- Speichern, Verwerfen, Fertig ---------- */
  async function speichern() {
    if (aktiv) aktiv.blur();
    await new Promise(r => setTimeout(r, 10));
    const texte = new Map(), fertig = [];
    for (const [el, s] of STATE) {
      if (!s.changed) continue;
      const v = html(el);
      if (!textOf(v)) { el.focus(); zeige("Ein Text ist leer. Bitte etwas hineinschreiben oder „Original“ wählen.", { fehler: true }); return; }
      const o = s.orig != null ? s.orig : s.start;
      if (s.art === "kb") texte.set(s.g, { k: s.g, h: v, o });
      else if (s.scope === "g") {
        texte.set(s.g, { k: s.g, h: v, o });
        if (s.over === "p") texte.set(s.p, { k: s.p, h: null });
      } else texte.set(s.p, { k: s.p, h: v, o });
      fertig.push(el);
    }
    const btn = bar.querySelector('[data-b="speichern"]');
    btn.disabled = true; msg.textContent = "Wird gespeichert …";
    try {
      const r = await fetch(E.rest, {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": E.nonce },
        body: JSON.stringify({ route: E.route, texte: [...texte.values()], fotos: FOTOS })
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        throw new Error(r.status === 401 || r.status === 403
          ? "Sie sind nicht mehr angemeldet. Bitte melden Sie sich in einem neuen Tab bei WordPress an und klicken Sie dann hier noch einmal auf „Speichern“."
          : (j.message || "Das Speichern hat nicht geklappt. Bitte versuchen Sie es noch einmal."));
      }
      fertig.forEach(el => {
        const s = STATE.get(el), v = html(el), o = s.orig != null ? s.orig : s.start;
        if (norm(v) === norm(o)) { s.orig = null; s.over = ""; }
        else { s.orig = o; s.over = s.art === "kb" ? "g" : s.scope; }
        s.start = v; s.changed = false;
        el.classList.remove("bsve-neu");
      });
      Object.keys(FOTOS).forEach(k => { E.fotos[k].eigen = !!FOTOS[k]; delete FOTOS[k]; });
      D.querySelectorAll("[data-photo].bsve-neu").forEach(x => x.classList.remove("bsve-neu"));
      gespeichert = true;
      zeige("Gespeichert. Die Änderungen sind jetzt online.");
    } catch (err) {
      zeige(esc(err.message), { fehler: true, bleibt: true });
    }
    update();
  }
  bar.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b) return;
    if (b.dataset.b === "speichern") speichern();
    if (b.dataset.b === "verwerfen" && confirm("Alle noch nicht gespeicherten Änderungen verwerfen?")) { verlassen = true; location.reload(); }
    if (b.dataset.b === "fertig") {
      if (offen() && !confirm("Sie haben Änderungen, die noch nicht gespeichert sind. Ohne Speichern beenden?")) return;
      verlassen = true; location.href = E.ende;
    }
    if (b.dataset.b === "hilfe") hilfe();
  });
  addEventListener("beforeunload", e => { if (offen() && !verlassen) { e.preventDefault(); e.returnValue = ""; } });

  /* ---------- Hilfe ---------- */
  function hilfe() {
    const h = ui("bsve-help", `<div class="bsve-help-in" role="dialog" aria-modal="true" aria-label="So bearbeiten Sie diese Seite">
      <b class="bsve-h">So bearbeiten Sie diese Seite</b>
      <ul>
        <li><b>Text ändern:</b> Text anklicken und lostippen. Blau umrandet heißt: wird gerade bearbeitet.</li>
        <li><b>Foto austauschen:</b> am Foto auf „Foto austauschen“ klicken und ein Bild aus der Mediathek wählen oder hochladen.</li>
        <li><b>Fett oder kursiv:</b> Wörter markieren, dann <b>B</b> oder <i>I</i> in der kleinen Leiste.</li>
        <li><b>Enter</b> beendet die Eingabe, <b>Umschalt + Enter</b> macht einen Zeilenumbruch, <b>Esc</b> nimmt die Eingabe zurück.</li>
        <li><b>Gelb umrandet</b> heißt: geändert, aber noch nicht gespeichert. Erst <b>Speichern</b> macht es öffentlich.</li>
        <li>Steht ein Text an mehreren Stellen, wählen Sie <b>Überall ändern</b> oder <b>Nur hier</b>.</li>
        <li>Links führen beim Bearbeiten nicht weiter. Andere Seiten öffnen Sie über das Menü und „Seite öffnen“.</li>
        <li><b>Alle Seiten, alle Fotos und geänderte Texte</b> finden Sie oben in der schwarzen Leiste unter <b>Website</b>.</li>
      </ul>
      <p>Jede Änderung lässt sich unter <a href="${esc(E.uebersicht)}">Website → Geänderte Texte</a> rückgängig machen.</p>
      <button type="button" class="bsve-b bsve-primary">Verstanden</button></div>`);
    const zu = () => { h.remove(); try { localStorage.setItem("bsveHilfe", "1"); } catch (_) {} };
    h.querySelector("button").addEventListener("click", zu);
    h.addEventListener("click", e => { if (e.target === h) zu(); });
    h.querySelector("button").focus();
  }

  /* ---------- Start ---------- */
  let raf = 0;
  const neu = () => { if (raf) return; raf = requestAnimationFrame(() => { raf = 0; platz(); fotoPlatz(); }); };
  addEventListener("scroll", neu, { passive: true });
  addEventListener("resize", neu);
  addEventListener("load", neu);
  if (window.ResizeObserver) new ResizeObserver(neu).observe(D.body);
  setInterval(fotoPlatz, 1500);
  fotoPlatz();
  update();
  let gesehen = false;
  try { gesehen = !!localStorage.getItem("bsveHilfe"); } catch (_) {}
  if (!gesehen) setTimeout(hilfe, 400);
})();
