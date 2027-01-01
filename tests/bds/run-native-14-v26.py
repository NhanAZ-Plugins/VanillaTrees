"""Measure 14 native tree features with independent jungle decoration disabled."""
import argparse
from concurrent.futures import ThreadPoolExecutor, as_completed
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]
HERE=Path(__file__).resolve().parent
INST=HERE/"instrumentation"
PAIRS=[("oak","spruce"),("spruce2","birch"),("jungle","jungle2"),("acacia","dark_oak"),
       ("cherry","pale_oak"),("poplar","mangrove"),("azalea","flowering_azalea")]

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path,required=True);p.add_argument("--output",type=Path,required=True)
    p.add_argument("--seed-base",type=int,required=True);p.add_argument("--workers",type=int,choices=(1,2),default=2)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    if (out/"frozen.json").exists():raise RuntimeError("Use a new output directory")
    paths=list((ROOT/"src").rglob("*.php"))+list((INST/"native-tree-probe").rglob("*"))
    paths += [HERE/"probe-native-pair-v4.js",HERE/"gametest-level.dat",Path(__file__).resolve()]
    paths += [INST/n for n in ("run-rule-probe-v8.py","native_pair_pack_no_jungle_vines.py","native-feature-specs.json",
                                "compare-native-neighbors-v2.php")]
    paths += [a.source/"bedrock_server.exe"]
    def snapshot():return {str(f):sha(f) for f in paths if f.is_file()}
    frozen={"seed_base":str(a.seed_base),"workers":a.workers,"files":snapshot(),
        "scope":"Controlled native features with random ticks and the independent jungle vine decoration disabled. Not actual sapling or worldgen parity."}
    (out/"frozen.json").write_text(json.dumps(frozen,indent=2)+"\n",encoding="utf-8")
    def run(i):
        pair=PAIRS[i];stem="-".join(pair);capture=out/(stem+".json.gz");report=out/(stem+".json")
        with (out/(stem+".log")).open("w",encoding="utf-8") as log:
            subprocess.run([sys.executable,"-B","-u",str(INST/"run-rule-probe-v8.py"),
                "--source",str(a.source),"--seed",str(a.seed_base+i*104729),"--port",str(50600+i*2),
                "--native-pair",*pair,"--output",str(capture)],cwd=ROOT,stdout=log,stderr=subprocess.STDOUT,check=True)
            subprocess.run(["php",str(INST/"compare-native-neighbors-v2.php"),str(capture),str(report),
                "native","--details"],cwd=ROOT,stdout=subprocess.DEVNULL,check=True)
        data=json.loads(report.read_text(encoding="utf-8"))["results"]
        if set(data)!=set(pair) or any(data[n]["holdout"]["n"]!=480 for n in pair):
            raise RuntimeError("Incomplete results for "+stem)
        print("Measured",stem,flush=True)
        return data
    results={}
    with ThreadPoolExecutor(max_workers=a.workers) as pool:
        futures=[pool.submit(run,i) for i in range(len(PAIRS))]
        for future in as_completed(futures):results.update(future.result())
    if snapshot()!=frozen["files"]:raise RuntimeError("Inputs changed during capture")
    report={"scope":frozen["scope"],"results":results}
    (out/"summary.json").write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    print("Verified",len(results),"variants",flush=True)

if __name__=="__main__":main()
