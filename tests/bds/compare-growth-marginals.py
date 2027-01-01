"""Compare marginal tree dimensions and decorations without matching random seeds."""
import argparse
import collections
import gzip
import importlib.util
import json
from pathlib import Path
import random
import statistics
import subprocess
from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('distribution',Path(__file__).with_name('compare-growth-distributions.py'))
mod=importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


def distances(a,b):
    ca,cb=collections.Counter(a),collections.Counter(b)
    points=sorted(ca.keys()|cb.keys())
    left=right=0; ks=area=0.0; previous=points[0]
    for x in points:
        area+=abs(left-right)*(x-previous)
        left+=ca[x]/len(a); right+=cb[x]/len(b)
        ks=max(ks,abs(left-right));previous=x
    return {'ks':round(ks,5),'wasserstein':round(area,5),
            'bds_mean':round(statistics.mean(a),4),'plugin_mean':round(statistics.mean(b),4)}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive',type=Path);p.add_argument('report',type=Path)
    p.add_argument('--count',type=int,default=512);p.add_argument('--salt',default='growth-marginals-v1')
    a=p.parse_args()
    with gzip.open(a.archive,'rt',encoding='utf-8-sig') as f: data=json.load(f)
    groups=collections.defaultdict(list)
    for run in data['runs']:
        for e in run['events']:
            if e['status']=='tree':
                s,w=e['variant'];groups[s,w,e['mode']].append(mod.features(list(decode(e['shape'])),w))
    results={}
    for s,w in sorted({(s,w) for s,w,m in groups}):
        proc=subprocess.Popen(['php','tests/sapling-shapes.php',s,str(w),str(a.count*3),a.salt],
                              cwd=ROOT,stdout=subprocess.PIPE,text=True,encoding='utf-8')
        candidates=[]
        try:
            for line in proc.stdout:
                shape=json.loads(line)['shape']
                if shape:
                    candidates.append(mod.features(shape,w))
                    if len(candidates)==a.count: break
        finally:
            proc.stdout.close()
            if proc.poll() is None: proc.terminate()
            proc.wait()
        if len(candidates)<a.count: raise RuntimeError(f'Insufficient candidates for {s}:{w}')
        for mode in ('natural','meal'):
            native=groups.get((s,w,mode),[])
            if not native: continue
            result={}
            for key in native[0]:
                x=[r[key] for r in native]; y=[r[key] for r in candidates]
                result[key]=distances(x,y)
            results[f'{s}:{w}:{mode}']={'bds_n':len(native),'plugin_n':len(candidates),'metrics':result}
            print('Compared',s,w,mode,flush=True)
    report={'scope':'Independent successful trees. Marginal distances do not establish equivalence or seed parity.',
            'salt':a.salt,'results':results}
    a.report.parent.mkdir(parents=True,exist_ok=True)
    a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__':main()
