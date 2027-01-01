"""Compare invariant shape statistics on development captures and independent plugin draws."""
import argparse
import collections
import gzip
import json
import math
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]


def features(shape, width):
    wood = {(x, y, z) for x, y, z, k, a in shape if k == 'l'}
    leaves = {(x, y, z) for x, y, z, k, a in shape if k in 'fabcoy'}
    if not wood or not leaves:
        return {}
    stem = 0
    while all((x, stem, z) in wood for x in range(width) for z in range(width)):
        stem += 1
    top = max(y for x, y, z in wood)
    radius2 = lambda p: (2*p[0]-(width-1))**2 + (2*p[2]-(width-1))**2
    result = {
        'wood_top': top+1, 'full_stem': stem, 'logs': len(wood), 'leaves': len(leaves),
        'outer_wood': sum(not (0 <= x < width and 0 <= z < width) for x, y, z in wood),
        'horizontal_logs': sum(k == 'l' and a in ('x', 'z') for x, y, z, k, a in shape),
        'leaf_top': max(y for x, y, z in leaves)+1,
        'leaf_bottom': min(y for x, y, z in leaves),
        'leaf_mean_y': statistics.mean(y for x, y, z in leaves),
        'leaf_mean_radius2': statistics.mean(map(radius2, leaves)),
        'leaf_max_radius2': max(map(radius2, leaves)),
    }
    for delta in range(-8, 5):
        result[f'leaves_at_wood_top_{delta:+}'] = sum(y == top+delta for x, y, z in leaves)
    return result


def compare(left, right):
    a, b = statistics.mean(left), statistics.mean(right)
    se = math.sqrt(statistics.variance(left)/len(left) + statistics.variance(right)/len(right))
    # A descriptive standardized difference. Multiple features are correlated.
    return {'bds_mean': round(a, 4), 'plugin_mean': round(b, 4),
            'standard_error': round(se, 4), 'difference_in_se': round((b-a)/se, 3) if se else None}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('capture', type=Path, help='Development BDS events JSONL gzip')
    p.add_argument('output', type=Path)
    p.add_argument('--count', type=int, default=512)
    args = p.parse_args()
    if not 2 <= args.count <= 4096:
        p.error('count must be between 2 and 4096')
    samples = collections.defaultdict(list)
    with gzip.open(args.capture, 'rt', encoding='utf8') as stream:
        for line in stream:
            row = json.loads(line)
            if row.get('group') != 'structures' or row.get('event') != 'TREE':
                continue
            e = row['data']
            samples[tuple(e['variant'])].append(features(list(decode(e['shape'])), e['variant'][1]))
    results = {}
    for (species, width), values in sorted(samples.items()):
        proc = subprocess.Popen(['php', 'tests/sapling-shapes.php', species, str(width), str(args.count),
                                 'distribution-development'], cwd=ROOT, stdout=subprocess.PIPE,
                                text=True, encoding='utf8')
        generated = [features(r['shape'], width) for r in map(json.loads, proc.stdout) if r['shape']]
        if proc.wait():
            raise RuntimeError('Plugin generator failed')
        values = [v for v in values if v]
        generated = [v for v in generated if v]
        if min(len(values), len(generated)) < 2:
            continue
        results[f'{species}:{width}'] = {'bds_samples': len(values), 'plugin_samples': len(generated),
            'features': {k: compare([v[k] for v in values], [v[k] for v in generated]) for k in values[0]}}
    args.output.write_text(json.dumps({'scope': 'Development captures, pooled growth modes. '
        'Independent draws and correlated statistics. No seed-matched parity claim.',
        'results': results}, indent=2)+'\n', encoding='utf8')
    print('Wrote', len(results), 'variants')


if __name__ == '__main__':
    main()
