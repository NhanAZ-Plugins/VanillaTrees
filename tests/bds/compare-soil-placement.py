"""Compare actual BDS player placement with Axolotl-PM placement checks."""
import argparse
import collections
import json
from pathlib import Path

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('runtime',type=Path)
    p.add_argument('report',type=Path)
    p.add_argument('bds',type=Path,nargs='+')
    args=p.parse_args()
    runtime=json.loads(args.runtime.read_text(encoding='utf-8-sig'))
    aliases={'rooted_dirt':'dirt_with_roots','dirt_path':'grass_path'}
    observations=collections.defaultdict(list)
    for f in args.bds:
        data=json.loads(f.read_text(encoding='utf-8-sig'))
        for event,row in data['rows']:
            if event!='CASE' or 'error' in row: continue
            soil=aliases.get(row['soil'],row['soil'])
            observations[row['s'],soil].append(row)
    matches=0; compared=0; mismatches=[]; rows={}
    for (species,soil),obs in sorted(observations.items()):
        key=f'soil_place:{species}:{soil}'
        if key not in runtime: continue
        r=runtime[key]; placed=sum(bool(o['placed']) for o in obs)
        match=placed in (0,len(obs)) and r['allowed']==bool(placed)
        compared+=1; matches+=int(match)
        if not match: mismatches.append(key)
        rows[key]={'bds_placed':placed,'bds_trials':len(obs),
                   'bds_grown':sum(bool(o.get('grown')) for o in obs),
                   'axolotl_allowed':r['allowed'],'match':match}
    result={'scope':'BDS simulated-player placement vs Axolotl canBePlacedAt. '
                    'Growth counts use up to 12 bone-meal attempts and are descriptive.',
            'compared_cases':compared,'matching_cases':matches,'mismatches':mismatches,'cases':rows}
    args.report.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
    print('Placement cases:',matches,'/',compared,'mismatches:',mismatches)

if __name__=='__main__': main()
