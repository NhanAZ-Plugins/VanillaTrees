"""Run independent paired feature probes sequentially, with one BDS server at a time."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
PAIRS = [('oak','fancy_oak'), ('birch','spruce'), ('spruce2','jungle'),
         ('dark_oak','pale_oak'), ('poplar','mangrove'), ('tall_mangrove','azalea'),
         ('flowering_azalea','cherry')]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source',type=Path,required=True)
    p.add_argument('--output-dir',type=Path,required=True)
    p.add_argument('--seed-base',type=int,default=381946127508312900)
    p.add_argument('--start',type=int,default=0)
    p.add_argument('--stop',type=int,default=len(PAIRS))
    a=p.parse_args()
    if not 0<=a.start<=a.stop<=len(PAIRS): p.error('Invalid pair range')
    a.output_dir.mkdir(parents=True,exist_ok=True)
    statuses=[]
    for i in range(a.start,a.stop):
        first,second=PAIRS[i]; stem=f'native-pair-{first}-{second}'
        capture=a.output_dir/(stem+'.json.gz'); report=a.output_dir/(stem+'-neighbors.json')
        if capture.exists() or report.exists():
            raise FileExistsError(f'Refusing to overwrite {stem}')
        seed=a.seed_base+i*104729
        print('Capturing',first,second,'seed',seed,flush=True)
        cmd=[sys.executable,'-u','-B',str(HERE/'run-rule-probe.py'),'--source',str(a.source),
             '--seed',str(seed),'--native-pair',first,second,'--output',str(capture)]
        try:
            subprocess.run(cmd,cwd=ROOT,check=True)
            subprocess.run(['php',str(HERE/'compare-native-neighbors-v2.php'),str(capture),str(report),'native'],
                           cwd=ROOT,check=True)
            measured=json.loads(report.read_text(encoding='utf-8'))['results']
            complete=all(name in measured and all(measured[name][split]['n']==32
                         for split in ('development','holdout')) for name in (first,second))
            statuses.append({'pair':[first,second],'seed':str(seed),'status':'measured' if complete else 'partial',
                             'capture':capture.name,'report':report.name})
        except subprocess.CalledProcessError as exc:
            print('Probe failed',first,second,exc.returncode,flush=True)
            statuses.append({'pair':[first,second],'seed':str(seed),'status':'failed','exit_code':exc.returncode})
        (a.output_dir/f'native-series-{a.start}-{a.stop}.json').write_text(
            json.dumps({'offsets':{'standard':4,'mangrove':1083},'scope':'Controlled native features, including predicted neighboring trees.',
                        'pairs':statuses},indent=2)+'\n',encoding='utf-8')
    if any(s['status']!='measured' for s in statuses): sys.exit(1)


if __name__=='__main__': main()
