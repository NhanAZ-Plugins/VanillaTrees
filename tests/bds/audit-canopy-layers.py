"""Describe canopy layers relative to the highest log on captured trees."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


def layers(shape):
    if not shape:
        return None
    logs = [(x,y,z) for x,y,z,k,a in shape if k == 'l']
    if not logs:
        return None
    top = max(y for x,y,z in logs)
    counts = Counter(y-top for x,y,z,k,a in shape if k in 'fabcoy')
    return counts


def summarize(rows):
    offsets = sorted(set().union(*(r.keys() for r in rows)))
    return {str(i):round(statistics.mean(r[i] for r in rows), 3) for i in offsets}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('species'); p.add_argument('width', type=int); p.add_argument('output', type=Path)
    p.add_argument('--count', type=int, default=512)
    a = p.parse_args()
    if not 2 <= a.count <= 4096:
        p.error('count must be 2..4096')
    samples = defaultdict(list)
    with gzip.open(DATA/'sapling-holdout-v5.json.gz', 'rt', encoding='utf-8-sig') as f:
        for run in json.load(f)['runs']:
            for e in run['events']:
                if e.get('status') == 'tree' and e['variant'] == [a.species,a.width]:
                    row = layers(list(decode(e['shape'])))
                    if row is not None:
                        samples[e['mode']].append(row)
    if not samples:
        p.error('no BDS samples for variant')
    proc = subprocess.run(['php','tests/sapling-shapes.php',a.species,str(a.width),str(a.count),
                           'canopy-layer-audit-v1'], cwd=ROOT, capture_output=True, text=True,
                          encoding='utf-8', check=True)
    plugin = [layers(json.loads(line)['shape']) for line in proc.stdout.splitlines()]
    plugin = [r for r in plugin if r is not None]
    result = {'scope':'Exploratory v5 capture. Layers relative to highest log. Independent draws.',
              'variant':[a.species,a.width], 'plugin_n':len(plugin), 'plugin':summarize(plugin),
              'bds':{mode:{'n':len(rows),'layers':summarize(rows)} for mode,rows in samples.items()}}
    a.output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(result))


if __name__ == '__main__':
    main()
