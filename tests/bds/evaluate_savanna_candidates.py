"""Evaluate the first Unastar-style savanna candidate against inferred BDS anchors."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
BIOMES = {'savanna': False, 'savanna_plateau': False,
          'savanna_mutated': True, 'savanna_plateau_mutated': True}


def evaluate(paths):
    rows = []
    for path in paths:
        with gzip.open(path, 'rt', encoding='utf-8') as f:
            rows.extend(r for line in f if (r := json.loads(line)).get('biome') in BIOMES
                        and r['variant'][0] in ('acacia', 'oak'))
    requests = [{'world_seed': r['world_seed'], 'chunk_x': r['plot'][0] // 16,
                 'chunk_z': r['plot'][2] // 16, 'mutated': BIOMES[r['biome']]} for r in rows]
    proc = subprocess.run(['php', 'tests/bds/savanna-first-candidate.php'], cwd=ROOT,
                          input=''.join(json.dumps(r)+'\n' for r in requests), capture_output=True,
                          text=True, encoding='utf-8', check=True)
    candidates = list(map(json.loads, proc.stdout.splitlines()))
    if len(candidates) != len(rows): raise ValueError('Incomplete candidate stream')
    totals, details = defaultdict(Counter), []
    for r, c in zip(rows, candidates):
        x, _, z = r['plot']
        hit = c['position'] == [x,z]
        species_hit = hit and c['species'] == r['variant'][0]
        group = totals[r['biome']]
        group.update(anchors=1, position_hits=int(hit), position_and_species_hits=int(species_hit))
        details.append({'seed':r['world_seed'], 'plot':r['plot'], 'biome':r['biome'],
                        'observed':r['variant'][0], 'candidate':c, 'position_hit':hit})
    return {'scope':'First candidate only. Anchors are inferred from BDS blocks. '
            'A mismatch can be a later attempt, a different rule, or an incorrect RNG hypothesis.',
            'summary':dict(totals), 'anchors':details}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('components', nargs='+', type=Path)
    p.add_argument('--output', type=Path)
    args = p.parse_args()
    result = evaluate(args.components)
    if args.output: args.output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(result['summary'], indent=2))
