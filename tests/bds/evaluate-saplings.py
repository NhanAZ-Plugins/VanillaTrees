"""Evaluate the sapling generator against archived BDS growth captures."""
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
spec=importlib.util.spec_from_file_location('metrics',Path(__file__).with_name('evaluate-structure.py'))
metrics=importlib.util.module_from_spec(spec)
spec.loader.exec_module(metrics)

def stats(shapes):
    if not shapes: return {}
    def features(s):
        wood=[(x,y,z,a) for x,y,z,k,a in s if k=='l']
        leaf=sum(k in 'fabcoy' for x,y,z,k,a in s)
        return (max((y for x,y,z,k,a in s),default=0)+1,len(wood),leaf,
                sum(a not in ('y','_') for x,y,z,a in wood))
    columns=list(zip(*(features(s) for s in shapes)))
    return {name:{'mean':round(statistics.mean(col),3),'min':min(col),'max':max(col)}
            for name,col in zip(('height','logs','leaves','horizontal_logs'),columns)}

def oriented(shape,width,turn):
    """Apply the same horizontal transform to vine attachment faces and coordinates."""
    faces={1:(0,-1),2:(1,0),4:(0,1),8:(-1,0)}
    reverse={v:k for k,v in faces.items()}
    result=set()
    for x,y,z,k,axis in shape:
        if k in 'fabcoy': k='f'
        x,z=2*x-(width-1),2*z-(width-1)
        if turn&4: x=-x
        for _ in range(turn&3): x,z=-z,x
        if turn&1 and axis in ('x','z'): axis='z' if axis=='x' else 'x'
        if k=='v' and str(axis).isdigit():
            mask=int(axis);new=0
            for bit,(dx,dz) in faces.items():
                if not mask&bit: continue
                if turn&4: dx=-dx
                for _ in range(turn&3): dx,dz=-dz,dx
                new|=reverse[dx,dz]
            axis=str(new)
        result.add((x,y,z,k,axis))
    return frozenset(result)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive',type=Path,help='repeat-growth.json.gz')
    p.add_argument('report',type=Path)
    p.add_argument('--candidates',type=int,default=128)
    p.add_argument('--salt',default='development')
    p.add_argument('--reference',type=Path,action='append',default=[],
                   help='Independent historical BDS events JSONL gzip, repeat for multiple files')
    a=p.parse_args()
    with gzip.open(a.archive,'rt',encoding='utf-8-sig') as f: data=json.load(f)
    native=collections.defaultdict(list)
    for run in data['runs']:
        for e in run['events']:
            if e.get('status')=='tree':
                native[(*e['variant'],e['mode'])].append(list(decode(e['shape'])))
    reference=collections.defaultdict(list)
    for path in a.reference:
        with gzip.open(path,'rt',encoding='utf-8-sig') as f:
            for r in map(json.loads,f):
                if r.get('group')=='structures' and r.get('event')=='TREE':
                    e=r['data'];reference[(*e['variant'],e['mode'])].append(list(decode(e['shape'])))
    results={}
    for species,width in sorted({(s,w) for s,w,m in native}):
        out=subprocess.run(['php','tests/sapling-shapes.php',species,str(width),str(a.candidates*2),a.salt],
                           cwd=ROOT,capture_output=True,text=True,encoding='utf-8',check=True)
        rows=[]; successes=0
        for row in map(json.loads,out.stdout.splitlines()):
            rows.append(row)
            if row['shape']: successes+=1
            if successes==a.candidates: break
        if successes!=a.candidates: raise RuntimeError('Insufficient successful candidates')
        # The capture does not include shelf mushrooms. Compare the same block kinds.
        shapes=[[c for c in r['shape'] if c[3]!='S'] for r in rows if r['shape']]
        candidates={metric:list({metrics.transform(s,width,t,metric) for s in shapes for t in range(8)})
                    for metric in ('geometry','full','wood')}
        candidates['oriented']=list({oriented(s,width,t) for s in shapes for t in range(8)})
        for mode in ('natural','meal'):
            samples=native.get((species,width,mode),[])
            if not samples: continue
            scores={}
            for metric,options in candidates.items():
                vals=[metrics.nearest(oriented(s,width,0) if metric=='oriented' else
                      metrics.transform(s,width,0,metric),options) for s in samples]
                scores[metric]=metrics.summarize(vals)
            result={
                'bds_samples':len(samples),'generated':len(shapes),'attempted':len(rows),
                'failed_generation':len(rows)-len(shapes),
                'bds_features':stats(samples),'plugin_features':stats(shapes),'scores':scores}
            refs=reference.get((species,width,mode),[])[:a.candidates]
            if refs:
                options={metric:list({metrics.transform(s,width,t,metric) for s in refs for t in range(8)})
                         for metric in ('geometry','full','wood')}
                options['oriented']=list({oriented(s,width,t) for s in refs for t in range(8)})
                result['bds_reference']={'candidates':len(refs),'scores':{
                    metric:metrics.summarize([metrics.nearest(oriented(s,width,0) if metric=='oriented' else
                        metrics.transform(s,width,0,metric),choices) for s in samples])
                    for metric,choices in options.items()}}
            results[f'{species}:{width}:{mode}']=result
    report={'method':'Independent nearest Jaccard over a fixed candidate pool and eight symmetries. '
            'This is coverage, not seed-matched parity. The archive was used in development.',
            'capture_scope':'Shelf mushrooms are excluded. Oriented scores rotate vine attachments.',
            'candidates':a.candidates,'salt':a.salt,'results':results}
    a.report.parent.mkdir(parents=True,exist_ok=True)
    a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
    print('Wrote',len(results),'groups to',a.report)

if __name__=='__main__': main()
