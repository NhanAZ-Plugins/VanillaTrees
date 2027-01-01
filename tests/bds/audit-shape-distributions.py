"""Compare structural feature distributions with an equal-size BDS baseline.

Archived samples are development data. The statistic is the maximum difference
between empirical cumulative distributions. It does not measure seed parity.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import random
import statistics
import subprocess

from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]


def features(shape,width):
    if not shape: return None
    wood={(x,y,z) for x,y,z,k,a in shape if k=='l'}
    leaves={(x,y,z) for x,y,z,k,a in shape if k in 'fabcoy'}
    if not wood or not leaves: return None
    stem=0
    while all((x,stem,z) in wood for x in range(width) for z in range(width)): stem+=1
    radius=lambda p: (2*p[0]-width+1)**2+(2*p[2]-width+1)**2
    return dict(height=max(y for x,y,z in wood)+1,stem=stem,logs=len(wood),leaves=len(leaves),
        horizontal_logs=sum(k=='l' and a in ('x','z') for x,y,z,k,a in shape),
        root_blocks=sum(k in 'rm' for x,y,z,k,a in shape),
        leaf_radius2_max=max(map(radius,leaves)),
        leaf_radius2_mean=round(sum(map(radius,leaves))/len(leaves),1),
        leaf_low=min(y for x,y,z in leaves),leaf_high=max(y for x,y,z in leaves),
        flowering=sum(k=='b' for x,y,z,k,a in shape))


def distance(a,b):
    ca,cb=Counter(a),Counter(b); x=y=best=0
    for v in sorted(ca.keys()|cb.keys()):
        x+=ca[v]; y+=cb[v]; best=max(best,abs(x/len(a)-y/len(b)))
    return round(best,4)


def main():
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('output',type=Path)
    p.add_argument('--count',type=int,default=1024); a=p.parse_args()
    if not 2 <= a.count <= 4096: p.error('count must be 2..4096')
    bds=defaultdict(list)
    for source in ('saturation-samples.jsonl.gz','flowering-azalea-samples.jsonl.gz'):
        with gzip.open(ROOT/'tests/bds'/source,'rt',encoding='utf-8-sig') as f:
            for line in f:
                row=json.loads(line); row=row.get('data',row); s,w=row['variant']
                value=features(list(decode(row['shape'])),w)
                if value: bds[s,w].append(value)
    results={}
    for (s,w),rows in sorted(bds.items()):
        proc=subprocess.Popen(['php','tests/sapling-shapes.php',s,str(w),str(a.count*2),
                               'distribution-audit-v2'],cwd=ROOT,stdout=subprocess.PIPE,
                              text=True,encoding='utf-8')
        plugin=[]; failed=0
        for line in proc.stdout:
            row=features(json.loads(line)['shape'],w)
            if row: plugin.append(row)
            else: failed+=1
        if proc.wait(): raise RuntimeError('Plugin generator failed')
        n=min(a.count,len(rows)//2,len(plugin))
        if n<2: continue
        random.Random(20261231).shuffle(rows)
        targets,control=rows[:n],rows[n:2*n]
        metrics={}
        for k in targets[0]:
            t=[r[k] for r in targets]; c=[r[k] for r in control]; g=[r[k] for r in plugin[:n]]
            metrics[k]={'bds_mean':round(statistics.mean(t),3),'plugin_mean':round(statistics.mean(g),3),
                        'bds_vs_bds_D':distance(t,c),'bds_vs_plugin_D':distance(t,g)}
        histograms={k:{'bds':dict(sorted(Counter(r[k] for r in targets).items())),
                       'plugin':dict(sorted(Counter(r[k] for r in plugin[:n]).items()))}
                    for k in ('height','stem','logs')}
        results[f'{s}:{w}']={'targets':n,'plugin_failed_in_attempts':failed,'metrics':metrics,
                             'histograms':histograms}
        print('Audited',s,w,flush=True)
    a.output.write_text(json.dumps({'scope':__doc__,'results':results},indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
