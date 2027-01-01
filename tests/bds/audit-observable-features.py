"""Compare observable BDS and plugin features without assuming shared RNG.

This is exploratory. The v5 capture has already been inspected during development.
"""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


def features(shape, width):
    if not shape:
        return None
    wood = {(x,y,z) for x,y,z,k,a in shape if k == 'l'}
    if not wood:
        return None
    stem = 0
    while all((x,stem,z) in wood for x in range(width) for z in range(width)):
        stem += 1
    counts = {kind: sum(k == kind for x,y,z,k,a in shape) for kind in 'lvrmdhsgp'}
    return dict(height=max(y for x,y,z in wood)+1, stem=stem, logs=len(wood),
                leaves=sum(k in 'fabcoy' for x,y,z,k,a in shape),
                horizontal_logs=sum(k == 'l' and a in ('x','z') for x,y,z,k,a in shape),
                has_vines=int(counts['v'] > 0), **{k:v for k,v in counts.items() if k != 'l'})


def summarize(rows):
    return {k: round(statistics.mean(r[k] for r in rows), 4) for k in rows[0]}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('output', type=Path)
    p.add_argument('--count', type=int, default=256)
    args = p.parse_args()
    if not 2 <= args.count <= 2048:
        p.error('count must be 2..2048')
    samples = defaultdict(list)
    with gzip.open(DATA/'sapling-holdout-v5.json.gz', 'rt', encoding='utf-8-sig') as f:
        for run in json.load(f)['runs']:
            for e in run['events']:
                if e.get('status') == 'tree':
                    species,width = e['variant']
                    row = features(list(decode(e['shape'])), width)
                    if row:
                        samples[species,width,e['mode']].append(row)
    results = {}
    for species,width in sorted({(s,w) for s,w,m in samples}):
        proc = subprocess.Popen(['php','tests/sapling-shapes.php',species,str(width),str(args.count),
                                 'observable-feature-audit-v1'], cwd=ROOT, stdout=subprocess.PIPE,
                                text=True, encoding='utf-8')
        generated = []
        for line in proc.stdout:
            row = features(json.loads(line)['shape'], width)
            if row:
                generated.append(row)
        if proc.wait() or not generated:
            raise RuntimeError(f'Failed to generate {species}:{width}')
        for (s,w,mode), refs in sorted(samples.items()):
            if (s,w) != (species,width):
                continue
            results[f'{s}:{w}:{mode}'] = {'bds_n':len(refs), 'plugin_n':len(generated),
                'bds_mean':summarize(refs), 'plugin_mean':summarize(generated)}
        print('Audited', species, width, flush=True)
    args.output.write_text(json.dumps({'scope':__doc__, 'results':results}, indent=2)+'\n', encoding='utf-8')


if __name__ == '__main__':
    main()
