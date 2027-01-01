"""Explore discrete spruce canopy parameters against flat-ground BDS saplings.

Uses the inspected v5 capture. Candidate matches ignore vines and block states.
"""
import argparse
from collections import Counter, defaultdict
from functools import lru_cache
import gzip
from itertools import product
import json
from pathlib import Path

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


@lru_cache(maxsize=None)
def canopy(height, lower, upper, max_radius, initial, limit, first):
    wood = {(0,y,0) for y in range(height)}
    leaves = set()
    radius = initial
    reset = first
    for y in range(height+upper, lower-1, -1):
        for x in range(-radius, radius+1):
            for z in range(-radius, radius+1):
                p = x,y,z
                if (radius and abs(x) == radius and abs(z) == radius) or p in wood:
                    continue
                leaves.add(p)
        if radius >= limit:
            radius,reset = reset,1
            limit = min(limit+1,max_radius)
        else:
            radius += 1
    return frozenset(leaves)


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('output', type=Path); a = p.parse_args()
    samples = []
    with gzip.open(DATA/'sapling-holdout-v5.json.gz','rt',encoding='utf-8-sig') as f:
        for run in json.load(f)['runs']:
            for e in run['events']:
                if e.get('status') != 'tree' or e['variant'] != ['spruce',1]:
                    continue
                shape = list(decode(e['shape']))
                wood = {(x,y,z) for x,y,z,k,axis in shape if k == 'l'}
                height = max(y for x,y,z in wood)+1
                leaves = frozenset((x,y,z) for x,y,z,k,axis in shape if k in 'fabcoy')
                samples.append((e['mode'],height,leaves))
    params = list(product(range(0,4),range(0,4),range(2,5),range(0,3),range(0,3),range(0,2)))
    hits = defaultdict(list)
    for q in params:
        for i,(_,height,leaves) in enumerate(samples):
            if canopy(height,*q) == leaves:
                hits[q].append(i)
    ranked = sorted(hits, key=lambda q: (-len(hits[q]), q))
    covered = set().union(*(set(v) for v in hits.values())) if hits else set()
    current = list(product(range(1,3),range(0,3),range(2,4),range(0,2),[1],[0]))
    current_covered = set().union(*(set(hits.get(q,[])) for q in current))
    result = {'scope':'Exploratory v5 data. Exact leaf coordinate sets on open ground. '
                      'Parameters are lower, upper, max radius, initial radius, limit, first reset.',
              'samples':len(samples), 'covered_by_any_candidate':len(covered),
              'covered_by_current_family':len(current_covered),
              'unmatched':dict(Counter(mode for i,(mode,_,_) in enumerate(samples) if i not in covered)),
              'candidates':[{'parameters':q,'matches':len(hits[q])} for q in ranked[:30]]}
    a.output.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8'); print(json.dumps(result))


if __name__ == '__main__':
    main()
