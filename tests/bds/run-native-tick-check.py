"""Repeat the v7 jungle and mangrove features with random ticks disabled."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]
HERE=Path(__file__).resolve().parent
BASE=HERE/"runs/2027-01-01-native-14-v7"
PAIRS=[("jungle","jungle2"),("poplar","mangrove")]

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def read(p):
    with gzip.open(p,"rt",encoding="utf-8") as f:return json.load(f)
def cells(rows):return {tuple(r[:3]):tuple(r[3:]) for r in rows}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path,required=True);p.add_argument("--output",type=Path,required=True)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    if (out/"frozen.json").exists():raise RuntimeError("Use a new output directory")
    files=list((ROOT/"src").rglob("*.php"))+list((HERE/"instrumentation/native-tree-probe").rglob("*"))
    files += [HERE/"probe-native-pair-v2.js",Path(__file__).resolve(),HERE/"gametest-level.dat"]
    files += [HERE/"instrumentation"/n for n in ("run-rule-probe-v2.py","native_pair_pack.py",
        "native-feature-specs.json","compare-native-neighbors-v2.php")]
    files += [a.source/"bedrock_server.exe"]
    def snapshot():return {str(f):sha(f) for f in files if f.is_file()}
    frozen=snapshot();(out/"frozen.json").write_text(json.dumps(frozen,indent=2)+"\n",encoding="utf-8")
    results={}
    for pair in PAIRS:
        stem="-".join(pair);prior=read(BASE/(stem+".json.gz"));capture=out/(stem+".json.gz")
        subprocess.run([sys.executable,"-B","-u",str(HERE/"instrumentation/run-rule-probe-v2.py"),
            "--source",str(a.source),"--seed",prior["world_seed"],"--native-pair",*pair,
            "--output",str(capture)],cwd=ROOT,check=True)
        subprocess.run(["php",str(HERE/"instrumentation/compare-native-neighbors-v2.php"),
            str(capture),str(out/(stem+".json")),"native","--details"],cwd=ROOT,check=True,
            stdout=subprocess.DEVNULL)
        new=read(capture)
        bychunk={(c["cx"],c["cz"]):c for c in new["chunks"]}
        for name in pair:
            added={};removed={};changed={}
            for c in prior["chunks"]:
                old=cells(c["trees"][name]);now=cells(bychunk[c["cx"],c["cz"]]["trees"][name])
                for dest,keys,values in ((added,now.keys()-old.keys(),now),(removed,old.keys()-now.keys(),old)):
                    for k in keys:
                        kind=values[k][0];dest[kind]=dest.get(kind,0)+1
                for k in now.keys()&old.keys():
                    if now[k]!=old[k]:
                        label=str(old[k])+" -> "+str(now[k]);changed[label]=changed.get(label,0)+1
            results[name]={"added_after_disabling_ticks":added,"removed":removed,"changed":changed}
    if snapshot()!=frozen:raise RuntimeError("Inputs changed during capture")
    (out/"tick-differences.json").write_text(json.dumps({"scope":"Same BDS seeds and custom feature rules, different random tick speed.",
        "results":results},indent=2)+"\n",encoding="utf-8")
    print("Frozen inputs verified",flush=True)

if __name__=="__main__":main()
