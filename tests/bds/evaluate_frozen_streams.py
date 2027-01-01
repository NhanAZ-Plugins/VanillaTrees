"""Re-evaluate saved BDS captures without fitting a shape to each target."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path

from natural_diff import measure
from paired_diff import evaluate


def read(path):
    with gzip.open(path, 'rt', encoding='utf-8') as f:
        return list(map(json.loads, f))


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def run(root):
    flat = root / 'flat-capture.jsonl.gz'
    rows = read(flat)
    _, summary = evaluate(rows)
    result = {'flat': {'sha256':digest(flat), 'samples':len(rows), 'results':summary}, 'natural':{}}
    for path in sorted(root.glob('natural-*.jsonl.gz')):
        rows = read(path)
        _, summary = measure(rows)
        result['natural'][path.name] = {'sha256':digest(path), 'samples':len(rows),
            'world_seeds':sorted({r['world_seed'] for r in rows}), 'results':summary}
    return result


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('directory', type=Path)
    p.add_argument('--output', type=Path, required=True)
    args = p.parse_args()
    args.output.write_text(json.dumps(run(args.directory), indent=2)+'\n', encoding='utf-8')
