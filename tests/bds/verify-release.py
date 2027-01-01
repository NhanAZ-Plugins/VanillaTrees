"""Verify frozen BDS studies, Axolotl readback and the release PHAR."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]
RUNS=ROOT/"tests/bds/runs"
NATIVE=RUNS/"2027-01-01-native-14-v26"
DIRECT=RUNS/"2027-01-01-sapling-direct-v27"
RUNTIME=RUNS/"2027-01-01-runtime-network-v34"
PARTICLES=RUNS/"2027-01-01-runtime-particles-v35"
INTERVENTION=RUNS/"2027-01-01-jungle-vine-intervention"
SELECTORS=RUNS/"2027-01-01-selectors-v25"
VARIANTS={"oak","spruce","spruce2","birch","jungle","jungle2","acacia","dark_oak",
          "cherry","pale_oak","poplar","mangrove","azalea","flowering_azalea"}
SELECTOR_NAMES={"oak","spruce","jungle","dark_oak","mangrove","poplar"}

def sha(p):
    h=hashlib.sha256()
    with p.open("rb") as f:
        for chunk in iter(lambda:f.read(1024*1024),b""):h.update(chunk)
    return h.hexdigest()

def read(p):return json.loads(p.read_text(encoding="utf-8-sig"))

def layout_migration():
    return read(ROOT/"tests/bds/resource-layout-migration.json")

def verify_source_path(target, expected):
    if not target.is_file():return False
    actual=hashlib.sha256(target.read_bytes().replace(b"\r\n",b"\n")).hexdigest()
    if actual==expected:return True
    path=target.relative_to(ROOT).as_posix()
    steps=[layout_migration()["source_paths"].get(path),
           read(ROOT/"tests/bds/static-analysis-migration.json")["source_paths"].get(path),
           read(ROOT/"tests/bds/leaf-support-migration.json")["source_paths"].get(path),
           read(ROOT/"tests/bds/network-mapping-migration.json")["source_paths"].get(path),
           read(ROOT/"tests/bds/particle-effects-migration.json")["source_paths"].get(path)]
    digest=expected
    for step in steps:
        if step and step["previous_sha256_lf"]==digest:
            digest=step["current_sha256_lf"]
    return digest==actual

def verify_input(name, digest):
    # Frozen manifests retain the paths and hashes used at capture time.
    normalized=name.replace("\\", "/")
    ledger=read(ROOT/"tests/bds/source-layout-migration.json")
    for old, entry in ledger.items():
        if normalized==old or normalized.endswith("/"+old):
            if digest!=entry["before_sha256"]:return False
            target=ROOT/entry["path"]
            return verify_source_path(target,entry["after_sha256_lf"])
    p=Path(normalized)
    if not p.is_absolute():
        for marker in ("src/VanillaTrees/", "tests/"):
            if marker in normalized:
                p=ROOT/normalized[normalized.index(marker):]
                break
        else:p=ROOT/p
    if p.is_file() and p.is_relative_to(ROOT/"src"):
        return verify_source_path(p,digest)
    return p.is_file() and sha(p)==digest

def verify_frozen(folder):
    frozen=read(folder/"frozen.json")["files"]
    bad=[name for name,digest in frozen.items() if not verify_input(name,digest)]
    if bad:raise RuntimeError("Frozen inputs changed: "+str(bad))
    return len(frozen)

def study(folder,names):
    result=read(folder/"summary.json")["results"]
    if set(result)!=names:raise RuntimeError("Incomplete study "+str(folder))
    out={}
    for name,r in sorted(result.items()):
        h=r["holdout"]
        if h["n"]!=480:raise RuntimeError("Unexpected holdout size "+name)
        out[name]={k:h[k] for k in ("n","presence","geometry","exact_geometry","full","exact_full")}
    return out

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--output",type=Path,required=True)
    a=p.parse_args()
    frozen={str(d.name):verify_frozen(d) for d in (NATIVE,SELECTORS)}
    native=study(NATIVE,VARIANTS);selectors=study(SELECTORS,SELECTOR_NAMES)
    for name,row in {**native}.items():
        paired=sum(row["presence"].get(k,0) for k in ("both_grow","both_fail"))
        if row["exact_geometry"]!=480 or row["exact_full"]!=480 or paired!=480:
            raise RuntimeError("Native mismatch "+name)
    for name,row in selectors.items():
        paired=sum(row["presence"].get(k,0) for k in ("both_grow","both_fail"))
        if row["exact_geometry"]!=480 or row["exact_full"]!=480 or paired!=480:
            raise RuntimeError("Selector mismatch "+name)
    direct_manifest=read(DIRECT/"manifest.json")["files"]
    for name,digest in direct_manifest.items():
        if not verify_input(name,digest):raise RuntimeError("Direct selector input changed "+name)
    direct={}
    for path in DIRECT.glob("*.json"):
        if path.name=="manifest.json":continue
        for name,row in read(path)["results"].items():
            h=row["holdout"]
            if h["n"]!=480 or h["exact_geometry"]!=480 or h["exact_full"]!=480:
                raise RuntimeError("Direct selector mismatch "+name)
            direct[name]=h
    if set(direct)|set(selectors)!=VARIANTS or set(direct)&set(selectors):
        raise RuntimeError("Incomplete selector coverage")
    intervention=read(INTERVENTION/"comparison.json")
    if intervention["intervention"]["mangrove"]["changes"]!={"removed_v":4473}:
        raise RuntimeError("Unexpected jungle-vine intervention")
    runtime_manifest=read(RUNTIME/"manifest.json")
    if sha(RUNTIME/"readback.json")!=runtime_manifest["readback_sha256"] or hashlib.sha256((ROOT/"tests/runtime-probe/Probe.php").read_bytes().replace(b"\r\n",b"\n")).hexdigest()!=runtime_manifest["probe_source_sha256_lf"]:
        raise RuntimeError("Runtime evidence changed")
    if sha(RUNTIME/"leaf-readback.json")!=runtime_manifest["leaf_readback_sha256"] or hashlib.sha256((ROOT/"tests/leaf-probe/Probe.php").read_bytes().replace(b"\r\n",b"\n")).hexdigest()!=runtime_manifest["leaf_probe_source_sha256_lf"]:
        raise RuntimeError("Leaf runtime evidence changed")
    leaf_runtime=read(RUNTIME/"leaf-readback.json")
    if len(leaf_runtime)!=10 or not all(v is True for v in leaf_runtime.values()):
        raise RuntimeError("Leaf runtime probe failed")
    for path,digest in runtime_manifest["network_probe_sources_sha256_lf"].items():
        if hashlib.sha256((ROOT/path).read_bytes().replace(b"\r\n",b"\n")).hexdigest()!=digest:
            raise RuntimeError("Network probe source changed: "+path)
    network={}
    for mode in ("before","after"):
        path=RUNTIME/("network-"+mode+".json")
        if sha(path)!=runtime_manifest["network_"+mode+"_sha256"]:
            raise RuntimeError("Network evidence changed: "+mode)
        rows=read(path)
        if len(rows)!=3 or any(r.get("states")!=255 for r in rows):
            raise RuntimeError("Incomplete network probe: "+mode)
        if mode=="before" and any(len(r["failures"])!=255 or r["chunk_matches"] for r in rows):
            raise RuntimeError("Network baseline did not reproduce")
        if mode=="after" and any(r["failures"] or not r["chunk_matches"] for r in rows):
            raise RuntimeError("Network mapping failed")
        network[mode]={"workers":len(rows),"states_per_worker":rows[0]["states"],
                       "failures_per_worker":[len(r["failures"]) for r in rows],
                       "chunks_match":all(r["chunk_matches"] for r in rows)}
    runtime=read(RUNTIME/"readback.json")
    if "fatal" in runtime:raise RuntimeError("Runtime probe failed")
    growth={}
    for mode in ("natural","meal"):
        rows=[r for k,r in runtime.items() if k.startswith("growth_entry:") and k.endswith(":"+mode)]
        if len(rows)!=14 or any(r["readback_mismatches"] for r in rows):raise RuntimeError("Readback failure")
        growth[mode]={"grown":sum(r["grown"] for r in rows),"trials":sum(r["trials"] for r in rows)}
    if growth["natural"]["grown"]!=48 or growth["meal"]["grown"]!=56:raise RuntimeError("Unexpected growth")
    if any(r["expected"]!=r["registered"] for k,r in runtime.items() if k.startswith("random_tick:")):
        raise RuntimeError("Random tick registration mismatch")
    if any(r["found"]!=r["expected"] for k,r in runtime.items() if k.startswith("bee_flower_")):
        raise RuntimeError("Flower search mismatch")
    migration=layout_migration()
    for entry in migration["resources"].values():
        if sha(ROOT/entry["path"])!=entry["sha256"]:
            raise RuntimeError("Moved resource changed: "+entry["path"])
    phar=ROOT/"build/VanillaTrees.phar"
    particle_manifest=read(PARTICLES/"manifest.json")
    if sha(phar)!=particle_manifest["phar_sha256"]:
        raise RuntimeError("Particle runtime tested a different PHAR")
    if hashlib.sha256((ROOT/"tests/particle-probe/Probe.php").read_bytes().replace(b"\r\n",b"\n")).hexdigest()!=particle_manifest["probe_source_sha256_lf"]:
        raise RuntimeError("Particle probe source changed")
    particle_results={}
    for mode in ("default","disabled"):
        path=PARTICLES/(mode+".json")
        if sha(path)!=particle_manifest["files_sha256"][path.name]:
            raise RuntimeError("Particle evidence changed: "+mode)
        result=read(path)
        if result!={"enabled":mode=="default","events":1 if mode=="default" else 0,"valid_packet":True,"consumed":1}:
            raise RuntimeError("Particle probe failed: "+mode)
        particle_results[mode]=result
    saplings=[r for k,r in runtime.items() if k.startswith("sapling:")]
    if len(saplings)!=14 or any(r["readback_mismatches"] for r in saplings):
        raise RuntimeError("Sapling block readback failure")
    # Compare every packaged file to the corresponding working-tree file.
    code=r"""
$p=new Phar(realpath($argv[1]));$bad=[];$n=0;
foreach(json_decode($argv[2],true,512,JSON_THROW_ON_ERROR) as $required){
 if(!isset($p[$required])){$bad[]=$required;}
}
foreach(new RecursiveIteratorIterator($p) as $f){
 $path=substr($f->getPathname(),strlen('phar://'.$p->getPath().'/'));
 if(!is_file($path)){$bad[]=$path;continue;}
 $packaged=file_get_contents($f->getPathname());$source=file_get_contents($path);
 if($packaged===false || $source===false){$bad[]=$path;continue;}
 if($packaged!==$source){
  $text=in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),['php','yml','md'],true) || basename($path)==='LICENSE' || $path==='resources/engine/sha256.json';
  if(!$text || str_replace("\r\n","\n",$packaged)!==str_replace("\r\n","\n",$source)){$bad[]=$path;}
 }
 ++$n;
}
echo json_encode(['files'=>$n,'mismatches'=>$bad]); if($bad){exit(1);}
"""
    required=[entry["path"] for entry in migration["resources"].values()]
    required += ["resources/config.yml", "icon.png"]
    required += ["resources/third-party/"+project+"/"+notice
                 for project in ("helix-data","helix-worldgen")
                 for notice in ("LICENSE","ADDITIONAL-PERMISSIONS.md","NOTICE.md")]
    proc=subprocess.run(["php","-r",code,str(phar),json.dumps(required)],cwd=ROOT,capture_output=True,text=True,check=True)
    packaged=json.loads(proc.stdout)
    report={"scope":"Same feature RNG and position, random block ticks disabled. "
        "Actual sapling RNG and complete world generation are not seed-paired.",
        "phar_sha256":sha(phar),"packaged":packaged,"frozen_files":frozen,
        "native_holdout":native,"selector_holdout":selectors,"direct_selector_holdout":direct,
        "runtime_sapling":saplings,"runtime_growth":growth,"runtime_leaf_support":leaf_runtime,
        "runtime_bee_nest":runtime["bee_nest:sapling"],"runtime_network":network,
        "runtime_particles":particle_results,"historical_runtime_phar_sha256":runtime_manifest["phar_sha256"]}
    a.output.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    print("Verified",len(native),"native variants and",len(selectors),"selectors")

if __name__=="__main__":main()
