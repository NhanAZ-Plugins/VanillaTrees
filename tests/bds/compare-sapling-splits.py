"""Compare independent BDS and plugin pools of equal size on a held-out capture."""
import argparse
import collections
import gzip
import importlib.util
import json
from pathlib import Path
import statistics
import subprocess
from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('sapling_eval',Path(__file__).with_name('evaluate-saplings.py'))
ev=importlib.util.module_from_spec(spec)
spec.loader.exec_module(ev)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('capture',type=Path)
    p.add_argument('output',type=Path)
    p.add_argument('--batches',type=int,default=4)
    args=p.parse_args()
    with gzip.open(args.capture,'rt',encoding='utf8') as f: data=json.load(f)
    native=collections.defaultdict(lambda: [[],[]])
    for e in data['runs'][0]['events']:
        if e['status']=='tree':
            native[(*e['variant'],e['mode'])][e['round']%2].append(list(decode(e['shape'])))
    result={}
    for species,width in sorted({(s,w) for s,w,m in native}):
        for mode in ('natural','meal'):
            halves=native.get((species,width,mode))
            if not halves or not all(halves): continue
            n=min(map(len,halves))
            if n<2: continue
            halves=[h[:n] for h in halves]
            scores=collections.defaultdict(list)
            for batch in range(args.batches):
                proc=subprocess.run(['php','tests/sapling-shapes.php',species,str(width),str(n*2),
                    f'split-{batch}-{mode}'],cwd=ROOT,capture_output=True,text=True,encoding='utf8',check=True)
                shapes=[[c for c in r['shape'] if c[3]!='S'] for r in map(json.loads,proc.stdout.splitlines()) if r['shape']][:n]
                if len(shapes)!=n: continue
                for direction in (0,1):
                    targets=halves[direction]
                    for metric in ('geometry','wood','oriented'):
                        transform=ev.oriented if metric=='oriented' else lambda s,w,t:ev.metrics.transform(s,w,t,metric)
                        plugin=list({transform(s,width,t) for s in shapes for t in range(8)})
                        bds=list({transform(s,width,t) for s in halves[1-direction] for t in range(8)})
                        for label,pool in [('plugin',plugin),('bds',bds)]:
                            scores[metric+':'+label].append(statistics.mean(
                                ev.metrics.nearest(transform(s,width,0),pool) for s in targets))
            result[f'{species}:{width}:{mode}']={'targets_per_half':n,'pool_size':n,
                'means':{k:round(statistics.mean(v),4) for k,v in scores.items()}}
    args.output.write_text(json.dumps({'method':'Even and odd capture rounds are disjoint. Equal-size '
        'candidate pools, eight symmetries, and independent PHP seeds. Scores measure nearest-shape '
        'coverage and do not establish seed-matched parity.','batches':args.batches,'results':result},indent=2)+'\n',
        encoding='utf8')
    print('Wrote',len(result),'groups')

if __name__=='__main__': main()
