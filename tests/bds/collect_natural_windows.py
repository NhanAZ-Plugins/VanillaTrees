"""Collect isolated BDS chunk windows in a new, private server copy."""
import argparse
import json
from pathlib import Path
import queue
import re
import shutil
import subprocess
import threading
import time


def collect(template, output, seed, targets, port):
    if output.exists(): raise ValueError('Output must be a new directory')
    if not (template / 'bedrock_server.exe').is_file(): raise ValueError('Missing BDS executable')
    output.mkdir(parents=True)
    server = output / 'server'
    shutil.copytree(template, server, ignore=lambda p, names: ['worlds'] if Path(p) == template else [])
    props = server / 'server.properties'
    text = props.read_text(encoding='utf-8-sig')
    settings = {'level-name':'vanillatrees-holdout', 'level-seed':str(seed), 'level-type':'DEFAULT',
                'server-port':str(port), 'server-portv6':str(port+1), 'enable-lan-visibility':'false'}
    for key, value in settings.items():
        pattern = r'(?m)^' + re.escape(key) + r'=.*$'
        if not re.search(pattern, text): raise ValueError('Missing property ' + key)
        text = re.sub(pattern, key+'='+value, text)
    props.write_text(text, encoding='utf-8')
    (output/'targets.json').write_text(json.dumps(targets, indent=2)+'\n', encoding='utf-8')
    proc = subprocess.Popen([str(server/'bedrock_server.exe')], cwd=server, stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True,
                            encoding='utf-8', errors='replace', bufsize=1)
    messages = queue.Queue()
    def read_output():
        for line in proc.stdout: messages.put(line)
    threading.Thread(target=read_output, daemon=True).start()
    with (output/'console.log').open('w', encoding='utf-8') as log:
        def wait(seconds, needle=None, count=1):
            deadline = time.monotonic() + seconds
            seen = 0
            while time.monotonic() < deadline:
                try: line = messages.get(timeout=min(.25, max(.01, deadline-time.monotonic())))
                except queue.Empty: continue
                log.write(line)
                if needle and needle in line:
                    seen += 1
                    if seen >= count:
                        log.flush()
                        return
                if proc.poll() is not None: raise RuntimeError('BDS exited early')
            log.flush()
            if needle: raise TimeoutError('BDS did not report '+needle+f' ({seen}/{count})')
        def send(command):
            proc.stdin.write(command+'\n')
            proc.stdin.flush()
        try:
            wait(45, 'Server started.')
            for i in range(0, len(targets), 6):
                centers = [((t['x']//16)*16, (t['z']//16)*16) for t in targets[i:i+6]]
                for j,(x,z) in enumerate(centers):
                    send(f'tickingarea add {x-16} 64 {z-16} {x+31} 64 {z+31} tree{j} true')
                wait(6)
                markers = [(x+dx+8,z+dz+8) for x,z in centers for dx in (-16,0,16) for dz in (-16,0,16)]
                # Preloading can lag behind the ticking-area command. Retry only the
                # commands BDS rejected, preserving the complete window.
                def mark(points, block):
                    pending = points
                    for attempt in range(4):
                        for x,z in pending: send(f'setblock {x} 319 {z} minecraft:{block}')
                        deadline = time.monotonic() + 45
                        answers = []
                        while len(answers) < len(pending) and time.monotonic() < deadline:
                            try: line = messages.get(timeout=.25)
                            except queue.Empty:
                                if proc.poll() is not None: raise RuntimeError('BDS exited early')
                                continue
                            log.write(line)
                            if 'Block placed' in line: answers.append(True)
                            elif 'Cannot place block outside of the world' in line: answers.append(False)
                        if len(answers) != len(pending): raise TimeoutError('Missing setblock responses')
                        pending = [point for point,ok in zip(pending,answers) if not ok]
                        if not pending: return
                        wait(4)
                    raise RuntimeError(f'BDS could not load {len(pending)} markers')
                mark(markers, 'glass')
                mark(markers, 'air')
                send('save hold'); wait(2)
                send('save resume'); wait(2)
                send('tickingarea remove_all'); wait(1)
        finally:
            if proc.poll() is None:
                send('stop')
                try: proc.wait(timeout=25)
                except subprocess.TimeoutExpired:
                    proc.kill()
                    proc.wait()
            while not messages.empty(): log.write(messages.get_nowait())


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--template', type=Path, required=True, help='Suite-installed BDS server directory')
    p.add_argument('--output', type=Path, required=True, help='New directory')
    p.add_argument('--seed', type=int, required=True)
    p.add_argument('--targets', type=Path, required=True, help='JSON array of X/Z centers')
    p.add_argument('--port', type=int, default=32764)
    args = p.parse_args()
    targets = json.loads(args.targets.read_text(encoding='utf-8-sig'))
    collect(args.template.resolve(), args.output.resolve(), args.seed, targets, args.port)
