"""Extract inferred tree anchors from an offline bds-reader -columns export."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path

from natural_diff import extract

BIOMES = {192:('cherry_grove','cherry'), 193:('pale_garden','pale_oak'),
          191:('mangrove_swamp','mangrove')}


def run(blocks, targets, output, expected_seed):
    with blocks.open(encoding='utf-8') as f:
        seed = json.loads(next(f))
        if seed['world_seed'] != str(expected_seed): raise ValueError('Unexpected BDS seed')
        chunks = [json.loads(line) for line in f]
    missing = sum(bool(r.get('missing')) for r in chunks)
    if missing: raise ValueError(f'Incomplete BDS windows: {missing} missing chunks')
    columns = {(c['x'],c['z']):c['biome'] for r in chunks for c in r.get('columns', [])}
    centers = json.loads(targets.read_text(encoding='utf-8-sig'))
    rows = extract(iter([seed]+chunks), centers)
    selected, counts = [], Counter()
    for row in rows:
        x, _, z = row['plot']
        biome = BIOMES.get(columns.get((x,z)))
        if biome is None or row['variant'][0] != biome[1]:
            counts['excluded'] += 1
            continue
        row['biome'] = biome[0]
        selected.append(row)
        counts[biome[0]] += 1
    with gzip.open(output, 'wt', encoding='utf-8') as f:
        for row in selected: f.write(json.dumps(row, separators=(',',':'))+'\n')
    return {'world_seed':str(expected_seed), 'chunks':len(chunks), 'counts':dict(counts),
            'scope':'Inferred isolated components at selected chunk centers. Anchor and foliage assignment can be ambiguous.'}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('blocks', type=Path)
    p.add_argument('targets', type=Path)
    p.add_argument('output', type=Path)
    p.add_argument('--seed', type=int, required=True)
    p.add_argument('--summary', type=Path, required=True)
    args = p.parse_args()
    args.summary.write_text(json.dumps(run(args.blocks,args.targets,args.output,args.seed),indent=2)+'\n',
                            encoding='utf-8')
