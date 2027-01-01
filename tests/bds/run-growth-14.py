"""Freeze and collect independent real-growth samples for the remaining variants."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]

def digest(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1024*1024),b''): h.update(b)
    return h.hexdigest()

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True);p.add_argument('--output',type=Path,required=True)
    p.add_argument('--seed',type=int,required=True)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    manifest=out/'frozen.json'
    if manifest.exists():raise RuntimeError('Use a new output directory')
    files=sorted((ROOT/'src/VanillaTrees').glob('*.php'))
    files += [ROOT/'tests/bds'/n for n in ('run-growth-14.py','run-bds-growth-v14.py',
        'probe-sapling-holdout-v14-a.js','probe-sapling-holdout-v14-b.js','native-capture.js',
        'compare-growth-distributions.py','compare-growth-marginals.py','compare-growth-occupancy.py',
        'shape_codec.py','gametest-level.dat')]
    files += [ROOT/'tests/sapling-shapes.php']
    def snapshot():return {str(f.relative_to(ROOT)).replace('\\','/'):digest(f) for f in files}
    frozen={'seed_base':str(a.seed),'bds_sha256':digest(a.source/'bedrock_server.exe'),'files':snapshot(),
            'scope':'Actual BDS simulated-player bone meal and accelerated natural growth. Independent shapes.'}
    manifest.write_text(json.dumps(frozen,indent=2)+'\n',encoding='utf-8')
    for i,label in enumerate(('a','b')):
        capture=out/('saplings-'+label+'.json.gz')
        subprocess.run([sys.executable,'-B','-u','tests/bds/run-bds-growth-v14.py','--source',str(a.source),
            '--output',str(capture),'--seed',str(a.seed+i*104729),'--sapling-holdout-v14-'+label],
            cwd=ROOT,check=True)
        if snapshot()!=frozen['files'] or digest(a.source/'bedrock_server.exe')!=frozen['bds_sha256']:
            raise RuntimeError('Inputs changed during capture')
        for script,name,extra in [('compare-growth-distributions.py','distribution',['--permutations','999']),
                                  ('compare-growth-marginals.py','marginals',['--count','1024']),
                                  ('compare-growth-occupancy.py','occupancy',['--count','1024'])]:
            subprocess.run([sys.executable,'-B','tests/bds/'+script,str(capture),
                str(out/(name+'-'+label+'.json')),'--salt','growth-v14-'+label]+extra,cwd=ROOT,check=True)
    print('Frozen inputs verified',flush=True)

if __name__=='__main__':main()
