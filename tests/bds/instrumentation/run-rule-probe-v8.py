"""Capture a custom feature rule's marker positions in fresh BDS chunks."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time

HERE = Path(__file__).resolve().parent
BDS = HERE.parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--seed', type=int, required=True)
    parser.add_argument('--port', type=int, default=49656)
    parser.add_argument('--negative', action='store_true', help='Capture negative chunk coordinates')
    parser.add_argument('--vanilla-rules', action='store_true', help='Override three vanilla rule identifiers')
    parser.add_argument('--native-trees', action='store_true', help='Capture native tree features on isolated soil')
    parser.add_argument('--isolated-native', action='store_true', help='Separate neighboring native trees by elevation')
    parser.add_argument('--native-pair', nargs=2, metavar=('FIRST','SECOND'), help='Capture two native feature specifications')
    parser.add_argument('--sapling-selectors', nargs=2, metavar=('FIRST','SECOND'), help='Capture two native selector features')
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    if not (args.source / 'bedrock_server.exe').is_file():
        parser.error('Source must contain bedrock_server.exe')
    root = Path(tempfile.mkdtemp(prefix='vt-rule-probe-'))
    server = root / 'server'
    shutil.copytree(args.source, server, ignore=shutil.ignore_patterns('worlds', '*.log', 'VtSeedProbe'))
    world = server / 'worlds' / 'world'
    world.mkdir(parents=True)
    level = bytearray((BDS / 'gametest-level.dat').read_bytes())
    for tag, size, value in [(b'\x03\x09\x00Generator', 4, 1), (b'\x04\x0a\x00RandomSeed', 8, args.seed)]:
        if level.count(tag) != 1:
            raise RuntimeError(f'Unexpected level tag {tag!r}')
        i = level.index(tag) + len(tag)
        level[i:i+size] = value.to_bytes(size, 'little', signed=True)
    (world / 'level.dat').write_bytes(level)
    packs = json.loads((args.source / 'worlds/world/world_behavior_packs.json').read_text(encoding='utf-8-sig'))
    packs = [p for p in packs if p.get('pack_id') != '4d7db20d-2d1e-481d-8e09-36d9af63a9c7']
    packs.append({'pack_id': '4d7db20d-2d1e-481d-8e09-36d9af63a9c7', 'version': [1, 0, 0]})
    (world / 'world_behavior_packs.json').write_text(json.dumps(packs), encoding='utf-8')
    if sum((args.negative,args.vanilla_rules,args.native_trees,args.isolated_native,bool(args.native_pair),bool(args.sapling_selectors))) > 1:
        parser.error('Choose only one probe mode')
    specs = None
    if args.sapling_selectors:
        from sapling_selector_pack import build_selectors
        specs = build_selectors(server / 'behavior_packs/VtSeedProbe', args.sapling_selectors)
    elif args.native_pair:
        from native_pair_pack_no_jungle_vines import build
        specs = build(server / 'behavior_packs/VtSeedProbe', args.native_pair)
    pack = 'native-tree-probe' if args.native_trees or args.isolated_native else 'vanilla-rule-probe' if args.vanilla_rules else 'rule-probe'
    if specs is None:
        shutil.copytree(HERE / pack, server / 'behavior_packs/VtSeedProbe')
    if args.isolated_native:
        for species, base, stride in [('azalea',159,25), ('cherry',259,15)]:
            path = server / f'behavior_packs/VtSeedProbe/feature_rules/{species}_rule.json'
            rule = json.loads(path.read_text(encoding='utf-8'))
            distribution = rule['minecraft:feature_rules']['distribution']
            distribution['coordinate_eval_order'] = 'xzy'
            parity = 'math.mod(math.floor(variable.worldx / 16), 2) * 2 + math.mod(math.floor(variable.worldz / 16), 2)'
            distribution['y'] = f'{base} + ({parity}) * {stride}'
            path.write_text(json.dumps(rule), encoding='utf-8')
    script = BDS / ('probe-native-pair-v4.js' if specs else 'probe-isolated-native-rules.js' if args.isolated_native else 'probe-native-tree-rules.js' if args.native_trees else 'probe-vanilla-rule-seeds.js' if args.vanilla_rules else
                    'probe-rule-seeds-negative.js' if args.negative else 'probe-rule-seeds.js')
    if specs:
        (server / 'behavior_packs/OakVerify/scripts/main.js').write_text(
            script.read_text(encoding='utf-8').replace('__VT_SPECS__',json.dumps(specs)),encoding='utf-8')
    else:
        shutil.copy2(script, server / 'behavior_packs/OakVerify/scripts/main.js')
    props = server / 'server.properties'
    content = props.read_text(encoding='utf-8-sig')
    settings = {'server-port': args.port, 'server-portv6': args.port+1, 'server-udp-ports': args.port,
                'enable-lan-visibility': 'false', 'allow-list': 'true', 'online-mode': 'true',
                'level-name': 'world', 'level-type': 'DEFAULT', 'level-seed': args.seed, 'max-threads': 4}
    for key, value in settings.items():
        pattern = r'(?m)^' + re.escape(key) + r'=.*$'
        line = f'{key}={value}'
        content = re.sub(pattern, line, content) if re.search(pattern, content) else content+'\n'+line+'\n'
    props.write_text(content, encoding='utf-8')
    (server / 'allowlist.json').write_text('[]', encoding='utf-8')
    log = root / 'console.log'
    print('Probe directory:', root, flush=True)
    with log.open('w', encoding='utf-8') as out:
        proc = subprocess.Popen([str(server / 'bedrock_server.exe')], cwd=server, stdin=subprocess.PIPE,
                                stdout=out, stderr=subprocess.STDOUT,
                                creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
        try:
            deadline = time.monotonic() + 900
            while proc.poll() is None and time.monotonic() < deadline:
                time.sleep(3)
                data = log.read_text(encoding='utf-8', errors='replace')
                if 'VTSEED DONE ' in data or 'VTSEED ERROR ' in data:
                    break
            else:
                raise RuntimeError('BDS exited or timed out: '+str(log))
        finally:
            if proc.poll() is None:
                try:
                    proc.stdin.write(b'stop\n'); proc.stdin.flush(); proc.wait(timeout=30)
                except (OSError, subprocess.TimeoutExpired):
                    proc.kill(); proc.wait()
    rows = []
    for line in log.read_text(encoding='utf-8', errors='replace').splitlines():
        match = re.search(r'VTSEED (CHUNK|ERROR|DONE) (\{.*\})', line)
        if match:
            rows.append((match[1], json.loads(match[2])))
    chunks = [data for event, data in rows if event == 'CHUNK']
    if not any(event == 'DONE' for event, _ in rows) or len(chunks) != 512:
        raise RuntimeError('Incomplete marker capture: '+str(log))
    result = {'world_seed': str(args.seed), 'script_sha256': hashlib.sha256(script.read_bytes()).hexdigest(),
              'chunks': chunks, 'scope': 'Custom rule markers in newly generated chunks, y=300'}
    if specs:
        result['specs'] = specs
        result['scope'] = 'Controlled native tree features, seeded by custom rules. Bounds are x/z ±13, y -8..40.'
        if args.sapling_selectors:
            result['scope'] = 'Controlled BDS selector features, seeded by custom rules. These are not actual sapling interactions.'
    args.output.parent.mkdir(parents=True, exist_ok=True)
    if args.output.suffix == '.gz':
        with gzip.open(args.output, 'wt', encoding='utf-8') as out:
            json.dump(result, out, separators=(',', ':'))
    else:
        args.output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print('Saved', args.output, 'chunks', len(chunks), flush=True)


if __name__ == '__main__':
    main()
