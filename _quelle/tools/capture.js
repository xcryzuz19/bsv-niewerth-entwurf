// Rendert jede Ansicht der Vorschau und speichert das fertige HTML (für WordPress-Seiten und Theme-Rahmen).
const { chromium } = require('/opt/node22/lib/node_modules/playwright');
const fs = require('fs');
const [src, out] = process.argv.slice(2).map(x => require('path').resolve(x));
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  // Die Quelle hat kein <meta charset>: ohne Angabe rät Chrome die Kodierung (und rät manchmal falsch).
  // Deshalb eine Kopie mit ausdrücklichem UTF-8 im selben Ordner laden.
  const tmp = require('path').join(require('path').dirname(src), '.capture-utf8.html');
  fs.writeFileSync(tmp, '<meta charset="utf-8">\n' + fs.readFileSync(src, 'utf8'));
  process.on('exit', () => { try { fs.unlinkSync(tmp); } catch (_) {} });
  await p.goto('file://' + tmp + '#start'); await p.waitForTimeout(5000);
  await p.evaluate(() => {
    // Suchmaschinen lesen das HTML ohne Gestaltung: Stoßen Texte aus zwei Elementen ohne Leerzeichen aneinander
    // (<b>0179 6933684</b><small>Persönlich für Sie da</small>), klebt Google sie im Textauszug zusammen.
    // Kandidaten suchen; eingefügt wird nur, wo das Leerzeichen bei jeder Bildschirmbreite unsichtbar bleibt (siehe fuge()).
    const BLOCK = new Set(['DIV','P','UL','OL','LI','SECTION','ARTICLE','ASIDE','HEADER','FOOTER','NAV','MAIN','H1','H2','H3','H4','H5','H6','TABLE','THEAD','TBODY','TFOOT','TR','TD','TH','FORM','INPUT','TEXTAREA','SELECT','OPTION','BUTTON','IMG','PICTURE','VIDEO','AUDIO','IFRAME','FIGURE','FIGCAPTION','DETAILS','SUMMARY','DL','DT','DD','BLOCKQUOTE','HR','LABEL','CANVAS','FIELDSET','LEGEND','ADDRESS','PRE','TEMPLATE','OBJECT','EMBED','DIALOG','MENU','BR']);
    const SKIP = new Set(['SCRIPT','STYLE','NOSCRIPT','TEMPLATE','SVG','TEXTAREA','SELECT','OPTION']);
    window.__wsKandidaten = sel => {
      window.__ws = [];
      for (const root of document.querySelectorAll(sel)) {
        const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode(n) {
          for (let e = n.parentElement; e && e !== root.parentElement; e = e.parentElement) if (SKIP.has(e.tagName.toUpperCase())) return NodeFilter.FILTER_REJECT;
          return n.data.length ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT; } });
        const nodes = []; while (w.nextNode()) nodes.push(w.currentNode);
        for (let i = 0; i + 1 < nodes.length; i++) {
          const a = nodes[i], b = nodes[i + 1];
          if (/[\s­]$/.test(a.data) || /^[\s­]/.test(b.data)) continue;
          if (/^[.,;:!?)\]}%…“”"'’–—-]/.test(b.data) || /[(\[{„"'‚–—-]$/.test(a.data)) continue;   // Satzzeichen (der Schrägstrich der Brotkrümel nicht: dort trennt flex)
          if (a.data.trim().length === 1 && b.data.trim().length === 1) continue;   // einzeln gesetzte Buchstaben (Logo-Schriftzug)
          if (a.parentElement === b.parentElement) continue;
          const pa = [], pb = [];
          for (let e = a.parentElement; e; e = e.parentElement) pa.unshift(e);
          for (let e = b.parentElement; e; e = e.parentElement) pb.unshift(e);
          let k = 0; while (k < pa.length && k < pb.length && pa[k] === pb[k]) k++;
          const P = pa[k - 1], A = pa[k] || a, B = pb[k] || b;
          if ([...pa.slice(k), ...pb.slice(k)].some(e => BLOCK.has(e.tagName.toUpperCase()))) continue;   // Block-Tags trennt Google selbst
          const r = document.createRange(); r.setStartAfter(A); r.setEndBefore(B);
          const zw = r.cloneContents();
          if (zw.textContent.length || [...zw.querySelectorAll('*')].some(e => BLOCK.has(e.tagName.toUpperCase()))) continue;
          window.__ws.push({ A, B, P });
        }
      }
      return window.__ws.length;
    };
    // Je Kandidat und Breite: streng = flex/grid-Eltern oder Block-Nachbarn (gilt auch für gerade ausgeblendete Teile,
    // die Werte sind berechnet); rand = Leerzeichen stünde am Zeilenanfang/-ende eines Blocks (wird dort entfernt);
    // aus = Elternteil bei dieser Breite gar nicht dargestellt (display:none).
    window.__wsPruefen = () => {
      const blockLvl = d => /^(block|flex|grid|table|list-item|flow-root)$/.test(d);
      const disp = n => n.nodeType === 1 ? getComputedStyle(n).display : 'inline';
      const inhalt = n => n.nodeType === 3 ? /\S/.test(n.data) : n.nodeType === 1 && n.checkVisibility() && [...n.getClientRects()].some(r => r.width > 0);
      const pseudo = (e, w) => { const c = getComputedStyle(e, w).content; return c && c !== 'none' && c !== 'normal'; };
      const leer = (n, weiter) => { for (; n; n = weiter(n)) if (inhalt(n)) return false; return true; };
      const streng = [], ok = [];
      window.__ws.forEach((x, i) => {
        const ps = getComputedStyle(x.P);
        const zusammen = ps.whiteSpaceCollapse ? ps.whiteSpaceCollapse === 'collapse' : /^(normal|nowrap)$/.test(ps.whiteSpace);
        if (!zusammen) return;
        if (/flex|grid/.test(ps.display) || blockLvl(disp(x.A)) || blockLvl(disp(x.B))) { streng.push(i); ok.push(i); return; }
        if (!x.P.checkVisibility()) { ok.push(i); return; }
        const rand = /^(block|list-item|flow-root)$/.test(ps.display) &&
          ((leer(x.A, n => n.previousSibling) && !pseudo(x.P, '::before')) || (leer(x.B, n => n.nextSibling) && !pseudo(x.P, '::after')));
        if (rand) { streng.push(i); ok.push(i); }
      });
      return { streng, ok };
    };
    window.__wsSetzen = ids => {
      let n = 0;
      for (const i of ids) { const x = window.__ws[i]; if (x && x.B.parentNode === x.P) { x.P.insertBefore(document.createComment('ws'), x.B); n++; } }
      window.__ws = [];
      return n;
    };
    window.__clean = (el, nosnippet) => {
      const c = el.cloneNode(true);
      // Kopf, Menü, Kontaktkasten, Fuß: kein Textauszug daraus in Suchergebnissen (Google wertet data-nosnippet an div, span, section)
      const ns = e => { if (/^(DIV|SECTION|SPAN)$/.test(e.tagName)) e.setAttribute('data-nosnippet', ''); else [...e.children].forEach(ns); };
      if (nosnippet) ns(c);
      const all = [c, ...c.querySelectorAll('*')];
      for (const n of all) {
        if (n.classList) {
          const wasReveal = n.classList.contains('reveal');
          ['reveal', 'in', 'reveal-img', 'swap', 'has-img', 'done', 'scrolled'].forEach(k => n.classList.remove(k));
          if (n.getAttribute('class') === '') n.removeAttribute('class');
          if (wasReveal && n.style) { n.style.removeProperty('--d'); if (!n.getAttribute('style')) n.removeAttribute('style'); }
        }
        if (n.hasAttribute && n.hasAttribute('data-done')) {
          n.removeAttribute('data-done'); n.style.removeProperty('background-image');
          if (!n.getAttribute('style')) n.removeAttribute('style');
          if (!n.classList.contains('hero-photo') && /^(Beispielfoto|Symbolbild)/.test(n.getAttribute('aria-label') || '')) { n.removeAttribute('aria-label'); n.removeAttribute('role'); }
        }
      }
      c.querySelectorAll('#stars, #win').forEach(x => x.innerHTML = '');
      c.querySelectorAll('[data-ready]').forEach(x => x.removeAttribute('data-ready'));
      c.querySelectorAll('.tool-out').forEach(x => { x.innerHTML = ''; x.className = 'tool-out'; });
      c.querySelectorAll('[aria-current]').forEach(x => x.removeAttribute('aria-current'));
      return c.outerHTML;
    };
  });
  // Leerzeichen-Kandidaten bei fünf Breiten prüfen; eingefügt (als Merker <!--ws-->) nur, wo es überall unsichtbar bleibt
  let wsGesamt = 0;
  const fuge = async sel => {
    if (!await p.evaluate(s => __wsKandidaten(s), sel)) return;
    // eingefügt wird nur, was bei allen Breiten unsichtbar bleibt und bei mindestens einer Breite streng geprüft wurde
    let ok = null; const belegt = new Set();
    for (const w of [360, 768, 1024, 1440, 1920]) {
      await p.setViewportSize({ width: w, height: 900 }); await p.waitForTimeout(150);
      const a = await p.evaluate(() => __wsPruefen());
      ok = ok === null ? new Set(a.ok) : new Set(a.ok.filter(x => ok.has(x)));
      a.streng.forEach(x => belegt.add(x));
    }
    ok = new Set([...ok].filter(x => belegt.has(x)));
    await p.setViewportSize({ width: 1440, height: 900 }); await p.waitForTimeout(250);
    wsGesamt += await p.evaluate(ids => __wsSetzen(ids), [...ok]);
  };
  await fuge('header.site-header, #mnav, #kontaktband, footer.site-footer, .callbar');
  const chrome = await p.evaluate(() => ({
    sprite: __clean(document.querySelector('body > svg')),
    intro: __clean(document.getElementById('bsv-intro'), true),
    curtain: __clean(document.getElementById('curtain'), true),
    header: __clean(document.querySelector('header.site-header'), true),
    mnav: __clean(document.getElementById('mnav'), true),
    zoom: __clean(document.getElementById('zoom')),
    kontaktband: __clean(document.getElementById('kontaktband'), true),
    footer: __clean(document.querySelector('footer.site-footer'), true),
    callbar: __clean(document.querySelector('.callbar'), true),
    ldStatic: document.querySelector('script[type="application/ld+json"]:not(#ld-page)').textContent
  }));
  const keys = await p.evaluate(() => ['start', 'leistungen', ...LEISTUNGEN.map(l => l.slug), 'ueber-mich', 'kontakt', 'impressum', 'datenschutz', 'ratgeber', 'checklisten', ...RATGEBER.map(a => a.slug), ...CHECKLISTEN.map(c => c.slug), ...REGIONEN.map(r => r.slug)]);
  const routes = {};
  for (const k of keys) {
    await p.evaluate(k => { location.hash = k; }, k); await p.waitForTimeout(400);
    await fuge('[data-page].is-active');
    routes[k] = await p.evaluate(k => {
      const l = LEISTUNGEN.find(x => x.slug === k), rg = REGIONEN.find(x => x.slug === k), ar = RATGEBER.find(x => x.slug === k), cl = CHECKLISTEN.find(x => x.slug === k);
      const act = document.querySelector('[data-page].is-active');
      const key = l ? l.slug : (rg || ar || cl) ? k : act.dataset.page;
      const ld = document.getElementById('ld-page');
      const kbh = document.getElementById('kontaktband').hidden;
      return {
        page: act.dataset.page, html: __clean(act).replace(/^<div[^>]*>/, '').replace(/<\/div>$/, ''),
        title: document.title, desc: document.querySelector('meta[name=description]').content,
        h1: (act.querySelector('h1') || {}).textContent || '',
        ld: ld ? ld.textContent : '{}',
        nav: l ? 'leistungen' : (ar || cl) ? 'ratgeber' : act.dataset.page,
        kb: kbh ? null : { h: document.getElementById('kb-h').textContent, p: document.getElementById('kb-p').textContent, b: document.getElementById('kb-b').textContent, s: document.getElementById('kb-s').textContent, thema: document.getElementById('kb-cta').dataset.thema || '' },
        name: l ? l.title.replace(/­/g, '') : rg ? 'Bausachverständiger ' + rg.name : ar ? ar.h1 : cl ? cl.title : (act.querySelector('h1') || {}).textContent || k
      };
    }, k);
  }
  const json = JSON.stringify({ chrome, routes });
  if (/Ã[¤¶¼©Ÿ„–œ]/.test(json)) { console.error('Kodierungsfehler beim Erfassen (Umlaute kaputt), nichts gespeichert'); await b.close(); process.exit(1); }
  fs.writeFileSync(out, json);
  console.log(Object.keys(routes).length, 'Ansichten', errs.length ? errs : 'ohne Fehler', '·', wsGesamt, 'unsichtbare Leerzeichen');
  await b.close();
})();
