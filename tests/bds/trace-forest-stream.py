"""Explore missing random draws between the first two natural forest candidates."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('components', type=Path)
    p.add_argument('blocks', type=Path, help='Original BDS reader JSONL, optionally gzipped')
    p.add_argument('output', type=Path)
    a = p.parse_args()
    opener = gzip.open if a.blocks.suffix == '.gz' else open
    raw = {}
    with opener(a.blocks, 'rt', encoding='utf8') as f:
        seed = json.loads(next(f))['world_seed']
        for line in f:
            for b in json.loads(line).get('blocks', []):
                name = b['name'].removeprefix('minecraft:')
                kind = name.removesuffix('_leaves') if name.endswith('_leaves') else name
                raw[b['x'], b['y'], b['z']] = kind
    groups = defaultdict(list)
    with gzip.open(a.components, 'rt', encoding='utf8') as f:
        for row in map(json.loads, f):
            x, y, z = row['plot']
            if row['world_seed'] != seed: raise ValueError('World seed mismatch')
            wood = sorted(f'{dx}:{dy}:{dz}' for dx, dy, dz, k, *_ in row['shape'] if k == 'l')
            local = {f'{dx}:{dy}:{dz}': raw[x+dx,y+dy,z+dz]
                     for dx in range(-7,8) for dz in range(-7,8) for dy in range(-3,41)
                     if (x+dx,y+dy,z+dz) in raw}
            groups[row['world_seed'], x//16, z//16, row['biome']].append(
                dict(x=x, y=y, z=z, species=row['variant'][0], wood=';'.join(wood), raw=local))
    req = [dict(world_seed=s, cx=x, cz=z, biome=b, anchors=anchors)
           for (s, x, z, b), anchors in sorted(groups.items())]
    proc = subprocess.run(['php', 'tests/bds/trace-forest-stream.php'], cwd=ROOT,
                          input=''.join(json.dumps(r)+'\n' for r in req), text=True,
                          encoding='utf8', capture_output=True, check=True)
    results = list(map(json.loads, proc.stdout.splitlines()))
    if len(results) != len(req): raise ValueError('Incomplete trace')
    counts = Counter()
    for r in results:
        if r is None: continue
        counts['first_position_species'] += 1
        counts['first_wood_match'] += r['first_wood_match']
        counts['has_next_wood_match'] += bool(r['next_matches'])
        counts['has_unique_next_wood_match'] += len(r['next_matches']) == 1
        if len(r['next_matches']) == 1:
            delta = r['next_matches'][0]['offset'] - r['after_shape']
            counts[f'unexplained_draws:{delta}'] += 1
    output = dict(scope='Exploratory search over 512 offsets. No inferred offsets are used by the plugin. '
                  'Mega jungle does not advance the trace stream after its shape. Anchors may be incomplete.',
                  chunks=len(req), counts=dict(counts), traces=[dict(world_seed=r['world_seed'],
                  chunk=[r['cx'],r['cz']], biome=r['biome'], trace=t) for r,t in zip(req,results) if t])
    a.output.write_text(json.dumps(output, indent=2)+'\n', encoding='utf8')
    print(json.dumps(output['counts'], sort_keys=True))


if __name__ == '__main__': main()
