"""Extract isolated forest trees using BDS biome columns at each inferred anchor."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path

from evaluate_legacy_forest import BIOMES
from natural_diff import extract


def run(blocks, targets, output, seed):
    palette=json.loads((Path(__file__).resolve().parents[2]/'tools/helix-engine/data/biomes.json').read_text(encoding='utf-8-sig'))
    names={v['id']:k.removeprefix('minecraft:') for k,v in palette.items()}
    with blocks.open(encoding='utf-8') as f:
        header=json.loads(next(f)); chunks=list(map(json.loads,f))
    if header['world_seed'] != str(seed) or any(c.get('missing') for c in chunks):
        raise ValueError('Unexpected seed or missing chunks')
    columns={(c['x'],c['z']):names.get(c['biome']) for chunk in chunks for c in chunk.get('columns',[])}
    centers=json.loads(targets.read_text(encoding='utf-8-sig'))
    rows=extract(iter([header]+chunks),centers)
    selected=[]; counts=Counter()
    for r in rows:
        x,_,z=r['plot']; biome=columns.get((x,z))
        if biome not in BIOMES or r['variant'][0] not in ('oak','birch','spruce','jungle'): continue
        r['biome']=biome; selected.append(r); counts[biome]+=1
    with gzip.open(output,'wt',encoding='utf-8') as f:
        for r in selected: f.write(json.dumps(r,separators=(',',':'))+'\n')
    return {'world_seed':str(seed),'chunks':len(chunks),'counts':dict(counts),
            'scope':'Isolated inferred anchors and foliage. Biome is read at the anchor.'}


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('blocks',type=Path); p.add_argument('targets',type=Path); p.add_argument('output',type=Path)
    p.add_argument('--seed',type=int,required=True); p.add_argument('--summary',type=Path,required=True)
    a=p.parse_args(); a.summary.write_text(json.dumps(run(a.blocks,a.targets,a.output,a.seed),indent=2)+'\n',encoding='utf-8')
