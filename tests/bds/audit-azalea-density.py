"""Compare azalea foliage relative to the direction of its leaning trunk."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]


def density(shape):
    logs = [(x,y,z) for x,y,z,k,a in shape if k == 'l']
    if not logs:
        return None
    top = max(logs, key=lambda p: (p[1], p[0]*p[0]+p[2]*p[2]))
    tx, ty, tz = top
    if tx == tz == 0:
        return None
    # The trunk leans along a cardinal direction. Fold across that axis.
    dx, dz = (1 if tx > 0 else -1, 0) if tx else (0, 1 if tz > 0 else -1)
    key = (ty, abs(tx)+abs(tz), tuple(sorted((y, x*dx+z*dz) for x,y,z in logs)))
    leaves = Counter((y-ty, x*dx+z*dz-(tx*dx+tz*dz), abs(-x*dz+z*dx))
                     for x,y,z,k,a in shape if k in 'fabcoy')
    return key, leaves


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive', type=Path); p.add_argument('output', type=Path)
    p.add_argument('--count', type=int, default=1024)
    a = p.parse_args()
    if not 2 <= a.count <= 4096: p.error('count must be 2..4096')
    bds, plugin = defaultdict(list), defaultdict(list)
    with gzip.open(a.archive, 'rt', encoding='utf-8-sig') as f:
        for run in json.load(f)['runs']:
            for e in run['events']:
                if e.get('status') == 'tree' and e['variant'][0] in ('azalea','flowering_azalea'):
                    d = density(list(decode(e['shape'])))
                    if d: bds[d[0]].append(d[1])
    proc = subprocess.Popen(['php','tests/sapling-shapes.php','azalea','1',str(a.count),
                             'azalea-density-v1'], cwd=ROOT, stdout=subprocess.PIPE,
                            text=True, encoding='utf-8')
    for line in proc.stdout:
        d = density(json.loads(line)['shape'])
        if d: plugin[d[0]].append(d[1])
    if proc.wait(): raise RuntimeError('Plugin generation failed')
    result = {}
    for key, rows in sorted(bds.items()):
        if not plugin[key]: continue
        def average(samples):
            total = sum(samples, Counter())
            return {f'{y},{along},{across}': round(n/len(samples),4) for (y,along,across),n in total.items()}
        bv, pv = average(rows), average(plugin[key])
        differences = sorted(((abs(bv.get(k,0)-pv.get(k,0)),k,bv.get(k,0),pv.get(k,0))
                              for k in bv.keys() | pv.keys()), reverse=True)
        result[str(key)] = {'bds_n':len(rows),'plugin_n':len(plugin[key]),
                           'largest_differences':differences[:30], 'bds':bv,'plugin':pv}
    a.output.write_text(json.dumps({'scope':__doc__, 'groups':result}, indent=2)+'\n', encoding='utf-8')
    print('Saved',a.output,'groups',len(result))


if __name__ == '__main__': main()
