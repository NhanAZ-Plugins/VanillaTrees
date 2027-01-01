"""Test a rule-seed hypothesis against natural cherry components, with random controls."""
import argparse
import gzip
import json
from pathlib import Path
import random
import subprocess

from paired_diff import ROOT

MASK = (1 << 32) - 1
RULES = ('cherry_grove_after_surface_cherry_tree_feature_rules', 'cherry_grove_cherry_tree_feature_rules')


def first_two(seed):
    state = [seed & MASK]
    for i in range(1,624): state.append((1812433253*(state[-1] ^ (state[-1] >> 30))+i) & MASK)
    result = []
    for i in range(2):
        y = (state[i] & 0x80000000) | (state[i+1] & 0x7fffffff)
        v = state[i+397] ^ (y >> 1) ^ (0x9908b0df if y & 1 else 0)
        v ^= v >> 11; v ^= (v << 7) & 0x9d2c5680; v ^= (v << 15) & 0xefc60000; v ^= v >> 18
        result.append(v & MASK)
    return result


def population(seed, x, z):
    a,b = first_two(seed)
    return ((((a >> 1) | 1)*x + ((b >> 1) | 1)*z) ^ (seed & MASK)) & MASK


def rule_seed(pop, name):
    h = 0xcbf29ce484222325
    for c in ('minecraft:'+name).encode(): h = ((h*0x100000001b3) ^ c) & ((1 << 64)-1)
    return (pop ^ ((pop >> 2) + (pop << 6) + (h & MASK) + 0x9e3779b9)) & MASK


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path); p.add_argument('output',type=Path)
    p.add_argument('--offsets',type=int,default=128)
    args=p.parse_args()
    if not 1 <= args.offsets <= 4096: p.error('offsets must be 1..4096')
    with gzip.open(args.components,'rt',encoding='utf-8') as f:
        rows=[r for r in map(json.loads,f) if r['variant']==['cherry',1]]
    if not rows: p.error('no cherry components')
    control=random.Random(771); report=[]
    for row in rows:
        x,y,z=row['plot']; streams=[]; controls=[]
        for dx in (-1,0,1):
            for dz in (-1,0,1):
                cx,cz=x//16+dx,z//16+dz
                pop=population(int(row['world_seed']),cx,cz)
                for rule in RULES:
                    streams.append({'seed':rule_seed(pop,rule),'rule':rule,'chunk':[cx,cz]})
                    controls.append({'seed':control.getrandbits(32),'rule':'random control','chunk':[cx,cz]})
        def run(streams):
            request=json.dumps({'shape':row['shape'],'streams':streams,'offsets':args.offsets})+'\n'
            proc=subprocess.run(['php','tests/cherry-feature-probe.php'],cwd=ROOT,input=request,
                                capture_output=True,text=True,encoding='utf-8',check=True)
            return json.loads(proc.stdout)
        report.append({'world_seed':row['world_seed'],'plot':row['plot'],'hypothesis':run(streams),'control':run(controls)})
    out={'scope':'Best of many searched streams and offsets, using inferred BDS origins. '
         'This is an exploratory upper bound, not a prediction or verified BDS seed formula. '
         'Control uses the same number of streams and offsets. Leaves and wood are compared without axes.',
         'samples':report}
    args.output.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
