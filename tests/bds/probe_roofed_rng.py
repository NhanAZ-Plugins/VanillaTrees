"""Explore roofed trunk RNG offsets with an equally sized unrelated-stream control."""
import argparse
import gzip
import json
from pathlib import Path
import statistics
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path)
    p.add_argument('output',type=Path)
    p.add_argument('--max-offset',type=int,default=256)
    args=p.parse_args()
    with gzip.open(args.components,'rt',encoding='utf-8') as f:
        rows=[r for r in map(json.loads,f) if r['variant'][0]=='pale_oak']
    requests=[dict(r,chunk_x=r['plot'][0]//16,chunk_z=r['plot'][2]//16,max_offset=args.max_offset) for r in rows]
    proc=subprocess.run(['php','tests/roofed-feature-probe.php'],cwd=ROOT,
                        input=''.join(json.dumps(r)+'\n' for r in requests),text=True,
                        encoding='utf-8',capture_output=True,check=True)
    scores=[json.loads(line) for line in proc.stdout.splitlines()]
    if len(scores)!=len(rows): raise ValueError('Incomplete probe')
    results=[{'seed':r['world_seed'],'plot':r['plot'],'rule_stream':s[0],'control':s[1]} for r,s in zip(rows,scores)]
    report={'scope':'Best wood match over offsets, using observed BDS wood to select offsets. '
            'This is a diagnostic, not a prediction. The control scans an unrelated seed.',
            'max_offset':args.max_offset,
            'summary':{k:{'samples':len(results),'mean':round(statistics.mean(r[k]['best'] for r in results),4),
                          'exact':sum(r[k]['best']==1 for r in results)} for k in ('rule_stream','control')},
            'results':results}
    args.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
