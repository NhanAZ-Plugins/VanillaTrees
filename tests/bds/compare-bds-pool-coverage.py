"""Compare independent BDS and plugin pools against the same held-out trees.

This is a diagnostic for nearest-neighbour coverage, not a seed-parity test.
Decorations omitted from older BDS captures are excluded from both sides.
"""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import random
import statistics
import subprocess
from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
SOURCES = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


def encode(shape, width, turn, index):
    bits = bytearray()
    for x, y, z, kind, axis in shape:
        if kind in 'fabcoy':
            kind, axis = 'f', '_'
        elif kind not in 'lrmdh':
            continue
        x, z = 2*x-(width-1), 2*z-(width-1)
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x, z = -z, x
        if turn & 1 and axis in ('x', 'z'):
            axis = 'z' if axis == 'x' else 'x'
        token = (x, y, z, kind, axis)
        i = index.setdefault(token, len(index))
        if i // 8 >= len(bits):
            bits.extend(b'\0' * (i//8+1-len(bits)))
        bits[i//8] |= 1 << (i%8)
    return int.from_bytes(bits, 'little')


def nearest(target, pool):
    best = 0.0
    n = target.bit_count()
    for candidate, size in pool:
        if min(n, size) <= best * max(n, size):
            continue
        overlap = (target & candidate).bit_count()
        best = max(best, overlap / (n+size-overlap))
    return best


def evaluate(targets, reference, count, repeats):
    rng = random.Random(20261231)
    out = {}
    for variant, modes in sorted(targets.items()):
        species, width = variant
        proc = subprocess.run(['php', 'tests/sapling-shapes.php', species, str(width), str(count*2),
                               'frozen-v5-184375208896351423'], cwd=ROOT, capture_output=True,
                              text=True, encoding='utf-8', check=True)
        attempts = [json.loads(line)['shape'] for line in proc.stdout.splitlines()]
        plugin = [s for s in attempts if s][:count]
        if len(plugin) != count:
            raise ValueError(f'Not enough successful plugin shapes for {variant}')
        for mode, shapes in sorted(modes.items()):
            refs = reference.get((*variant, mode), [])
            if len(refs) < count:
                continue
            index = {}
            target = [encode(s, width, 0, index) for s in shapes]
            def pool(rows):
                masks = {encode(s, width, t, index) for s in rows for t in range(8)}
                return [(m, m.bit_count()) for m in masks]
            pp = pool(plugin)
            plugin_scores = [nearest(t, pp) for t in target]
            bds_scores = []
            for _ in range(repeats):
                bp = pool(rng.sample(refs, count))
                bds_scores.append(statistics.mean(nearest(t, bp) for t in target))
            out[f'{species}:{width}:{mode}'] = {'targets': len(target), 'reference_available': len(refs),
                'plugin_mean': round(statistics.mean(plugin_scores), 5),
                'bds_pool_means': [round(v, 5) for v in bds_scores]}
        print('Evaluated', species, width, flush=True)
    return out


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('report', type=Path)
    parser.add_argument('--count', type=int, default=128)
    parser.add_argument('--repeats', type=int, default=3)
    args = parser.parse_args()
    if not 1 <= args.count <= 512 or not 1 <= args.repeats <= 10:
        parser.error('count must be 1..512 and repeats 1..10')
    targets = defaultdict(lambda: defaultdict(list))
    with gzip.open(SOURCES / 'sapling-holdout-v5.json.gz', 'rt', encoding='utf-8-sig') as f:
        data = json.load(f)
    for run in data['runs']:
        for e in run['events']:
            if e.get('status') == 'tree':
                targets[tuple(e['variant'])][e['mode']].append(list(decode(e['shape'])))
    reference = defaultdict(list)
    for source in ('saturation-samples.jsonl.gz', 'flowering-azalea-samples.jsonl.gz'):
        with gzip.open(ROOT / 'tests/bds' / source, 'rt', encoding='utf-8-sig') as f:
            for line in f:
                row = json.loads(line)
                e = row.get('data', row)
                reference[(*e['variant'], e['mode'])].append(list(decode(e['shape'])))
    result = {'scope': 'Independent nearest Jaccard on wood, roots and merged leaves, eight symmetries. '
                       'Both reference pools have the same number of trees. BDS pool scores are empirical '
                       'comparators, not a theoretical ceiling. Decorations are excluded.',
              'pool_size': args.count, 'repeats': args.repeats,
              'results': evaluate(targets, reference, args.count, args.repeats)}
    args.report.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
