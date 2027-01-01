"""Check candidate tree positions against independently extracted BDS tree anchors."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
RULES = {
    'cherry': ['minecraft:cherry_grove_after_surface_cherry_tree_feature_rules'],
    'mangrove': ['minecraft:mangrove_swamp_mangrove_tree_feature',
                 'minecraft:mangrove_swamp_mangrove_tree_with_beenest_feature',
                 'minecraft:mangrove_swamp_tall_mangrove_tree_with_beenest_feature'],
    'pale_oak': ['minecraft:pale_garden_pale_oak_tree_feature_rules'],
}


def evaluate(path):
    with gzip.open(path, 'rt', encoding='utf-8') as stream:
        rows = [json.loads(line) for line in stream]
    rows = [r for r in rows if r['variant'][0] in RULES]
    requests = [{'rule': rule, 'world_seed': r['world_seed'],
                 'chunk_x': r['plot'][0] // 16, 'chunk_z': r['plot'][2] // 16}
                for r in rows for rule in RULES[r['variant'][0]]]
    data = ''.join(json.dumps(r) + '\n' for r in requests)
    proc = subprocess.run(['php', 'tests/tree-scatter-positions.php'], cwd=ROOT,
                          input=data, capture_output=True, text=True, encoding='utf-8', check=True)
    positions = [json.loads(line) for line in proc.stdout.splitlines()]
    if len(positions) != len(requests):
        raise ValueError('Incomplete scatter output')
    results, groups = [], defaultdict(list)
    cursor = 0
    for row in rows:
        species = row['variant'][0]
        x, y, z = row['plot']
        matches = {}
        for rule in RULES[species]:
            candidates = positions[cursor]
            cursor += 1
            indices = [i for i, p in enumerate(candidates) if p == [x, z]]
            if indices: matches[rule] = indices
        result = {'species': species, 'world_seed': row['world_seed'],
                  'anchor': [x, y, z], 'candidate_rules': matches}
        results.append(result)
        groups[species].append(bool(matches))
    summary = {s: {'anchors': len(v), 'candidate_hits': sum(v)} for s, v in sorted(groups.items())}
    return {'scope': 'Inferred BDS anchors only. A candidate hit is not a successful placement. '
            'Extra candidates can fail clearance, biome or other checks. Mangrove anchors can be ambiguous. '
            'The mangrove result includes two additional beenest rules, so chance matches are more likely.',
            'summary': summary, 'anchors': results}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('components', type=Path)
    p.add_argument('output', type=Path)
    args = p.parse_args()
    args.output.write_text(json.dumps(evaluate(args.components), indent=2) + '\n', encoding='utf-8')
