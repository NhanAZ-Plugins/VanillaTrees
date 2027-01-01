"""Compare symmetry-averaged voxel occupancy of independent sapling samples.

The overlap measures population-level block locations. It does not measure
whole-tree equality or seed parity. BDS split samples show sampling variation.
"""
import argparse
import collections
import gzip
import json
from pathlib import Path
import subprocess
from shape_codec import decode

ROOT=Path(__file__).resolve().parents[2]


def occupancy(shape,width):
    # A dihedral orbit represents a voxel after averaging eight horizontal
    # rotations/reflections. Center wide trunks on the actual 2x2 base.
    base=[(x,z) for x,y,z,k,a in shape if k=='l' and y==0]
    ox=min(x for x,z in base) if width==2 and len(base)>=4 else 0
    oz=min(z for x,z in base) if width==2 and len(base)>=4 else 0
    out=collections.Counter()
    for x,y,z,k,axis in shape:
        if k=='S': continue  # older BDS growth captures omit shelf mushrooms
        if k in 'fabcoy': k='f'
        if k not in 'flrmdhvpgs': continue
        x=abs(2*(x-ox)-(width-1));z=abs(2*(z-oz)-(width-1))
        if x>z: x,z=z,x
        out[k,y,x,z]+=1
    return out


def overlap(a,na,b,nb,kinds):
    keys={k for k in a.keys()|b.keys() if k[0] in kinds}
    both=sum(min(a[k]/na,b[k]/nb) for k in keys)
    union=sum(max(a[k]/na,b[k]/nb) for k in keys)
    return both/union if union else 1.0


def combine(rows):
    c=collections.Counter()
    for row in rows:c.update(row)
    return c


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive',type=Path);p.add_argument('report',type=Path)
    p.add_argument('--count',type=int,default=512);p.add_argument('--salt',default='occupancy-v1')
    a=p.parse_args()
    with gzip.open(a.archive,'rt',encoding='utf-8-sig') as f:data=json.load(f)
    native=collections.defaultdict(list)
    for run in data['runs']:
        for e in run['events']:
            if e['status']=='tree':
                s,w=e['variant'];native[s,w,e['mode']].append(occupancy(list(decode(e['shape'])),w))
    result={}
    for s,w in sorted({(s,w) for s,w,m in native}):
        proc=subprocess.Popen(['php','tests/sapling-shapes.php',s,str(w),str(a.count*4),a.salt],
                              cwd=ROOT,stdout=subprocess.PIPE,text=True,encoding='utf-8')
        candidates=[]
        try:
            for line in proc.stdout:
                shape=json.loads(line)['shape']
                if shape:
                    candidates.append(occupancy(shape,w))
                    if len(candidates)==a.count:break
        finally:
            proc.stdout.close()
            if proc.poll() is None:proc.terminate()
            proc.wait()
        if len(candidates)!=a.count:raise RuntimeError('Insufficient plugin samples')
        plugin=combine(candidates)
        for mode in ('natural','meal'):
            rows=native.get((s,w,mode),[]);n=len(rows)
            if n<4:continue
            total=combine(rows);half=n//2
            left=combine(rows[:half]);right=combine(rows[half:half*2])
            metrics={}
            for label,kinds in [('geometry','flrmdh'),('wood_roots','lrmdh'),
                                ('canopy','lf'),('decorations','vpgs')]:
                metrics[label]={'bds_plugin':round(overlap(total,n,plugin,len(candidates),kinds),5),
                                'bds_split':round(overlap(left,half,right,half,kinds),5)}
            result[f'{s}:{w}:{mode}']={'bds_n':n,'plugin_n':len(candidates),'metrics':metrics}
        print('Compared',s,w,flush=True)
    out={'scope':'Symmetry-averaged voxel occupancy intersection over union. '
         'This is a population distribution proxy, not per-tree or seed-paired similarity. '
         'BDS split uses half-sized samples. Block axes and decoration states are merged.',
         'salt':a.salt,'results':result}
    a.report.parent.mkdir(parents=True,exist_ok=True)
    a.report.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__':main()
