"""Freeze or verify the source and test protocol for an independent BDS feature study."""
import argparse
import hashlib
import json
from pathlib import Path

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def inputs():
    paths=list((ROOT/'src').rglob('*.php'))
    paths += [HERE/n for n in ('native_pair_pack.py','native-feature-specs.json',
              'compare-native-neighbors.php','compare-native-neighbors-v2.php','run-rule-probe.py','run-native-series.py',
              'freeze-native-study.py','sapling_selector_pack.py','compare-sapling-selectors.php','run-selector-series.py')]
    paths += [ROOT/'tests/bds'/n for n in ('probe-native-pair.js','gametest-level.dat')]
    paths += list((HERE/'native-tree-probe').rglob('*'))
    return {str(p.relative_to(ROOT)).replace('\\','/'):digest(p) for p in sorted(set(paths)) if p.is_file()}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('manifest',type=Path)
    p.add_argument('--seed-base',type=int)
    p.add_argument('--server',type=Path)
    p.add_argument('--scope',choices=('native','selectors'),default='native')
    p.add_argument('--verify',action='store_true')
    a=p.parse_args()
    if a.verify:
        frozen=json.loads(a.manifest.read_text(encoding='utf-8'))
        if frozen['files']!=inputs(): raise SystemExit('Source or protocol changed after freezing')
        if a.server and frozen['server_sha256']!=digest(a.server/'bedrock_server.exe'):
            raise SystemExit('BDS executable changed after freezing')
        print('Frozen inputs verified')
        return
    if a.seed_base is None or not a.server: p.error('Creating a manifest requires --seed-base and --server')
    if a.manifest.exists(): raise SystemExit('Refusing to overwrite a frozen manifest')
    scope=('Controlled BDS native selector features, not actual sapling interactions or worldgen parity.'
           if a.scope=='selectors' else 'Controlled native feature placements, not natural sapling growth or worldgen parity.')
    data={'seed_base':str(a.seed_base),'server_sha256':digest(a.server/'bedrock_server.exe'),
          'offsets':{'standard':4,'mangrove':1083},'files':inputs(),
          'scope':scope,
          'scoring':'Mean per-chunk Jaccard, fixed seeds, eight predicted neighboring features; missing trees reported.'}
    a.manifest.parent.mkdir(parents=True,exist_ok=True)
    a.manifest.write_text(json.dumps(data,indent=2)+'\n',encoding='utf-8')
    print('Frozen',len(data['files']),'files')


if __name__=='__main__': main()
