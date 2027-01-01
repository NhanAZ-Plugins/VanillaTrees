"""Compare vine attachment geometry in BDS and independent plugin trees.

The direction masks are measured as recorded. The four offsets are reported
without assuming which bit represents which direction.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'
DIRS = {'east':(1,0),'west':(-1,0),'south':(0,1),'north':(0,-1)}


def measure(shape):
    if not shape:
        return None
    blocks = {(x,y,z):(k,str(a)) for x,y,z,k,a in shape}
    counts = Counter()
    for (x,y,z),(kind,axis) in blocks.items():
        if kind != 'v':
            continue
        counts['vines'] += 1
        counts['mask_'+axis] += 1
        if blocks.get((x,y+1,z),('',))[0] == 'v':
            counts['vine_above'] += 1
        else:
            counts['top_segments'] += 1
        for name,(dx,dz) in DIRS.items():
            near = blocks.get((x+dx,y,z+dz),('',))[0]
            if near in ('f','a','b','c','o','y','l','r','m'):
                counts['support_'+name] += 1
                counts['mask_'+axis+'_support_'+name] += 1
    return counts


def summarize(rows):
    total = sum(rows,Counter())
    return {'trees':len(rows), 'counts':dict(sorted(total.items()))}


def main():
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('output',type=Path)
    p.add_argument('--count',type=int,default=512); a=p.parse_args()
    if not 2 <= a.count <= 2048:
        p.error('count must be 2..2048')
    bds=defaultdict(list)
    with gzip.open(DATA/'sapling-holdout-v5.json.gz','rt',encoding='utf-8-sig') as f:
        for run in json.load(f)['runs']:
            for e in run['events']:
                if e.get('status') == 'tree' and e['variant'][0] in ('mangrove','jungle','dark_oak','oak','spruce'):
                    row=measure(list(decode(e['shape'])))
                    if row is not None:
                        bds[tuple(e['variant']),e['mode']].append(row)
    result={}
    for species,width in sorted({variant for variant,mode in bds}):
        proc=subprocess.Popen(['php','tests/sapling-shapes.php',species,str(width),str(a.count),
                               'vine-attachment-audit-v1'],cwd=ROOT,stdout=subprocess.PIPE,
                              text=True,encoding='utf-8')
        plugin=[measure(json.loads(line)['shape']) for line in proc.stdout]
        if proc.wait():
            raise RuntimeError('Plugin generator failed')
        for ((s,w),mode),rows in bds.items():
            if (s,w)==(species,width):
                result[f'{s}:{w}:{mode}']={'bds':summarize(rows),
                                           'plugin':summarize([r for r in plugin if r is not None])}
    a.output.write_text(json.dumps({'scope':__doc__,'results':result},indent=2)+'\n',encoding='utf-8')
    print('Audited',len(result),'groups')


if __name__ == '__main__':
    main()
