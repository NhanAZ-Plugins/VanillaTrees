"""Snapshot the procedural generator and evaluation scripts before a BDS holdout."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', type=Path)
    parser.add_argument('--seed', required=True)
    parser.add_argument('--axes', default='376,414,452,490')
    parser.add_argument('--capture-script', default='probe-sapling-holdout.js')
    args = parser.parse_args()
    paths = list((ROOT/'src').rglob('*.php'))
    paths += [ROOT/'tests/sapling-shapes.php', ROOT/'resources/tables/helix-sine-table.bin']
    paths += list((ROOT/'tests/bds').glob('*.py'))
    axes = [int(x) for x in args.axes.split(',')]
    if len(axes) != 4 or len(set(axes)) != 4:
        parser.error('Four distinct plot axes are required')
    if Path(args.capture_script).name != args.capture_script:
        parser.error('Capture script must be a file name')
    paths += [ROOT/'tests/bds'/args.capture_script, ROOT/'tests/bds/native-capture.js']
    snapshot = Path(tempfile.mkdtemp(prefix='vt-frozen-'))
    files = {}
    for path in sorted(paths):
        relative = path.relative_to(ROOT)
        dest = snapshot/relative
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, dest)
        files[relative.as_posix()] = digest(path)
    manifest = {'scope': 'Procedural source and evaluation scripts frozen before BDS capture',
        'world_seed': args.seed, 'plot_axes': axes, 'rounds': 32, 'capture_script': args.capture_script,
        'snapshot_directory': str(snapshot), 'files_sha256': files,
        'phar_sha256': digest(ROOT/'build/VanillaTrees.phar')}
    args.manifest.parent.mkdir(parents=True, exist_ok=True)
    args.manifest.write_text(json.dumps(manifest, indent=2)+'\n', encoding='utf8')
    print('Snapshot:', snapshot)


if __name__ == '__main__':
    main()
