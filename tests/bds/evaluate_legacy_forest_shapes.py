"""Compare fixed first forest candidates with isolated inferred BDS trees."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from evaluate_legacy_forest import BIOMES, SPECIES
from paired_diff import ROOT, compare


def evaluate(path):
    with gzip.open(path, 'rt', encoding='utf-8') as f:
        rows = [r for r in map(json.loads, f) if r.get('biome') in BIOMES]
    keys = sorted({(r['world_seed'], r['plot'][0]//16, r['plot'][2]//16, r['biome']) for r in rows})
    requests = [dict(world_seed=s,cx=x,cz=z,biome=b) for s,x,z,b in keys]
    p = subprocess.run(['php','tests/bds/legacy-forest-shapes.php'], cwd=ROOT,
                       input=''.join(json.dumps(r)+'\n' for r in requests), capture_output=True,
                       text=True, encoding='utf-8', check=True)
    predictions = list(map(json.loads, p.stdout.splitlines()))
    if len(predictions) != len(keys): raise ValueError('Incomplete predictions')
    by_key = dict(zip(keys,predictions)); counts = Counter(); scores = []; details = []
    for key in keys:
        pred = by_key[key]
        matching = [r for r in rows if (r['world_seed'],r['plot'][0]//16,r['plot'][2]//16,r['biome']) == key
                    and pred and r['plot'][::2] == pred['position']
                    and r['variant'][0] == SPECIES.get(pred['species'],pred['species'])]
        counts['chunks_with_anchors'] += 1
        if not matching: continue
        counts['first_species_position_hits'] += 1
        if 'shape' not in pred: continue
        row = matching[0]
        score = compare([c for c in row['shape'] if c[3] in ('l','f')],
                        [c for c in pred['shape'] if c[3] in ('l','f')], row['plot'])
        scores.append(score)
        details.append(dict(world_seed=key[0], biome=key[3], plot=row['plot'], feature=pred['species'], **score))
    return {'scope':'First candidate in chunks with inferred anchors. Only standing supported features are scored. '
            'Wood and foliage are compared without rotation; decorations and later attempts are excluded.',
            'counts':dict(counts), 'shape_samples':len(scores),
            'mean_jaccard':round(statistics.mean(s['jaccard'] for s in scores),4) if scores else None,
            'exact':sum(s['first_difference'] is None for s in scores), 'results':details}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path); p.add_argument('output',type=Path)
    a=p.parse_args(); a.output.write_text(json.dumps(evaluate(a.components),indent=2)+'\n',encoding='utf-8')
