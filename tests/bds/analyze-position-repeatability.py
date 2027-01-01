"""Measure whether repeated BDS saplings at the same seed and position repeat."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics

from shape_codec import decode


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('capture',type=Path)
    parser.add_argument('output',type=Path)
    args=parser.parse_args()
    with gzip.open(args.capture,'rt',encoding='utf8') as stream: data=json.load(stream)
    groups=defaultdict(list)
    for run in data['runs']:
        for e in run['events']:
            if e.get('status')!='tree': continue
            shape=frozenset((x,y,z,'f' if k in 'fabcoy' else k,a)
                            for x,y,z,k,a in decode(e['shape']))
            groups[(*e['variant'],e['mode'],e['x'],e['y'],e['z'])].append(shape)
    result={}
    for (species,width,mode,x,y,z),shapes in sorted(groups.items()):
        counts=Counter(shapes)
        pairs=len(shapes)*(len(shapes)-1)//2
        same=sum(n*(n-1)//2 for n in counts.values())
        heights=[max((y for x,y,z,k,a in shape if k=='l'),default=-1)+1 for shape in shapes]
        result[f'{species}:{width}:{mode}:{x},{y},{z}']={
            'samples':len(shapes),'distinct_exact_shapes':len(counts),'identical_pairs':same,
            'possible_pairs':pairs,'height_counts':dict(sorted(Counter(heights).items())),
            'mean_height':round(statistics.mean(heights),3)}
    args.output.write_text(json.dumps({'world_seed':data.get('world_seed'),
        'scope':'Exact relative blocks and axes at the same position across separate growth trials. '
                'Leaf species colors are merged. Server RNG state and time are uncontrolled.',
        'results':result},indent=2)+'\n',encoding='utf8')
    print('Wrote',len(result),'position groups')


if __name__=='__main__': main()
