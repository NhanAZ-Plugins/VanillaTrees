"""Check jungle bush geometry and RNG consumption against the pinned Helix worker."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def run(command,rows):
    p=subprocess.run(command,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in rows),
                     text=True,encoding='utf8',capture_output=True,check=True)
    result=list(map(json.loads,p.stdout.splitlines()))
    if len(result)!=len(rows): raise ValueError('Incomplete worker output')
    return result


def main():
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('worker',type=Path)
    p.add_argument('--count',type=int,default=128); a=p.parse_args()
    cells=[dict(x=x,y=-1,z=z,name='minecraft:grass_block') for x in range(-5,6) for z in range(-5,6)]
    requests=[dict(feature='jungle_bush_feature',seed=i,x=0,y=0,z=0,cells=cells,minY=-3,maxY=32)
              for i in range(a.count)]
    helix=run([str(a.worker.resolve())],requests)
    ours=run(['php','tests/bds/legacy-shape-probe.php'],
             [dict(feature='jungle_bush',seed=i) for i in range(a.count)])
    failures=[]
    for i,(h,o) in enumerate(zip(helix,ours)):
        if not h.get('ok') or h.get('error'): raise ValueError(f'Helix failed at {i}: {h.get("error")}')
        expected={(b['x'],b['y'],b['z']):b['name'] for b in h.get('blocks',[])}
        actual={(x,y,z):'minecraft:'+('jungle_log' if k=='l' else 'oak_leaves') for x,y,z,k,_ in o['shape']}
        actual[0,-1,0]='minecraft:dirt'
        if actual!=expected:
            failures.append(dict(seed=i,missing=len(expected.keys()-actual.keys()),extra=len(actual.keys()-expected.keys()),
                                 different=sum(actual[k]!=expected[k] for k in actual.keys() & expected.keys())))
    print(json.dumps(dict(tested=a.count,exact=a.count-len(failures),failures=failures[:20]),indent=2))
    if failures: raise SystemExit(1)


if __name__=='__main__': main()
