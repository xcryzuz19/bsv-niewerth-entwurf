import json, sys, urllib.request, ssl
B = "https://bsv-niewerth.de/wp-json/wp/v2"
pages = json.load(open(sys.argv[1], encoding="utf-8"))
status = sys.argv[2]
def req(method, path, data=None):
    r = urllib.request.Request(B + path, method=method, data=json.dumps(data).encode() if data is not None else None, headers={"Content-Type": "application/json"})
    with urllib.request.urlopen(r, timeout=90) as f: return json.load(f)
existing, current = {}, {}
for st in ("publish", "draft"):
    for p in req("GET", f"/pages?per_page=100&status={st}&context=edit&_fields=id,slug,parent,status,title,content,link"):
        existing[(p["slug"], p["parent"])] = p["id"]
        current[p["id"]] = p
ids = {}
order = sorted(pages, key=lambda k: pages[k]["url"].count("/"))
unchanged = 0
for k in order:
    v = pages[k]; parts = v["url"].strip("/").split("/")
    slug = parts[-1] if parts[0] else "start"
    parent = ids.get(parts[0] if parts[0] != "leistungen" or len(parts) > 1 else None, 0) if len(parts) > 1 else 0
    if len(parts) > 1: parent = ids[{"leistungen": "leistungen", "ratgeber": "ratgeber", "checklisten": "checklisten"}[parts[0]]]
    pid = existing.get((slug, parent))
    st = status if status != "auto" else (None if pid else "draft")
    # Unveränderte Seiten nicht anfassen: so bleibt das Änderungsdatum (Sitemap, Suchmaschinen) echt
    if pid and (st is None or current[pid]["status"] == st):
        c = current[pid]
        if c["content"]["raw"].strip() == v["content"].strip() and c["title"]["raw"] == v["title"]:
            ids[k] = pid; unchanged += 1
            continue
    body = {"title": v["title"], "slug": slug, "content": v["content"], "parent": parent, "comment_status": "closed", "ping_status": "closed"}
    if st: body["status"] = st
    res = req("POST", f"/pages/{pid}" if pid else "/pages", body)
    ids[k] = res["id"]
    raw = req("GET", f"/pages/{res['id']}?context=edit&_fields=content")["content"]["raw"]
    print(k, res["id"], res["status"], "OK" if raw.strip() == v["content"].strip() else "INHALT VERÄNDERT", res["link"])
print(unchanged, "Seiten unverändert")
json.dump(ids, open(sys.argv[3], "w"))
