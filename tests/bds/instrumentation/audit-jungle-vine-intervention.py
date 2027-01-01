"""Audit the same-seed BDS jungle-vine rule intervention."""
import argparse
from collections import Counter
import gzip
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
COMPARATOR = HERE / 'compare-native-neighbors-v2.php'


def load(path):
    with gzip.open(path, 'rt', encoding='utf-8') as f:
        return json.load(f)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('directory', type=Path)
    args = parser.parse_args()
    files = ['surface-default.json.gz', 'surface-no-jungle-vines.json.gz', 'final-default.json.gz']
    captures = [load(args.directory / name) for name in files]
    assert len({c['world_seed'] for c in captures}) == 1
    assert all(len(c['chunks']) == 64 for c in captures)
    result = {'seed': captures[0]['world_seed'], 'scope': 'BDS 1.26.71.1, controlled native features; same seed and positions.',
              'sha256': {name: hashlib.sha256((args.directory/name).read_bytes()).hexdigest() for name in files},
              'intervention': {}, 'plugin_comparison': {}}
    for species in ('poplar', 'mangrove'):
        changes = Counter()
        identical = 0
        for a, b in zip(captures[0]['chunks'], captures[1]['chunks']):
            assert (a['cx'], a['cz']) == (b['cx'], b['cz'])
            def cells(chunk):
                return {(x,y,z):(kind,state) for x,y,z,kind,state in chunk['trees'][species]}
            before, after = cells(a), cells(b)
            identical += before == after
            for pos in before.keys()-after.keys(): changes['removed_'+before[pos][0]] += 1
            for pos in after.keys()-before.keys(): changes['added_'+after[pos][0]] += 1
            for pos in before.keys() & after.keys():
                if before[pos] != after[pos]: changes['changed_'+before[pos][0]] += 1
        result['intervention'][species] = {'identical_chunks': identical, 'changes': dict(changes)}
    with tempfile.TemporaryDirectory(prefix='vt-vine-audit-') as tmp:
        for i, name in enumerate(files):
            report = Path(tmp) / (str(i)+'.json')
            subprocess.run(['php', str(COMPARATOR), str(args.directory/name), str(report), 'native'],
                           check=True, stdout=subprocess.DEVNULL)
            data = json.loads(report.read_text(encoding='utf-8'))['results']
            result['plugin_comparison'][name] = {species: data[species]['holdout'] for species in ('poplar','mangrove')}
    output = args.directory/'comparison.json'
    output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print(output)


if __name__ == '__main__':
    main()
