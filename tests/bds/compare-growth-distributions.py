"""Compare observed sapling structure distributions with the plugin generator.

Uses equal-sized samples and a BDS split baseline. This is a diagnostic of
structural distributions, not a seed-paired similarity percentage.
"""
import argparse
import collections
import gzip
import json
import math
from pathlib import Path
import random
import statistics
import subprocess

from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]


def features(shape,width):
    wood=[(x,y,z,a) for x,y,z,k,a in shape if k=='l']
    leaves=[(x,y,z) for x,y,z,k,a in shape if k in 'fabcoy']
    if not wood:
        raise ValueError('A successful tree must contain wood')
    top=max(y for x,y,z,a in wood)
    center=(width-1)/2
    radius=lambda x,z: max(abs(x-center),abs(z-center))
    leaf_top=max((y for x,y,z in leaves),default=top)
    return {
        'wood_height':top+1, 'wood_count':len(wood), 'leaf_count':len(leaves),
        'horizontal_logs':sum(a in ('x','z') for x,y,z,a in wood),
        'wood_radius':max(radius(x,z) for x,y,z,a in wood),
        'leaf_radius':max((radius(x,z) for x,y,z in leaves),default=0),
        'leaf_top':leaf_top, 'wood_mean_y':statistics.mean(y for x,y,z,a in wood),
        'leaf_mean_y':statistics.mean(y for x,y,z in leaves) if leaves else 0,
        'leaf_top_0_2':sum(leaf_top-y<=2 for x,y,z in leaves),
        'leaf_top_3_5':sum(3<=leaf_top-y<=5 for x,y,z in leaves),
        'leaf_top_6_plus':sum(leaf_top-y>=6 for x,y,z in leaves),
        'roots':sum(k in 'rmdh' for x,y,z,k,a in shape),
        'vines':sum(k=='v' for x,y,z,k,a in shape),
    }


def energy_test(a,b,rng,permutations):
    rows=a+b
    keys=list(rows[0])
    cols=list(zip(*([r[k] for k in keys] for r in rows)))
    scales=[statistics.pstdev(c) or 1 for c in cols]
    values=[[r[k]/s for k,s in zip(keys,scales)] for r in rows]
    n=len(a); size=len(rows)
    distances=[[0.0]*size for _ in rows]
    for i in range(size):
        for j in range(i):
            d=math.sqrt(sum((x-y)**2 for x,y in zip(values[i],values[j])))
            distances[i][j]=distances[j][i]=d
    def statistic(order):
        left,right=order[:n],order[n:]
        cross=sum(distances[i][j] for i in left for j in right)/(len(left)*len(right))
        within_a=sum(distances[i][j] for i in left for j in left)/len(left)**2
        within_b=sum(distances[i][j] for i in right for j in right)/len(right)**2
        return 2*cross-within_a-within_b
    order=list(range(size)); observed=statistic(order); extreme=0
    for _ in range(permutations):
        rng.shuffle(order)
        if statistic(order)>=observed-1e-12: extreme+=1
    return {'energy':round(observed,5),'permutation_p':round((extreme+1)/(permutations+1),5)}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive',type=Path)
    p.add_argument('report',type=Path)
    p.add_argument('--salt',default='growth-distribution-v1')
    p.add_argument('--permutations',type=int,default=199)
    args=p.parse_args()
    with gzip.open(args.archive,'rt',encoding='utf-8-sig') as f: data=json.load(f)
    grouped=collections.defaultdict(list)
    outcomes=collections.defaultdict(collections.Counter)
    for run in data['runs']:
        for e in run['events']:
            key=(*e['variant'],e['mode'])
            outcomes[key][e['status']]+=1
            if e['status']=='tree': grouped[key].append(list(decode(e['shape'])))
    rng=random.Random(741859)
    results={}
    for species,width in sorted({(s,w) for s,w,mode in grouped}):
        modes=[m for s,w,m in grouped if (s,w)==(species,width)]
        count=max(len(grouped[species,width,m]) for m in modes)
        proc=subprocess.run(['php','tests/sapling-shapes.php',species,str(width),str(count*4),args.salt],
                            cwd=ROOT,capture_output=True,text=True,encoding='utf-8',check=True)
        plugin=[features(r['shape'],width) for r in map(json.loads,proc.stdout.splitlines()) if r['shape']]
        if len(plugin)<count: raise RuntimeError('Insufficient successful plugin samples')
        for mode in sorted(modes):
            key=species,width,mode
            native=[features(s,width) for s in grouped[key]]
            # Equal-sized independent halves for both comparisons.
            half=len(native)//2
            if half<4: continue
            native=native[:half*2]; candidate=plugin[:half]
            baseline=energy_test(native[:half],native[half:],rng,args.permutations)
            comparison=energy_test(native[:half],candidate,rng,args.permutations)
            means={k:{'bds':round(statistics.mean(r[k] for r in native),3),
                       'plugin':round(statistics.mean(r[k] for r in candidate),3)}
                   for k in native[0]}
            results[f'{species}:{width}:{mode}']={
                'outcomes':dict(outcomes[key]),'per_group':half,
                'bds_vs_bds':baseline,'bds_vs_plugin':comparison,'means':means}
        print('Compared',species,width,flush=True)
    report={'scope':'Exploratory distribution test on successful trees. Independent samples, no seed pairing. '
                    'Permutation p-values are unadjusted and do not establish equivalence.',
            'archive':str(args.archive),'salt':args.salt,'permutations':args.permutations,'results':results}
    args.report.parent.mkdir(parents=True,exist_ok=True)
    args.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
