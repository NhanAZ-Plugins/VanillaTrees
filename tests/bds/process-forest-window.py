"""Process a stopped BDS forest capture using the frozen evaluation scripts."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as f:
        for block in iter(lambda: f.read(1024*1024), b''): h.update(block)
    return h.hexdigest()


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--capture', type=Path, required=True)
    p.add_argument('--reader', type=Path, required=True)
    p.add_argument('--run', type=Path, required=True)
    p.add_argument('--prefix', required=True)
    a = p.parse_args()
    run = a.run.resolve()
    freeze = json.loads((run/(a.prefix+'-freeze.json')).read_text(encoding='utf8'))
    for name, expected in freeze['files'].items():
        if digest(ROOT/name) != expected: raise ValueError('Frozen file changed: '+name)
    prereg = json.loads((run/(a.prefix.replace('forest-holdout-', 'forest-stream-')+'-preregister.json')).read_text(encoding='utf8'))
    for name, expected in prereg['files'].items():
        if digest(ROOT/name) != expected: raise ValueError('Registered file changed: '+name)
    def out(suffix): return run/(a.prefix+'-'+suffix)
    def execute(*args): subprocess.run([str(x) for x in args], cwd=ROOT, check=True)
    with tempfile.TemporaryDirectory(prefix='vt-forest-process-') as tmp:
        blocks = Path(tmp)/'blocks.jsonl'
        with blocks.open('wb') as f:
            subprocess.run([str(a.reader.resolve()), '-world', str(a.capture.resolve()/'server/worlds/vanillatrees-holdout'),
                            '-targets', str(a.capture.resolve()/'targets.json'), '-data', str(ROOT/'tools/helix-engine/data'),
                            '-radius', '1', '-columns'], stdout=f, cwd=ROOT, check=True)
        with blocks.open(encoding='utf8') as f:
            if json.loads(next(f))['world_seed'] != freeze['world_seed']: raise ValueError('Wrong BDS seed')
        with blocks.open('rb') as src, gzip.open(out('blocks.jsonl.gz'), 'wb', compresslevel=6) as dst:
            shutil.copyfileobj(src, dst)
        execute('python', 'tests/bds/extract_legacy_forest.py', blocks, run/(a.prefix+'-targets.json'),
                out('components.jsonl.gz'), '--seed', freeze['world_seed'], '--summary', out('extraction.json'))
        execute('python', 'tests/bds/evaluate_legacy_forest_shapes.py', out('components.jsonl.gz'), out('shapes.json'))
        execute('python', 'tests/bds/audit-first-canopy.py', out('components.jsonl.gz'), out('canopy-audit.json'), '--blocks', blocks)
        execute('python', 'tests/bds/trace-forest-stream.py', out('components.jsonl.gz'), blocks, out('stream-trace.json'))
        execute('python', 'tests/bds/evaluate-stream-offsets.py', out('stream-trace.json'), out('stream-offsets.json'))
    files = sorted(run.glob(a.prefix+'-*'))
    out('checksums.json').write_text(json.dumps({f.name:digest(f) for f in files if f.is_file()},indent=2)+'\n',encoding='utf8')


if __name__ == '__main__': main()
