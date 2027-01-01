"""Test first legacy forest candidates against inferred natural BDS anchors."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import subprocess

from paired_diff import ROOT

BIOMES={'forest','flower_forest','birch_forest','birch_forest_mutated','taiga','jungle','jungle_edge'}
SPECIES={'fancy_oak':'oak','super_birch':'birch','pine':'spruce','mega_jungle':'jungle'}


def evaluate(path):
    with gzip.open(path,'rt',encoding='utf-8') as f:
        rows=[r for r in map(json.loads,f) if r.get('biome') in BIOMES]
    groups=defaultdict(list)
    for r in rows:
        x,_,z=r['plot']; groups[r['world_seed'],x//16,z//16,r['biome']].append(r)
    keys=sorted(groups)
    req=[dict(world_seed=s,cx=x,cz=z,biome=b) for s,x,z,b in keys]
    p=subprocess.run(['php','tests/bds/legacy-forest-first.php'],cwd=ROOT,
                     input=''.join(json.dumps(r)+'\n' for r in req),capture_output=True,
                     text=True,encoding='utf-8',check=True)
    predictions=list(map(json.loads,p.stdout.splitlines()))
    if len(predictions)!=len(keys): raise ValueError('Incomplete predictions')
    result={}; details=[]
    for key,pred in zip(keys,predictions):
        seed,x,z,biome=key; anchors=groups[key]
        hits=[r for r in anchors if pred and r['plot'][::2]==pred['position']]
        species=SPECIES.get(pred['species'],pred['species']) if pred else None
        matched=any(r['variant'][0]==species for r in hits)
        v=result.setdefault(biome,dict(chunks=0,anchors=0,position_hits=0,species_hits=0))
        v['chunks']+=1;v['anchors']+=len(anchors);v['position_hits']+=bool(hits);v['species_hits']+=matched
        details.append(dict(world_seed=seed,chunk=[x,z],biome=biome,prediction=pred,position_hit=bool(hits),species_hit=matched))
    return {'scope':'One fixed first candidate per chunk with at least one inferred BDS anchor. '
            'Species are merged for this diagnostic; later attempts and failed placements are excluded.',
            'results':result,'chunks':details}


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path);p.add_argument('output',type=Path)
    a=p.parse_args();a.output.write_text(json.dumps(evaluate(a.components),indent=2)+'\n',encoding='utf-8')
