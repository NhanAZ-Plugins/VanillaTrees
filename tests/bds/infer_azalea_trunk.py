"""Check which acacia-trunk parameters explain observed azalea wood."""
import argparse
from collections import Counter, defaultdict
import gzip
import itertools
import json
from pathlib import Path

from shape_codec import decode


def canonical(points):
    # Rotate around the sapling; preserve height and the direction of the bend.
    return min(tuple(sorted((u, y, v) for x, y, z in points
                            for u,v in [transform(x,z,turn)])) for turn in range(4))


def transform(x, z, turn):
    for _ in range(turn): x,z = -z,x
    return x,z


def trunk(height, lean_height, steps, extra):
    x = 0
    points = set()
    for k in range(height + extra):
        if k >= height - lean_height and steps > 0:
            x += 1
            steps -= 1
        points.add((x, min(k, height-1), 0))
    return canonical(points)


def configurations():
    result = defaultdict(list)
    for params in itertools.product((4,5), (2,3), (3,4), (1,2)):
        result[trunk(*params)].append(params)
    return result


def observed(paths):
    for path in paths:
        with gzip.open(path, 'rt', encoding='utf-8') as stream:
            for line in stream:
                row = json.loads(line)
                row = row.get('data', row)
                if row['variant'][0] not in ('azalea','flowering_azalea'): continue
                yield canonical([(x,y,z) for x,y,z,kind,axis in decode(row['shape']) if kind == 'l'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('captures', nargs='+', type=Path)
    args = parser.parse_args()
    possible = configurations()
    counts = Counter(observed(args.captures))
    for shape, count in counts.most_common():
        print(json.dumps({'count':count, 'parameters':possible.get(shape, []), 'wood':shape}))
    print(f'Matched {sum(n for shape,n in counts.items() if shape in possible)}/{sum(counts.values())} trees')


if __name__ == '__main__': main()
