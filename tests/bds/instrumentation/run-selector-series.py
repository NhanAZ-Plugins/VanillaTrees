"""Run frozen BDS selector comparisons sequentially, one private server at a time."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]
PAIRS=[('oak','spruce'),('jungle','dark_oak'),('mangrove','poplar')]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True)
    p.add_argument('--output-dir',type=Path,required=True)
    a=p.parse_args(); a.output_dir.mkdir(parents=True,exist_ok=True)
    frozen=a.output_dir/'frozen.json'
    verify=[sys.executable,'-B',str(HERE/'freeze-native-study.py'),str(frozen),'--verify','--server',str(a.source)]
    subprocess.run(verify,cwd=ROOT,check=True)
    manifest=json.loads(frozen.read_text(encoding='utf-8')); base=int(manifest['seed_base'])
    summary={}
    for i,(first,second) in enumerate(PAIRS):
        stem=first+'-'+second; capture=a.output_dir/(stem+'.json.gz'); report=a.output_dir/(stem+'-report.json')
        if capture.exists() or report.exists(): raise FileExistsError(stem)
        seed=base+i*104729
        print('Capturing',stem,'seed',seed,flush=True)
        subprocess.run([sys.executable,'-B','-u',str(HERE/'run-rule-probe.py'),'--source',str(a.source),
            '--seed',str(seed),'--sapling-selectors',first,second,'--output',str(capture)],cwd=ROOT,check=True)
        subprocess.run(['php',str(HERE/'compare-sapling-selectors.php'),str(capture),str(report),'native'],
                       cwd=ROOT,check=True)
        summary.update(json.loads(report.read_text(encoding='utf-8'))['results'])
        (a.output_dir/'summary.json').write_text(json.dumps({'scope':manifest['scope'],'results':summary},indent=2)+'\n',encoding='utf-8')
    subprocess.run(verify,cwd=ROOT,check=True)


if __name__=='__main__': main()
