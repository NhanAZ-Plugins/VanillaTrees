"""Run the terrain feature probe in a fresh, disposable copy of a Suite BDS server."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
import os
from pathlib import Path
import queue
import re
import shutil
import subprocess
import threading
import time

HERE = Path(__file__).resolve().parent


def collect(template, root, output, probe):
    if root.exists(): raise ValueError('The disposable server directory must be new')
    if not (template / 'bedrock_server.exe').is_file(): raise ValueError('Missing BDS executable')
    root.mkdir(parents=True)
    server = root / 'server'
    shutil.copytree(template, server, ignore=lambda p, names: ['worlds'] if Path(p) == template else [])
    props = server / 'server.properties'
    text = props.read_text(encoding='utf-8-sig')
    for key,value in {'level-name':'vt-terrain-probe','level-type':'FLAT','server-port':'32760',
                      'server-portv6':'32761','enable-lan-visibility':'false'}.items():
        text, n = re.subn(r'(?m)^'+re.escape(key)+r'=.*$', key+'='+value, text)
        if n != 1: raise ValueError('Missing or repeated property '+key)
    props.write_text(text, encoding='utf-8')
    pack = server / 'behavior_packs/VTProbe'
    (pack/'scripts').mkdir(parents=True)
    shutil.copyfile(HERE/'manifest.json', pack/'manifest.json')
    shutil.copyfile(probe, pack/'scripts/main.js')
    world = server/'worlds/vt-terrain-probe'; world.mkdir(parents=True)
    (world/'world_behavior_packs.json').write_text(
        '[{"pack_id":"c9f08790-0878-46f6-a44a-37e54d008c52","version":[1,0,0]}]', encoding='utf-8')
    flags = subprocess.CREATE_NO_WINDOW if os.name == 'nt' else 0
    proc = subprocess.Popen([str(server/'bedrock_server.exe')], cwd=server, stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True,
                            encoding='utf-8', errors='replace', bufsize=1, creationflags=flags)
    lines = queue.Queue()
    def read():
        for line in proc.stdout: lines.put(line)
    threading.Thread(target=read, daemon=True).start()
    samples, done = [], False
    deadline = time.monotonic()+900
    try:
        with (root/'console.log').open('w', encoding='utf-8') as log:
            while time.monotonic() < deadline and not done:
                try: line = lines.get(timeout=1)
                except queue.Empty:
                    if proc.poll() is not None: raise RuntimeError('BDS exited early')
                    continue
                log.write(line)
                if 'VTTERRAIN ERROR ' in line: raise RuntimeError(line)
                if 'VTTERRAIN SAMPLE ' in line:
                    samples.append(json.loads(line.split('VTTERRAIN SAMPLE ',1)[1]))
                if 'VTTERRAIN DONE ' in line:
                    done = True
                    count = json.loads(line.split('VTTERRAIN DONE ',1)[1])['count']
            if not done: raise TimeoutError('Probe did not finish')
            if count != len(samples) or count < 1: raise ValueError('Incomplete sample set')
    finally:
        if proc.poll() is None:
            try:
                proc.stdin.write('stop\n'); proc.stdin.flush(); proc.wait(timeout=30)
            except (OSError, subprocess.TimeoutExpired): proc.kill(); proc.wait()
    summarize(samples, output)


def summarize(samples, output):
    keys = [(r['feature'],r['case'],r['seq']) for r in samples]
    if not keys: raise ValueError('Empty sample set')
    if len(set(keys)) != len(keys): raise ValueError('Duplicate sample')
    groups = defaultdict(list)
    for r in samples: groups[r['feature'],r['case']].append(r)
    summary = {}
    def wood(row):
        return sum(n for name,n in row['counts'].items() if name.endswith(('_log','_stem')))
    for (feature,case), rows in sorted(groups.items()):
        summary.setdefault(feature,{})[case] = {
            'samples':len(rows), 'place_returned_true':sum(r['placed'] for r in rows),
            'with_log':sum(wood(r)>0 for r in rows),
            'log_counts':dict(sorted(Counter(wood(r) for r in rows).items())),
            'root_counts':dict(sorted(Counter(r['counts'].get('minecraft:mangrove_roots',0)+
                                               r['counts'].get('minecraft:muddy_mangrove_roots',0) for r in rows).items()))}
    output.parent.mkdir(parents=True, exist_ok=True)
    with gzip.open(output.with_suffix('.jsonl.gz'), 'wt', encoding='utf-8') as f:
        for row in samples: f.write(json.dumps(row,separators=(',',':'))+'\n')
    output.write_text(json.dumps({'scope':'BDS placeFeature on controlled terrain. RNG is not controlled. '
                                  'A log count indicates observable placement, not exact geometry.',
                                  'results':summary}, indent=2)+'\n', encoding='utf-8')


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--template',type=Path); p.add_argument('--root',type=Path)
    p.add_argument('--log',type=Path,help='Recover samples from a completed probe console log')
    p.add_argument('--probe',type=Path,default=HERE/'terrain-feature-probe.js')
    p.add_argument('--output',type=Path,required=True)
    args=p.parse_args()
    if args.log:
        with args.log.open(encoding='utf-8') as f:
            rows = [json.loads(line.split('VTTERRAIN SAMPLE ',1)[1]) for line in f if 'VTTERRAIN SAMPLE ' in line]
        summarize(rows,args.output.resolve())
    else:
        if not args.template or not args.root: p.error('--template and --root are required without --log')
        collect(args.template.resolve(),args.root.resolve(),args.output.resolve(),args.probe.resolve())
