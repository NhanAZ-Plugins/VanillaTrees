"""Test whether observed BDS wood skeletons occur in a plugin sample pool.

This is a support diagnostic on inspected data, not a parity measurement.
An absent skeleton may simply be rare. Horizontal rotations and reflections
are allowed, with log axes transformed along with the coordinates.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import random
import subprocess

from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]
DATA=ROOT/'tests/bds/runs/2026-12-31-feature-streams'


def signature(shape,width):
    if not shape:
        return None
    wood=[(2*x-width+1,y,2*z-width+1,a) for x,y,z,k,a in shape if k=='l']
    if not wood:
        return None
    variants=[]
    for turn in range(8):
        out=[]
        for x,y,z,a in wood:
            if turn&4: x=-x
            for _ in range(turn&3): x,z=-z,x
            if turn&1 and a in ('x','z'): a='z' if a=='x' else 'x'
            out.append((x,y,z,a))
        variants.append(tuple(sorted(out)))
    return min(variants)


def main():
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('output',type=Path)
    p.add_argument('--count',type=int,default=2048)
    p.add_argument('--variant',action='append',default=[] ,help='species:width, repeat as needed')
    a=p.parse_args()
    if not 2 <= a.count <= 16384: p.error('count must be 2..16384')
    variants=[(s,int(w)) for s,w in (v.split(':') for v in a.variant)] or [
        ('cherry',1),('acacia',1),('jungle',2),('dark_oak',2),('pale_oak',2)]
    refs=defaultdict(Counter)
    with gzip.open(ROOT/'tests/bds/saturation-samples.jsonl.gz','rt',encoding='utf-8-sig') as f:
        for line in f:
            row=json.loads(line); variant=tuple(row['variant'])
            if variant in variants:
                refs[variant][signature(list(decode(row['shape'])),variant[1])]+=1
    results={}
    for species,width in variants:
        proc=subprocess.Popen(['php','tests/sapling-shapes.php',species,str(width),str(a.count),
                               'wood-support-audit-v1'],cwd=ROOT,stdout=subprocess.PIPE,
                              text=True,encoding='utf-8')
        pool=set(); generated=[]; failed=0
        for line in proc.stdout:
            sig=signature(json.loads(line)['shape'],width)
            if sig is None: failed+=1
            else: pool.add(sig); generated.append(sig)
        if proc.wait(): raise RuntimeError('Plugin generator failed')
        ref=refs[species,width]; ref.pop(None,None)
        comparisons=[]
        records=list(ref.elements()); n=min(len(generated),len(records)//2)
        for repeat in range(3):
            random.Random(20261231+repeat).shuffle(records)
            held=records[n:2*n]; bds_pool=set(records[:n]); plugin_pool=set(generated[repeat*n:(repeat+1)*n])
            if len(generated[repeat*n:(repeat+1)*n])<n: plugin_pool=set(generated[:n])
            comparisons.append({'pool_size':n,'targets':len(held),
                'bds_exact':sum(k in bds_pool for k in held),
                'plugin_exact':sum(k in plugin_pool for k in held)})
        results[f'{species}:{width}']={'plugin_attempts':a.count,'plugin_failed':failed,
            'plugin_unique_skeletons':len(pool),'bds_samples':sum(ref.values()),
            'bds_unique_skeletons':len(ref),'bds_samples_in_pool':sum(n for k,n in ref.items() if k in pool),
            'bds_unique_in_pool':len(ref.keys() & pool),'equal_pool_comparisons':comparisons}
        print('Audited',species,width,flush=True)
    a.output.write_text(json.dumps({'scope':__doc__, 'results':results},indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
