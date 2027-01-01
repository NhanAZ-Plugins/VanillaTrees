import collections, gzip, json, math, re, statistics, sys
from pathlib import Path

root, out = map(Path, sys.argv[1:3])
out.mkdir(parents=True, exist_ok=True)

def events(group):
    for log in sorted((root/group).glob("shard-*/instances/oaktest/logs/server.log")):
        with log.open(encoding="utf-8-sig", errors="replace") as f:
            for line in f:
                m = re.search(r"NATIVESAT (\w+) (\{.*\})", line)
                if m:
                    yield {"shard": log.parents[3].name, "event": m[1], "data": json.loads(m[2])}

def decode(s):
    result = []
    for token in s.split("."):
        if not token: continue
        n = int(token[:-2], 36)
        result.append((n%37-18, n//1369-8, (n//37)%37-18, token[-2], token[-1]))
    return result

def transform(shape, width, turn, wood):
    out = set()
    for x,y,z,k,a in shape:
        if wood and k not in "lrmdh": continue
        x,z = 2*x-(width-1), 2*z-(width-1)
        if turn & 4: x = -x
        for _ in range(turn & 3): x,z = -z,x
        if turn & 1 and a in ("x","z"): a = "z" if a=="x" else "x"
        out.add((x,y,z,k,a))
    return frozenset(out)

def nearest(target, candidates):
    best = 0.0
    for candidate in candidates:
        if target == candidate: return 1.0
        intersection = len(target & candidate)
        score = intersection / (len(target)+len(candidate)-intersection)
        if score > best: best = score
    return best

archive = root / "bds-events.jsonl.gz"
plugin_archive = root / "plugin-shapes.jsonl.gz"
all_events = collections.defaultdict(list)
if archive.exists() and plugin_archive.exists():
    with gzip.open(archive,"rt",encoding="utf-8") as f:
        for line in f:
            row=json.loads(line); all_events[row["group"]].append(row)
    plugin_file=plugin_archive
    plugin_open=lambda p: gzip.open(p,"rt",encoding="utf-8")
else:
    for group in ("matrix", "fungi-rules", "structures"):
        rows=list(events(group))
        all_events[group]=[r for r in rows if r["event"] in ("GROWTH","RULE","TREE","REJECT","TIMEOUT","ERROR","DONE")]
    plugin_file=root/"axolotl/plugin_data/VTExport/generated.jsonl"
    plugin_open=lambda p: p.open(encoding="utf-8-sig")
for group in ("matrix", "fungi-rules", "structures"):
    rows=all_events[group]
    if sum(r["event"]=="DONE" for r in rows) != (1 if group=="fungi-rules" else 2):
        raise SystemExit("Incomplete BDS run: "+group)
    if any(r["event"]=="ERROR" for r in rows):
        raise SystemExit("BDS error: "+group)
if not archive.exists():
    with gzip.open(out/"bds-events.jsonl.gz","wt",encoding="utf-8") as f:
        for group, rows in all_events.items():
            for row in rows: f.write(json.dumps({"group":group, **row},separators=(",",":"))+"\n")
    with plugin_file.open("rb") as src, gzip.open(out/"plugin-shapes.jsonl.gz","wb") as dst:
        import shutil
        shutil.copyfileobj(src,dst)
generated = collections.defaultdict(list)
with plugin_open(plugin_file) as f:
    for line in f:
        row=json.loads(line)
        species,width=row["variant"]
        generated[(species,width)].append(row["shape"])
native = collections.defaultdict(list)
for r in all_events["structures"]:
    if r["event"]=="TREE":
        d=r["data"]; native[(*d["variant"],d["mode"])].append(decode(d["shape"]))
comparison={}
for (species,width), shapes in sorted(generated.items()):
    full = list({transform(s,width,t,False) for s in shapes for t in range(8)})
    wood = list({transform(s,width,t,True) for s in shapes for t in range(8)})
    for mode in ("natural","meal"):
        samples=native.get((species,width,mode),[])
        if not samples: continue
        fs=[]; ws=[]
        for shape in samples:
            fs.append(nearest(transform(shape,width,0,False),full))
            ws.append(nearest(transform(shape,width,0,True),wood))
        comparison[f"{species}:{width}:{mode}"]={
            "bds_samples":len(samples),"plugin_samples":len(shapes),
            "mean_nearest_full_jaccard":round(statistics.mean(fs),4),
            "exact_full":sum(x==1 for x in fs),
            "mean_nearest_wood_roots_jaccard":round(statistics.mean(ws),4),
            "exact_wood_roots":sum(x==1 for x in ws)}
    del full,wood
matrix=[r["data"] for r in all_events["matrix"] if r["event"]=="GROWTH"]
fungi=[r["data"] for r in all_events["fungi-rules"] if r["event"]=="RULE"]
report={
 "bds_version":"1.26.71.1",
 "suite_commit":"188e442b33a573d79a24f33b0dcbc019900e25cd",
 "bds_archive_sha256":"eb4e3845b3d4bb31b4bbb520fa0c102e4106e2f94df3dd9b17dc57273d2d29ed",
 "axolotl_pm":"5.53.1","plugin":"2.2.0",
 "method":"Fresh BDS plots vs actual plugin transactions for seeds 0..127 per variant. Nearest Jaccard permits 8 horizontal rotations/reflections, including log axes. Non-log block states are not compared. Samples are not paired by seed or position. Rooted dirt and dirt_with_roots are mapped to the same kind. BDS growth matrix uses forced placement; growth detection is the existing probe's criterion. Finite samples do not establish parity or saturation.",
 "runtime_probe":"PASS",
 "growth_matrix":matrix,"fungal_rules":fungi,"structure_comparison":comparison,
 "structure_events":dict(collections.Counter(r["event"] for r in all_events["structures"]))}
matrix_file = root / "plugin-growth-matrix.json"
if matrix_file.exists():
    runtime_matrix = json.loads(matrix_file.read_text(encoding="utf-8-sig"))
    summary = {}
    for group, rows in runtime_matrix.items():
        differences = [r for r in rows if (r["case"]["grown"] > 0) != (r["plugin_valid_seeds"] > 0)]
        summary[group] = {"cases": len(rows), "different_feasibility": len(differences),
                          "differences": differences}
    report["runtime_matrix"] = {
        "method": "BDS observed growth vs plugin transaction feasibility over seeds 0..63. "
                  "This compares any success, not growth probabilities or legal placement.",
        "results": summary}
metadata_file = root / "run-metadata.json"
if metadata_file.exists():
    report["run_metadata"] = json.loads(metadata_file.read_text(encoding="utf-8-sig"))
(out/"report.json").write_text(json.dumps(report,indent=2,ensure_ascii=False)+"\n",encoding="utf-8")
print("Wrote",out,"matrix",len(matrix),"fungal",len(fungi),"comparison groups",len(comparison))
