"""Compare flat 2x2 tree features with the pinned Helix worker."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker', type=Path)
    p.add_argument('--count', type=int, default=32)
    p.add_argument('--base-y', type=int, default=0)
    args = p.parse_args()
    y0 = args.base_y
    cells = [{'x': x, 'y': y+y0, 'z': z, 'name': 'minecraft:grass_block' if y == -1 else 'minecraft:dirt'}
             for x in range(-10, 12) for z in range(-10, 12) for y in (-3, -2, -1)]
    cases = [(s, seed) for s in ('jungle', 'spruce', 'pine') for seed in range(args.count)]
    requests = [{'feature': 'mega_' + s + '_tree_feature', 'seed': seed, 'x': 0, 'y': y0, 'z': 0,
                 'cells': cells, 'minY': y0-3, 'maxY': y0+64} for s, seed in cases]

    def run(command, rows):
        result = subprocess.run(command, cwd=ROOT, input=''.join(json.dumps(r, separators=(',', ':'))+'\n' for r in rows),
                                capture_output=True, text=True, encoding='utf-8', check=True)
        return [json.loads(line) for line in result.stdout.splitlines()]

    helix = run([str(args.worker)], requests)
    ours = run(['php', 'tests/mega-feature-generate.php'],
               [{'species': 'spruce' if s == 'pine' else s, 'pine': s == 'pine', 'seed': n,
                 'base_y': y0} for s, n in cases])
    columns = run(['php', 'tests/mega-feature-generate.php'],
                  [{'seed': n, 'columns_only': True} for s, n in cases if s != 'jungle'])
    column_iter = iter(columns)
    if len(helix) != len(cases) or len(ours) != len(cases): raise ValueError('Incomplete output')
    errors = []
    for (species, seed), h, o in zip(cases, helix, ours):
        target = {}
        block_species = 'spruce' if species == 'pine' else species
        for c in h.get('blocks', []):
            name = c['name'].split(':')[-1]
            if name not in (block_species+'_log', block_species+'_leaves', 'vine'): continue
            kind = 'l' if name.endswith('_log') else 'v' if name == 'vine' else 'f'
            props = c.get('props', {})
            axis = props.get('pillar_axis', 'y') if kind == 'l' else str(int(props.get('vine_direction_bits', 0))) if kind == 'v' else '_'
            target[c['x'], c['y']-y0, c['z']] = kind, axis
        actual = {(x,y,z): (k,a) for x,y,z,k,a in o}
        if species != 'jungle':
            target_soil = {(c['x'],c['z']) for c in h['blocks'] if c['name'] == 'minecraft:podzol' and c['y'] == y0-1}
            actual_soil = {tuple(p) for p in next(column_iter)}
            if target_soil != actual_soil:
                errors.append({'species':species, 'seed':seed, 'soil_missing':len(target_soil-actual_soil),
                               'soil_extra':len(actual_soil-target_soil)})
        if target != actual:
            errors.append({'species':species, 'seed':seed, 'missing':len(target.keys()-actual.keys()),
                           'extra':len(actual.keys()-target.keys()),
                           'different':sum(target[k] != actual[k] for k in target.keys() & actual.keys())})
    print(json.dumps({'tested':len(cases), 'exact':len(cases)-len(errors), 'mismatches':errors[:8]}, indent=2))
    if errors: raise SystemExit(1)


if __name__ == '__main__': main()
