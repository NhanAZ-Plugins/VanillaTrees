"""Freeze and collect a fresh independent mangrove growth sample."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]


def digest(path):
    h=hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda:f.read(1024*1024),b""):h.update(chunk)
    return h.hexdigest()


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path,required=True);p.add_argument("--output",type=Path,required=True)
    p.add_argument("--seed",type=int,required=True)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    if (out/"frozen.json").exists():raise RuntimeError("Use a new output directory")
    files=sorted((ROOT/"src/VanillaTrees").glob("*.php"))
    files += [ROOT/"tests/bds"/n for n in ("run-mangrove-confirmation-v2.py","run-bds-growth-v15.py",
        "probe-sapling-mangrove-v15.js","native-capture.js","shape_codec.py","gametest-level.dat","confirm-mangrove-v2.py")]
    files += [ROOT/"tests/sapling-shapes.php"]
    def snapshot():return {str(f.relative_to(ROOT)).replace("\\","/"):digest(f) for f in files}
    frozen={"seed":str(a.seed),"bds_sha256":digest(a.source/"bedrock_server.exe"),"files":snapshot()}
    (out/"frozen.json").write_text(json.dumps(frozen,indent=2)+"\n",encoding="utf-8")
    capture=out/"saplings.json.gz"
    subprocess.run([sys.executable,"-B","-u","tests/bds/run-bds-growth-v15.py","--source",str(a.source),
        "--output",str(capture),"--seed",str(a.seed),"--sapling-mangrove-v15"],cwd=ROOT,check=True)
    if snapshot()!=frozen["files"] or digest(a.source/"bedrock_server.exe")!=frozen["bds_sha256"]:
        raise RuntimeError("Inputs changed during capture")
    subprocess.run([sys.executable,"-B","tests/bds/confirm-mangrove-v2.py",str(capture),str(out/"comparison.json")],
                   cwd=ROOT,check=True)
    print("Frozen inputs verified",flush=True)


if __name__=="__main__":main()
