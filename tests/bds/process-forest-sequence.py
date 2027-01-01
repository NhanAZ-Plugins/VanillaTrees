"""Evaluate a preregistered legacy sequence against a stopped BDS capture."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]


def digest(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for part in iter(lambda:f.read(1024*1024),b''): h.update(part)
    return h.hexdigest()


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--capture',type=Path,required=True); p.add_argument('--reader',type=Path,required=True)
    p.add_argument('--run',type=Path,required=True); p.add_argument('--prefix',required=True)
    a=p.parse_args(); run=a.run.resolve(); prefix=a.prefix
    def out(s): return run/(prefix+'-'+s)
    freeze=json.loads(out('freeze.json').read_text(encoding='utf8'))
    for name,expected in freeze['files'].items():
        if digest(ROOT/name)!=expected: raise ValueError('Frozen file changed: '+name)
    def execute(*args): subprocess.run([str(v) for v in args],cwd=ROOT,check=True)
    with tempfile.TemporaryDirectory(prefix='vt-sequence-process-') as tmp:
        blocks=Path(tmp)/'blocks.jsonl'
        with blocks.open('wb') as f:
            subprocess.run([str(a.reader.resolve()),'-world',str(a.capture.resolve()/'server/worlds/vanillatrees-holdout'),
                            '-targets',str(a.capture.resolve()/'targets.json'),'-data',str(ROOT/'tools/helix-engine/data'),
                            '-radius','1','-columns'],stdout=f,cwd=ROOT,check=True)
        with blocks.open(encoding='utf8') as f:
            if json.loads(next(f))['world_seed']!=freeze['world_seed']: raise ValueError('Wrong seed')
        with blocks.open('rb') as src,gzip.open(out('blocks.jsonl.gz'),'wb') as dst: shutil.copyfileobj(src,dst)
        execute('python','tests/bds/extract_legacy_forest.py',blocks,out('targets.json'),out('components.jsonl.gz'),
                '--seed',freeze['world_seed'],'--summary',out('extraction.json'))
        execute('python','tests/bds/evaluate-legacy-sequence.py',out('components.jsonl.gz'),blocks,out('sequence.json'))
    out('checksums.json').write_text(json.dumps({f.name:digest(f) for f in sorted(run.glob(prefix+'-*')) if f.is_file()},indent=2)+'\n',encoding='utf8')


if __name__=='__main__': main()
