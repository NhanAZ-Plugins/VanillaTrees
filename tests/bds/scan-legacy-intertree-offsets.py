"""Explore missing inter-tree draws on the already inspected v7 forest capture."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--max-offset', type=int, default=200)
    args = parser.parse_args()
    if not 0 <= args.max_offset <= 1000:
        parser.error('max-offset must be in 0..1000')
    targets = json.loads((DATA / 'forest-sequence-v7-targets.json').read_text(encoding='utf-8-sig'))
    centers = {(t['x']//16, t['z']//16): t for t in targets}
    chunks = {}
    with gzip.open(DATA / 'forest-sequence-v7-blocks.jsonl.gz', 'rt', encoding='utf-8') as f:
        seed = json.loads(next(f))['world_seed']
        for row in map(json.loads, f):
            chunks[row['chunk_x'], row['chunk_z']] = row
    requests = []
    for (cx, cz), target in centers.items():
        heights, blocks = {}, {}
        for dx in (-1, 0, 1):
            for dz in (-1, 0, 1):
                chunk = chunks.get((cx+dx, cz+dz), {})
                for col in chunk.get('columns', []):
                    heights[f"{col['x']}:{col['z']}"] = col['y'] + 1
                for b in chunk.get('blocks', []):
                    name = b['name'].removeprefix('minecraft:')
                    if name.endswith(('_log', '_wood', '_leaves')):
                        blocks[f"{b['x']}:{b['y']}:{b['z']}"] = [name, b.get('props', {}).get('pillar_axis', 'y')]
        requests.append(dict(seed=seed, cx=cx, cz=cz, biome=target['biome'], heights=heights,
                             blocks=blocks, max_offset=args.max_offset))
    proc = subprocess.run(['php', 'tests/bds/scan-legacy-intertree-offsets.php'], cwd=ROOT,
                          input=''.join(json.dumps(q, separators=(',', ':'))+'\n' for q in requests),
                          capture_output=True, text=True, encoding='utf-8', check=True)
    rows = list(map(json.loads, proc.stdout.splitlines()))
    if len(rows) != len(requests):
        raise RuntimeError('Incomplete scan')
    counts = {}
    details = []
    for q, row in zip(requests, rows):
        c = counts.setdefault(q['biome'], Counter())
        c['centers'] += 1
        if row['valid_first']:
            c['first_matches'] += 1
            if any(h['offset'] == 0 for h in row['hits']):
                c['zero_offset_matches'] += 1
            for h in row['hits']:
                c['offset_'+str(h['offset'])] += 1
        details.append(dict(chunk=[q['cx'], q['cz']], biome=q['biome'], **row))
    report = dict(world_seed=seed, max_offset=args.max_offset,
                  scope='Post-hoc offset search after a matching first tree, using open-ground generation. '
                        'Matches require wood and all but two expected leaves; extra blocks and vines are ignored. '
                        'Offsets can match by chance, and this search is not independent validation.',
                  counts={k: dict(v) for k, v in counts.items()}, details=details)
    args.output.write_text(json.dumps(report, indent=2)+'\n', encoding='utf-8')
    for biome, values in sorted(counts.items()):
        common = [(k, v) for k, v in values.most_common() if k.startswith('offset_')][:8]
        print(biome, 'first', values['first_matches'], 'zero', values['zero_offset_matches'], 'offsets', common)


if __name__ == '__main__':
    main()
