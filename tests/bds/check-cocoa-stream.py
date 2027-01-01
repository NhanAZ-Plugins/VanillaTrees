"""Compare cocoa scatter positions and ages with the pinned Helix worker."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def run(command,lines):
    p=subprocess.run(command,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in lines),
                     text=True,encoding='utf8',capture_output=True,check=True)
    return list(map(json.loads,p.stdout.splitlines()))


def main():
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('worker',type=Path)
    p.add_argument('--count',type=int,default=128); a=p.parse_args()
    cells=[dict(x=0,y=y,z=0,name='minecraft:jungle_log',props={'pillar_axis':'y'}) for y in range(-10,0)]
    req=[dict(feature='scatter_jungle_tree_cocoa_feature',seed=i,x=0,y=0,z=0,cells=cells,minY=-16,maxY=32)
         for i in range(a.count)]
    helix=run([str(a.worker.resolve())],req)
    ours=run(['php','tests/bds/cocoa-scatter-probe.php'],range(a.count))
    if len(helix)!=a.count or len(ours)!=a.count: raise ValueError('Incomplete output')
    errors=[]
    for i,(h,o) in enumerate(zip(helix,ours)):
        if not h.get('ok') and h.get('blocks'): raise ValueError('Unexpected worker result')
        expected={(b['x'],b['y'],b['z'],b['props']['age']) for b in h.get('blocks',[]) if b['name']=='minecraft:cocoa'}
        actual={tuple(c) for c in o['cells'] if abs(c[0])+abs(c[2])==1}
        if actual!=expected: errors.append(dict(seed=i,expected=sorted(expected),actual=sorted(actual)))
    print(json.dumps(dict(tested=a.count,exact=a.count-len(errors),errors=errors[:5]),indent=2))
    if errors: raise SystemExit(1)


if __name__=='__main__': main()
