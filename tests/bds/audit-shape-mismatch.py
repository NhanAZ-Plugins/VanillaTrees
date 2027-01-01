"""Locate missing and extra blocks in nearest independent shapes (exploratory)."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]


def transform(shape, width, turn):
    out = set()
    for x, y, z, kind, axis in shape:
        if kind in 'fabcoy':
            kind, axis = 'f', '_'
        x, z = 2*x-(width-1), 2*z-(width-1)
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x, z = -z, x
        if turn & 1 and axis in ('x', 'z'):
            axis = 'z' if axis == 'x' else 'x'
        out.add((x, y, z, kind, axis))
    return frozenset(out)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive', type=Path)
    p.add_argument('species')
    p.add_argument('width', type=int)
    p.add_argument('output', type=Path)
    p.add_argument('--count', type=int, default=256)
    a = p.parse_args()
    if not 2 <= a.count <= 2048:
        p.error('count must be 2..2048')
    with gzip.open(a.archive, 'rt', encoding='utf-8-sig') as f:
        events = [e for run in json.load(f)['runs'] for e in run['events']
                  if e.get('status') == 'tree' and e['variant'] == [a.species, a.width]]
    if not events:
        p.error('No matching BDS samples')
    proc = subprocess.run(['php', 'tests/sapling-shapes.php', a.species, str(a.width), str(a.count),
                           'mismatch-development-v1'], cwd=ROOT, capture_output=True, text=True,
                          encoding='utf-8', check=True)
    shapes = [r['shape'] for r in map(json.loads, proc.stdout.splitlines()) if r['shape']]
    candidates = {transform(s, a.width, t) for s in shapes for t in range(8)}
    groups = defaultdict(lambda: {'missing': Counter(), 'extra': Counter(), 'scores': [], 'examples': []})
    for e in events:
        target = transform(list(decode(e['shape'])), a.width, 0)
        best = max(candidates, key=lambda c: len(c & target) / len(c | target))
        group = groups[e['mode']]
        score = len(best & target) / len(best | target)
        group['scores'].append(score)
        missing, extra = target-best, best-target
        for label, cells in [('missing', missing), ('extra', extra)]:
            group[label].update((y, kind) for x, y, z, kind, axis in cells)
        if len(group['examples']) < 4:
            group['examples'].append({'score': round(score, 4), 'missing': sorted(missing), 'extra': sorted(extra),
                'bds': sorted(target), 'candidate': sorted(best)})
    result = {'scope': 'Exploratory nearest independent shape, horizontal symmetries allowed.', 'variant': [a.species, a.width]}
    for mode, g in groups.items():
        result[mode] = {'n': len(g['scores']), 'mean': round(sum(g['scores'])/len(g['scores']), 4),
            'missing_per_layer': {f'{y}:{k}': round(n/len(g['scores']), 2) for (y,k),n in sorted(g['missing'].items())},
            'extra_per_layer': {f'{y}:{k}': round(n/len(g['scores']), 2) for (y,k),n in sorted(g['extra'].items())},
            'examples': g['examples']}
    a.output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print('Saved', a.output)


if __name__ == '__main__':
    main()
