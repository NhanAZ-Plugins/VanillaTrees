"""Measure repeated explicit BDS feature placements at identical coordinates."""
import argparse
from collections import defaultdict
import json
from pathlib import Path

from shape_codec import decode


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('capture',type=Path)
    p.add_argument('output',type=Path)
    p.add_argument('--seed',required=True,help='World seed read from level.dat')
    args=p.parse_args()
    groups=defaultdict(list)
    for event,row in json.loads(args.capture.read_text(encoding='utf8'))['rows']:
        if event!='TREE': continue
        groups[row['species'],tuple(row['plot'])].append(row)
    result={}
    for (species,plot),rows in sorted(groups.items()):
        valid=[r for r in rows if r['placed'] and r['logs'] and not r['boundary']]
        shapes={tuple(sorted(decode(r['shape']))) for r in valid}
        result[f'{species}:{",".join(map(str,plot))}']={
            'attempts':len(rows),'valid':len(valid),'distinct_exact_shapes':len(shapes)}
    args.output.write_text(json.dumps({'world_seed':args.seed,
        'scope':'Repeated Dimension.placeFeature calls at the same coordinates. The API does not expose its '
        'random stream. This does not establish how natural chunk generation seeds features.',
        'results':result},indent=2)+'\n',encoding='utf8')


if __name__=='__main__': main()
