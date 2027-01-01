"""Measure all 14 tree variants on fresh, frozen native BDS feature streams."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]
PAIRS=[('oak','spruce'),('spruce2','birch'),('jungle','jungle2'),('acacia','dark_oak'),
       ('cherry','pale_oak'),('poplar','mangrove'),('azalea','flowering_azalea')]

def digest(path): return hashlib.sha256(path.read_bytes()).hexdigest()

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True);p.add_argument('--output-dir',type=Path,required=True)
    p.add_argument('--seed-base',type=int,required=True)
    a=p.parse_args(); out=a.output_dir.resolve();out.mkdir(parents=True,exist_ok=True)
    frozen=out/'frozen.json'; protocol=out/'protocol.json'
    if frozen.exists() or protocol.exists(): raise RuntimeError('Use a new output directory')
    freeze=[sys.executable,'-B',str(HERE/'freeze-native-study.py'),str(frozen),'--server',str(a.source)]
    subprocess.run(freeze+['--seed-base',str(a.seed_base)],cwd=ROOT,check=True)
    protocol.write_text(json.dumps({'pairs':PAIRS,'wrapper_sha256':digest(Path(__file__))},indent=2)+'\n',encoding='utf-8')
    verify=freeze+['--verify']; subprocess.run(verify,cwd=ROOT,check=True)
    results={}
    for i,(first,second) in enumerate(PAIRS):
        stem=first+'-'+second; capture=out/(stem+'.json.gz'); report=out/(stem+'.json')
        seed=a.seed_base+i*104729
        print('Capturing',stem,'seed',seed,flush=True)
        subprocess.run([sys.executable,'-B','-u',str(HERE/'run-rule-probe.py'),'--source',str(a.source),
                        '--seed',str(seed),'--native-pair',first,second,'--output',str(capture)],cwd=ROOT,check=True)
        subprocess.run(['php',str(HERE/'compare-native-neighbors-v2.php'),str(capture),str(report),'native'],
                       cwd=ROOT,check=True,stdout=subprocess.DEVNULL)
        rows=json.loads(report.read_text(encoding='utf-8'))['results']
        for name in (first,second):
            if name not in rows or rows[name]['holdout']['n']!=32:
                raise RuntimeError('Incomplete holdout for '+name)
        results.update(rows)
        (out/'summary.json').write_text(json.dumps({'scope':'Controlled native features only. '
            'These scores do not measure actual sapling interactions or world generation.',
            'results':results},indent=2)+'\n',encoding='utf-8')
    subprocess.run(verify,cwd=ROOT,check=True)
    if json.loads(protocol.read_text(encoding='utf-8'))['wrapper_sha256']!=digest(Path(__file__)):
        raise RuntimeError('Wrapper changed during capture')
    print('Verified',len(results),'variants',flush=True)

if __name__=='__main__':main()
