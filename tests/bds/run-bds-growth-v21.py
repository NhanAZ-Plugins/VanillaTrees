"""Run a controlled bee-nest or sapling probe in a disposable BDS directory."""
import argparse
import gzip
import json
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time

HERE = Path(__file__).resolve().parent

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True,help='Existing repeat-growth shard server directory')
    p.add_argument('--output',type=Path,required=True,help='JSON result file')
    p.add_argument('--port',type=int,default=50488)
    modes={
        'bees':('probe-bee-nests.js','VTNEST'),
        'sapling_soil_placement':('probe-sapling-soil-placement.js','VTSOILPLACE'),
        'sapling_soil_placement_v2':('probe-sapling-soil-placement-v2.js','VTSOILPLACE'),
        'saplings':('probe-sapling-structures.js','VTSAP'),
        'sapling_holdout':('probe-sapling-holdout.js','VTSAP'),
        'sapling_holdout_v5':('probe-sapling-holdout-v5.js','VTSAP'),
        'sapling_holdout_v12':('probe-sapling-holdout-v12.js','VTSAP'),
        'sapling_holdout_v13':('probe-sapling-holdout-v13.js','VTSAP'),
        'sapling_holdout_v14_a':('probe-sapling-holdout-v14-a.js','VTSAP'),
        'sapling_holdout_v14_b':('probe-sapling-holdout-v14-b.js','VTSAP'),
        'bee_flowers_v18':('probe-bee-flowers-v18.js','VTSAP'),
        'bee_flowers_v19':('probe-bee-flowers-v19.js','VTSAP'),
        'bee_types_v20':('probe-bee-types-v20.js','VTSAP'),
        'sapling_jungle_v21':('probe-sapling-jungle-v21.js','VTSAP'),
        'behavior':('probe-sapling-behavior.js','VTBEH'),
        'oak_clearance':('probe-oak-clearance.js','VTOAK'),
        'roofed_clearance':('probe-roofed-clearance.js','VTROOF'),
        'oak_stages':('probe-oak-growth-stages.js','VTOAKSTAGE'),
        'groups':('probe-sapling-groups.js','VTGROUP'),
        'mega_clearance':('probe-mega-clearance.js','VTMEGA'),
        'group_order':('probe-group-order.js','VTORDER'),
        'single_clearance':('probe-single-clearance.js','VTSINGLE'),
        'single_stages':('probe-single-growth-stages.js','VTSTAGE'),
        'sapling_terrain':('probe-sapling-terrain.js','VTGROWTHSOIL'),
        'meal_interaction':('probe-meal-interaction.js','VTMEAL'),
        'feature_repeat':('probe-feature-repeat.js','VTFREPEAT'),
        'bush_materials':('probe-jungle-bush-materials.js','VTBUSH'),
        'oak_materials':('probe-oak-materials.js','VTOAKMAT'),
    }
    group=p.add_mutually_exclusive_group()
    for name in modes:
        if name != 'bees': group.add_argument('--'+name.replace('_','-'),action='store_true')
    p.add_argument('--seed',type=int,default=637424090103842119)
    args=p.parse_args()
    mode=next((name for name in modes if getattr(args,name,False)),'bees')
    script_name,marker=modes[mode]
    script=HERE/script_name
    capture=mode in ('saplings','sapling_holdout','sapling_holdout_v5','sapling_holdout_v12','sapling_holdout_v13','sapling_holdout_v14_a','sapling_holdout_v14_b','bee_flowers_v18','bee_flowers_v19','bee_types_v20','sapling_jungle_v21')
    if not (args.source/'bedrock_server.exe').is_file(): p.error('Source has no bedrock_server.exe')
    root=Path(tempfile.mkdtemp(prefix='vt-bee-nests-'))
    server=root/'server'
    shutil.copytree(args.source,server,ignore=shutil.ignore_patterns('worlds','*.log'))
    world=server/'worlds'/'world'
    world.mkdir(parents=True)
    shutil.copy2(HERE/'gametest-level.dat',world/'level.dat')
    if capture:
        # The little-endian Bedrock NBT long is preceded by its named tag.
        level=world/'level.dat'
        data=bytearray(level.read_bytes())
        seed_tag=b'\x04\x0a\x00RandomSeed'
        if data.count(seed_tag)!=1: raise RuntimeError('Unexpected level.dat seed tag')
        pos=data.index(seed_tag)+len(seed_tag)
        data[pos:pos+8]=args.seed.to_bytes(8,'little',signed=True)
        level.write_bytes(data)
    shutil.copy2(args.source/'worlds'/'world'/'world_behavior_packs.json',world/'world_behavior_packs.json')
    scripts=server/'behavior_packs'/'OakVerify'/'scripts'
    shutil.copy2(script,scripts/'main.js')
    if capture or mode in ('behavior','oak_clearance','roofed_clearance','oak_stages',
                           'groups','mega_clearance','group_order','single_clearance','feature_repeat'):
        shutil.copy2(HERE/'native-capture.js',scripts/'native-capture.js')
    props=server/'server.properties'
    content=props.read_text(encoding='utf-8-sig')
    for key,val in {'server-port':args.port,'server-portv6':args.port+1,'enable-lan-visibility':'false',
                    'allow-list':'true','online-mode':'true'}.items():
        content=re.sub(r'(?m)^'+key+r'=.*$',key+'='+str(val),content)
    props.write_text(content,encoding='utf-8')
    (server/'allowlist.json').write_text('[]',encoding='utf-8')
    log=root/'console.log'
    print('Probe directory:',root,flush=True)
    with log.open('w',encoding='utf-8') as out:
        proc=subprocess.Popen([str(server/'bedrock_server.exe')],cwd=server,stdin=subprocess.PIPE,
                              stdout=out,stderr=subprocess.STDOUT,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        try:
            deadline=time.monotonic()+(3600 if capture else 1800)
            while proc.poll() is None and time.monotonic()<deadline:
                time.sleep(3)
                data=log.read_text(encoding='utf-8',errors='replace')
                if marker+' DONE ' in data or marker+' ERROR ' in data: break
            else: raise RuntimeError('BDS exited or timed out before completion: '+str(log))
        finally:
            if proc.poll() is None:
                try: proc.stdin.write(b'stop\n');proc.stdin.flush();proc.wait(timeout=30)
                except (OSError,subprocess.TimeoutExpired): proc.kill();proc.wait()
    rows=[]
    for line in log.read_text(encoding='utf-8',errors='replace').splitlines():
        match=re.search(re.escape(marker)+r' (TREE|TIMEOUT|CASE|ERROR|DONE) (\{.*\})',line)
        if match: rows.append((match[1],json.loads(match[2])))
    if not any(event=='DONE' for event,_ in rows): raise RuntimeError('Probe failed: '+str(log))
    args.output.parent.mkdir(parents=True,exist_ok=True)
    if not capture and mode != 'bees':
        result={'source':'BDS bone-meal growth and obstruction probe','rows':rows,
                'script_sha256':hashlib.sha256(script.read_bytes()).hexdigest()}
    elif capture:
        result={'source':'BDS independent sapling capture','world_seed':str(args.seed),
                'script_sha256':hashlib.sha256(script.read_bytes()).hexdigest(),
                'runs':[{'events':[dict(row,status=row['status']) for event,row in rows if event=='TREE']}]}
    else:
        result={'source':'BDS bone meal, independent reset plots','rows':rows}
    if args.output.suffix=='.gz':
        with gzip.open(args.output,'wt',encoding='utf-8') as out: json.dump(result,out,separators=(',',':'))
    else: args.output.write_text(json.dumps(result,indent=2),encoding='utf-8')
    print('Saved',args.output,'events',len(rows))

if __name__=='__main__': main()

