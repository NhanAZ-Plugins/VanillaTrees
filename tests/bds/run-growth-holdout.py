"""Freeze the inputs and collect an independent BDS sapling holdout."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]


def digest(path):
    h=hashlib.sha256()
    with path.open('rb') as f:
        for block in iter(lambda:f.read(1024*1024),b''): h.update(block)
    return h.hexdigest()


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True)
    p.add_argument('--output',type=Path,required=True)
    p.add_argument('--seed',type=int,required=True)
    args=p.parse_args()
    out=args.output.resolve()
    out.mkdir(parents=True,exist_ok=True)
    manifest=out/'frozen.json'
    capture=out/'saplings.json.gz'
    if manifest.exists() or capture.exists():
        raise RuntimeError('Use a new output directory')
    files=sorted((ROOT/'src/VanillaTrees').glob('*.php'))
    files += [ROOT/'tests/bds'/name for name in ('probe-sapling-holdout-v13.js','native-capture.js',
              'run-bds-probe.py','compare-growth-distributions.py','shape_codec.py','gametest-level.dat')]
    files += [ROOT/'tests/sapling-shapes.php']
    def snapshot():
        return {str(f.relative_to(ROOT)):digest(f) for f in files}
    frozen={'seed':str(args.seed),'bds_sha256':digest(args.source/'bedrock_server.exe'),
            'files':snapshot(),'scope':'Actual BDS player bone meal and accelerated natural random ticks. '
                                    'Trees are independent and are not seed-paired with the plugin.'}
    manifest.write_text(json.dumps(frozen,indent=2)+'\n',encoding='utf-8')
    subprocess.run([sys.executable,'-B','tests/bds/run-bds-probe.py','--source',str(args.source),
                    '--output',str(capture),'--seed',str(args.seed),'--sapling-holdout-v13'],
                   cwd=ROOT,check=True)
    if snapshot()!=frozen['files'] or digest(args.source/'bedrock_server.exe')!=frozen['bds_sha256']:
        raise RuntimeError('Inputs changed during capture')
    subprocess.run([sys.executable,'-B','tests/bds/compare-growth-distributions.py',str(capture),
                    str(out/'distribution.json'),'--salt','independent-growth-v13','--permutations','999'],
                   cwd=ROOT,check=True)
    print('Frozen inputs verified; report:',out,flush=True)


if __name__=='__main__': main()
