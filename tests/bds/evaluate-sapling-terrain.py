"""Compare controlled BDS terrain probes with independent plugin growth attempts."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('capture',type=Path)
    p.add_argument('output',type=Path)
    p.add_argument('--count',type=int,default=512)
    args=p.parse_args()
    if not 1 <= args.count <= 8192: p.error('count must be 1..8192')
    rows=json.loads(args.capture.read_text(encoding='utf8'))['rows']
    observed={}
    for event,row in rows:
        if event!='CASE': continue
        key=row['s']+':'+row['case']
        observed.setdefault(key,[]).extend(row['plots'])
    raw=subprocess.run(['php','tests/sapling-terrain-sequences.php',str(args.count)],cwd=ROOT,
                       capture_output=True,text=True,encoding='utf8',check=True)
    predicted=json.loads(raw.stdout)
    result={}
    for key,plots in sorted(observed.items()):
        pred=predicted[key]
        result[key]={'bds_samples':len(plots),'bds_trees':sum(r['logs']>0 for r in plots),
                     'bds_sapling_removed':sum(r['removed'] for r in plots),
                     'bds_mean_logs':sum(r['logs'] for r in plots if r['logs']>0)/max(1,sum(r['logs']>0 for r in plots)),
                     'plugin':pred}
    args.output.write_text(json.dumps({'scope':'Independent trials with ten meal opportunities. '
        'BDS snapshots count logs in a bounded region; this is a behavior diagnostic, not paired shape parity.',
        'results':result},indent=2)+'\n',encoding='utf8')
    print('Wrote',len(result),'groups')


if __name__=='__main__': main()
