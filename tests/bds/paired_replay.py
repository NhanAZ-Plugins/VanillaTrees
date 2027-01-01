"""Measure BDS replay reproducibility at identical seeds and feature origins."""
import argparse
from collections import defaultdict
import json
from pathlib import Path
import statistics

from paired_diff import compare, read_capture
from shape_codec import decode


def replay(left, right):
    def index(rows):
        return {(r['world_seed'], tuple(r['variant']), tuple(r['plot']), r['seq']): r for r in rows}
    a, b = index(left), index(right)
    if a.keys() != b.keys(): raise ValueError('Replay requires identical seeds and origins')
    groups = defaultdict(list)
    for key in sorted(a):
        if a[key]['feature'] != b[key]['feature']: raise ValueError('Feature mismatch')
        groups[key[1]].append(compare(decode(a[key]['shape']), decode(b[key]['shape']), key[2]))
    return {f'{v[0]}:{v[1]}': {'samples':len(scores),
            'exact':sum(s['first_difference'] is None for s in scores),
            'mean_jaccard':round(statistics.mean(s['jaccard'] for s in scores),4)}
            for v,scores in sorted(groups.items())}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('left',type=Path); p.add_argument('right',type=Path); p.add_argument('output',type=Path)
    args=p.parse_args()
    report={'scope':'Fresh BDS worlds, same seed, feature, placement order and origins. '
            'Block geometry includes axes and vine directions; leaf colors are merged.',
            'results':replay(read_capture(args.left),read_capture(args.right))}
    args.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
