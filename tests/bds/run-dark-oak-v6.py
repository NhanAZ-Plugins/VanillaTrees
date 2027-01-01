"""Run a disposable BDS instance for the preregistered dark-oak test.

Usage: python tests/bds/run-dark-oak-v6.py SERVER_TEMPLATE NEW_DIRECTORY OUTPUT_DIR
The template must be a stopped BDS server containing the OakVerify GameTest pack.
No existing world is copied or modified.
"""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import re
import shutil
import struct
import subprocess
import threading
import time

ROOT = Path(__file__).resolve().parents[2]
SEED = -583926410782653901
FILES = ('src/VanillaTrees/Growth/SaplingFeatureSelector.php', 'src/VanillaTrees/Generation/Feature/RoofedFeatureGenerator.php',
         'src/VanillaTrees/Generation/Support/FeatureRandom.php', 'tests/bds/native-capture.js',
         'tests/bds/probe-dark-oak-v6.js', 'tests/bds/run-dark-oak-v6.py',
         'tests/bds/evaluate-dark-oak-v6.py', 'tests/bds/gametest-level.dat')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('template', type=Path)
    parser.add_argument('directory', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    template, directory, output = (p.resolve() for p in (args.template, args.directory, args.output))
    if directory.exists():
        raise SystemExit('The disposable directory must not exist')
    output.mkdir(parents=True, exist_ok=True)
    freeze = {'seed': str(SEED), 'rounds_per_mode': 32, 'plots_per_round': 8,
              'hypotheses': {'baseline_vines': '1/12', 'candidate_vines': '1/6'},
              'endpoint': 'Fraction of successfully captured trees with at least one vine; report per mode and pooled. '
                          'Compare fixed binomial hypotheses by log likelihood. No tuning on this capture.',
              'files_sha256': {name: hashlib.sha256((ROOT / name).read_bytes()).hexdigest() for name in FILES}}
    (output / 'dark-oak-v6-freeze.json').write_text(json.dumps(freeze, indent=2) + '\n', encoding='utf-8')
    shutil.copytree(template, directory, ignore=shutil.ignore_patterns('worlds', '*.log', 'logs'))
    world = directory / 'worlds' / 'world'
    world.mkdir(parents=True)
    level = bytearray((ROOT / 'tests/bds/gametest-level.dat').read_bytes())
    marker = b'\x04\x0a\x00RandomSeed'  # TAG_Long, little-endian name length
    index = level.find(marker)
    if index < 0 or level.find(marker, index + 1) >= 0:
        raise RuntimeError('Expected one RandomSeed tag in level.dat')
    struct.pack_into('<q', level, index + len(marker), SEED)
    (world / 'level.dat').write_bytes(level)
    (world / 'world_behavior_packs.json').write_text(
        '[{"pack_id":"c9f08790-0878-46f6-a44a-37e54d008c52","version":[1,0,0]}]', encoding='utf-8')
    scripts = directory / 'behavior_packs' / 'OakVerify' / 'scripts'
    shutil.copy2(ROOT / 'tests/bds/native-capture.js', scripts / 'native-capture.js')
    shutil.copy2(ROOT / 'tests/bds/probe-dark-oak-v6.js', scripts / 'main.js')
    properties = directory / 'server.properties'
    text = properties.read_text(encoding='utf-8-sig')
    for key, value in {'level-name': 'world', 'level-seed': str(SEED), 'server-port': '49640',
                       'server-portv6': '49641', 'server-udp-ports': '49640',
                       'enable-lan-visibility': 'false', 'transport': 'raknet',
                       'online-mode': 'true', 'allow-list': 'true'}.items():
        text, n = re.subn(rf'(?m)^{re.escape(key)}=.*$', f'{key}={value}', text)
        if not n:
            text += f'\n{key}={value}\n'
    properties.write_text(text, encoding='utf-8')
    log_path = directory / 'capture.log'
    state = {'done': False, 'error': False, 'trees': 0}
    proc = subprocess.Popen([str(directory / 'bedrock_server.exe')], cwd=directory,
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                            text=True, encoding='utf-8', errors='replace', bufsize=1)

    def read_output():
        with log_path.open('w', encoding='utf-8') as log:
            for line in proc.stdout:
                log.write(line)
                if 'VTDARK TREE ' in line:
                    state['trees'] += 1
                    if state['trees'] % 64 == 0:
                        print('Captured', state['trees'], 'attempts', flush=True)
                if 'VTDARK DONE ' in line:
                    state['done'] = True
                if 'VTDARK ERROR ' in line:
                    state['error'] = True

    reader = threading.Thread(target=read_output, daemon=True)
    reader.start()
    deadline = time.monotonic() + 7200
    try:
        while proc.poll() is None and not state['done'] and not state['error'] and time.monotonic() < deadline:
            time.sleep(2)
    finally:
        if proc.poll() is None:
            try:
                proc.stdin.write('stop\n')
                proc.stdin.flush()
                proc.wait(timeout=45)
            except (OSError, subprocess.TimeoutExpired):
                proc.kill()
                proc.wait()
        reader.join(timeout=10)
    if not state['done'] or state['error']:
        raise SystemExit(f'Capture incomplete: {state}; inspect {log_path}')
    events = []
    for line in log_path.read_text(encoding='utf-8').splitlines():
        if 'VTDARK TREE ' in line:
            events.append(json.loads(line.split('VTDARK TREE ', 1)[1]))
    if len(events) != 512:
        raise RuntimeError(f'Expected 512 attempts, got {len(events)}')
    with gzip.open(output / 'dark-oak-v6-capture.jsonl.gz', 'wt', encoding='utf-8') as f:
        for event in events:
            f.write(json.dumps(event, separators=(',', ':')) + '\n')
    print('Capture complete:', len(events), flush=True)


if __name__ == '__main__':
    main()
