"""Compare isolated BDS feature placements with the plugin at the same seed and position."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics
import struct
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
VARIANTS = {('oak',1), ('spruce',1), ('spruce',2), ('birch',1), ('jungle',1),
            ('jungle',2), ('acacia',1), ('dark_oak',2), ('cherry',1), ('pale_oak',2),
            ('poplar',1), ('mangrove',1), ('azalea',1), ('flowering_azalea',1)}


def read_capture(root):
    metadata = json.loads((root / 'paired-run.json').read_text(encoding='utf-8-sig'))
    level = (root / 'shard-0/instances/oaktest/server/worlds/world/level.dat').read_bytes()
    marker = level.find(b'RandomSeed')
    if marker < 0 or str(struct.unpack_from('<q', level, marker + 10)[0]) != metadata['world_seed']:
        raise ValueError('The saved BDS world seed does not match the configured seed')
    log = root / 'shard-0/instances/oaktest/logs/server.log'
    rows, done = [], 0
    with log.open(encoding='utf-8-sig', errors='strict') as stream:
        for line in stream:
            if 'NATIVESAT ERROR ' in line:
                raise ValueError('BDS collector reported an error')
            if 'NATIVESAT DONE ' in line:
                done += 1
            if 'NATIVESAT TREE ' in line:
                row = json.loads(line.split('NATIVESAT TREE ', 1)[1])
                row['world_seed'] = metadata['world_seed']
                rows.append(row)
    keys = [(tuple(r['variant']), r['seq']) for r in rows]
    if done != 1 or len(keys) != len(set(keys)) or set(keys) != {(v,i) for v in VARIANTS for i in range(18)}:
        raise ValueError('Incomplete or duplicate BDS capture')
    return rows


def cells(shape):
    result = {}
    for x,y,z,kind,axis in shape:
        if (x,y,z) in result:
            raise ValueError('Duplicate block coordinate')
        result[x,y,z] = kind, axis
    return result


def category(kind):
    if kind == 'l': return 'wood'
    if kind in 'rmdh': return 'roots'
    if kind in 'fabcoy': return 'leaves'
    return 'decoration'


def geometry(cell):
    if cell is None: return None
    kind, axis = cell
    return ('f' if kind in 'fabcoy' else kind, axis)


def compare(native, generated, origin):
    a, b = cells(native), cells(generated)
    if not a:
        raise ValueError('Empty BDS tree')
    positions = sorted(a.keys() | b.keys(), key=lambda p: (p[1],p[2],p[0]))
    totals, matches = Counter(), Counter()
    first = None
    for pos in positions:
        left, right = a.get(pos), b.get(pos)
        if geometry(left) != geometry(right) and first is None:
            first = {'position': [origin[i]+pos[i] for i in range(3)], 'bds': left, 'plugin': right}
        # Each category has its own union, including conflicting block kinds.
        ca = category(left[0]) if left else None
        cb = category(right[0]) if right else None
        for c in {ca, cb} - {None}:
            totals[c] += 1
            if ca == cb and geometry(left) == geometry(right): matches[c] += 1
    common = sum(geometry(a.get(p)) == geometry(b.get(p)) for p in positions)
    return {'jaccard': common / len(positions), 'first_difference': first,
            'categories': {k: matches[k]/v for k,v in sorted(totals.items())}}


def evaluate(rows):
    request = ''.join(json.dumps(r, separators=(',', ':'))+'\n' for r in rows)
    proc = subprocess.run(['php', 'tests/paired-feature-generator.php'], cwd=ROOT,
                          input=request, text=True, encoding='utf-8', capture_output=True, check=True)
    generated = list(map(json.loads, proc.stdout.splitlines()))
    if len(generated) != len(rows): raise ValueError('Incomplete plugin generation')
    results, groups = [], defaultdict(list)
    for row, plugin in zip(rows, generated):
        score = compare(decode(row['shape']), plugin['shape'], row['plot'])
        result = {k: row[k] for k in ('world_seed','variant','feature','plot','seq')}
        result.update(plugin_seed=plugin['seed'], **score)
        results.append(result)
        groups[tuple(row['variant'])].append(score)
    summary = {}
    for key, scores in sorted(groups.items()):
        categories = {c for s in scores for c in s['categories']}
        summary[f'{key[0]}:{key[1]}'] = {'samples': len(scores),
            'mean_jaccard': round(statistics.mean(s['jaccard'] for s in scores), 4),
            'exact': sum(s['first_difference'] is None for s in scores),
            'category_mean': {c: round(statistics.mean(s['categories'][c] for s in scores
                                                       if c in s['categories']), 4) for c in sorted(categories)}}
    return results, summary


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('root', type=Path, help='Stopped isolated BDS run from setup-paired-features.ps1')
    p.add_argument('output', type=Path, help='New output directory')
    args = p.parse_args()
    rows = read_capture(args.root)
    differences, summary = evaluate(rows)
    args.output.mkdir(parents=True, exist_ok=False)
    with gzip.open(args.output/'capture.jsonl.gz','wt',encoding='utf-8') as f:
        for row in rows: f.write(json.dumps(row, separators=(',', ':'))+'\n')
    with gzip.open(args.output/'diff.jsonl.gz','wt',encoding='utf-8') as f:
        for row in differences: f.write(json.dumps(row, separators=(',', ':'))+'\n')
    report = {'scope':'Isolated flat-world feature placement. Same world seed and origin; BDS RNG '
              'is not controlled. This is not a natural terrain/biome placement or RNG parity test. '
              'Jaccard compares block coordinates and axes without rotation; leaf colors are merged. '
              'The plugin uses its world-generation seedAt rule and generator before world placement.',
              'world_seed': rows[0]['world_seed'], 'results': summary}
    (args.output/'summary.json').write_text(json.dumps(report, indent=2)+'\n', encoding='utf-8')


if __name__ == '__main__': main()
