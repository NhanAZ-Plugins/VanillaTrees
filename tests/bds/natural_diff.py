"""Compare plugin shapes with isolated, inferred tree components in saved BDS chunks."""
import argparse
from collections import defaultdict, deque
import gzip
import hashlib
import json
from pathlib import Path
import statistics
import subprocess

from paired_diff import ROOT, compare

SPECIES = ('pale_oak','dark_oak','mangrove','cherry','poplar','jungle','acacia','spruce','birch','oak')
NEIGHBOURS = [(x,y,z) for x in (-1,0,1) for y in (-1,0,1) for z in (-1,0,1) if (x,y,z)!=(0,0,0)]


def classify(name, props):
    name = name.removeprefix('minecraft:')
    if name in ('mangrove_roots','muddy_mangrove_roots'):
        return 'mangrove', ('r' if name == 'mangrove_roots' else 'm'), '_'
    for species in SPECIES:
        if name in (species+'_log',species+'_wood'):
            return species, 'l', str(props.get('pillar_axis', props.get('axis','y')))
        if name == species+'_leaves' or (species == 'poplar' and name in
                                        ('red_poplar_leaves','orange_poplar_leaves','yellow_poplar_leaves')):
            return species, 'f', '_'
    return None


def components(blocks):
    remaining = set(blocks)
    while remaining:
        start = remaining.pop()
        queue, comp = [start], {start:blocks[start]}
        while queue:
            x,y,z = queue.pop()
            for dx,dy,dz in NEIGHBOURS:
                p = x+dx,y+dy,z+dz
                if p in remaining:
                    remaining.remove(p); queue.append(p); comp[p] = blocks[p]
        yield comp


def partition(blocks):
    """Assign connected foliage to the nearest connected wood core by graph distance."""
    cores = sorted(components({p:v for p,v in blocks.items() if v[0] == 'l'}), key=min)
    if not cores: return
    owner = {p:i for i,core in enumerate(cores) for p in core}
    queue = deque(sorted(owner))
    while queue:
        x,y,z = p = queue.popleft()
        for dx,dy,dz in NEIGHBOURS:
            q = x+dx,y+dy,z+dz
            if q in blocks and q not in owner:
                owner[q] = owner[p]; queue.append(q)
    groups = [{} for _ in cores]
    for p,i in owner.items(): groups[i][p] = blocks[p]
    yield from groups


def candidate(species, comp, center, chunks):
    wood = [p for p,(k,_) in comp.items() if k == 'l']
    if not wood or not any(k == 'f' for k,_ in comp.values()): return None
    low = min(p[1] for p in wood)
    base = {(x,z) for x,y,z in wood if y == low}
    if len(base) == 1:
        width = 1; x,z = next(iter(base))
    elif len(base) == 4:
        x,z = min(p[0] for p in base),min(p[1] for p in base)
        if base != {(x,z),(x+1,z),(x,z+1),(x+1,z+1)}: return None
        width = 2
    else: return None
    if species in ('dark_oak','pale_oak') and width != 2: return None
    if width == 2 and species not in ('dark_oak','pale_oak','spruce','jungle'): return None
    if (x//16,z//16) != center: return None
    # Reject components touching a missing chunk or the edge of the scanned window.
    cx,cz = center
    if any(not (cx-1 <= px//16 <= cx+1 and cz-1 <= pz//16 <= cz+1) or
           (px//16,pz//16) not in chunks for px,_,pz in comp): return None
    if any(px in ((cx-1)*16,(cx+2)*16-1) or pz in ((cz-1)*16,(cz+2)*16-1) for px,_,pz in comp): return None
    # Reject multiple disconnected trunks joined by foliage.
    wood_map = {p:True for p in wood}
    if len(list(components(wood_map))) != 1: return None
    y = low
    if species == 'mangrove':
        roots = [p for p,(k,_) in comp.items() if k in ('r','m')]
        if not roots: return None
        y = min(p[1] for p in roots)  # Inferred ground origin, potentially inaccurate on slopes.
    origin = (x,y,z)
    shape = [(px-x,py-y,pz-z,k,a) for (px,py,pz),(k,a) in comp.items()]
    return {'variant':[species,width], 'plot':origin, 'shape':shape,
            'anchor_inferred':True, 'chunk':center}


def extract(stream, targets):
    seed = next(stream)['world_seed']; chunks = {}
    for row in stream:
        key = row['chunk_x'],row['chunk_z']
        if key in chunks: raise ValueError(f'Duplicate chunk {key}')
        if row.get('missing'): continue
        chunks[key] = row['blocks'] or []
    centers = {(t['x']//16,t['z']//16):t.get('biome','') for t in targets}
    found = []
    for center,biome in sorted(centers.items()):
        cx,cz = center
        window = {(cx+dx,cz+dz) for dx in (-1,0,1) for dz in (-1,0,1)}
        if not window <= chunks.keys(): continue
        by_species = defaultdict(dict)
        for chunk in window:
            for b in chunks[chunk]:
                c = classify(b['name'], b.get('props') or {})
                if c:
                    species,k,axis = c
                    by_species[species][b['x'],b['y'],b['z']] = k,axis
        for species,blocks in by_species.items():
            for comp in partition(blocks):
                row = candidate(species,comp,center,chunks)
                if row:
                    row.update(world_seed=seed, biome=biome); found.append(row)
    return found


def measure(rows):
    request = ''.join(json.dumps(r, separators=(',',':'))+'\n' for r in rows)
    proc = subprocess.run(['php','tests/paired-feature-generator.php'],cwd=ROOT,input=request,
                          text=True,encoding='utf-8',capture_output=True,check=True)
    generated = list(map(json.loads,proc.stdout.splitlines()))
    if len(generated) != len(rows): raise ValueError('Incomplete plugin output')
    results, groups = [],defaultdict(list)
    for row,plugin in zip(rows,generated):
        shape = [(x,y,z,k,a) for x,y,z,k,a in plugin['shape'] if k in 'lfrm' or k in 'abcoy']
        score = compare(row['shape'],shape,row['plot'])
        result = {k:row[k] for k in ('world_seed','variant','plot','chunk','biome','anchor_inferred')}
        result.update(plugin_seed=plugin['seed'],**score); results.append(result)
        groups[tuple(row['variant'])].append(score)
    summary = {f'{s}:{w}':{'samples':len(v),'mean_jaccard':round(statistics.mean(x['jaccard'] for x in v),4),
               'exact':sum(x['first_difference'] is None for x in v)} for (s,w),v in sorted(groups.items())}
    return results,summary


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('blocks',type=Path,help='Gzipped JSONL from bds-reader, radius 1')
    p.add_argument('targets',type=Path); p.add_argument('output',type=Path)
    p.add_argument('--limit',type=int,default=128,help='Maximum per variant, selected by position hash')
    args=p.parse_args()
    if args.limit < 1: p.error('limit must be positive')
    targets=json.loads(args.targets.read_text(encoding='utf-8-sig'))
    with gzip.open(args.blocks,'rt',encoding='utf-8') as f:
        rows=extract(map(json.loads,f),targets)
    groups=defaultdict(list)
    for row in rows: groups[tuple(row['variant'])].append(row)
    def rank(row): return hashlib.sha256(json.dumps([row['world_seed'],row['variant'],row['plot']]).encode()).digest()
    selected=[r for _,v in sorted(groups.items()) for r in sorted(v,key=rank)[:args.limit]]
    if not selected: raise ValueError('No complete isolated candidates; check the saved chunk windows')
    results,summary=measure(selected)
    args.output.mkdir(parents=True,exist_ok=False)
    for name,data in [('components',selected),('diff',results)]:
        with gzip.open(args.output/(name+'.jsonl.gz'),'wt',encoding='utf-8') as f:
            for row in data: f.write(json.dumps(row,separators=(',',':'))+'\n')
    report={'scope':'Natural BDS blocks, inferred origins and isolated connected components. '
            'Only wood, leaves and mangrove roots are compared. No rotations. Adjacent trees, '
            'terrain and missing block types can bias extraction. Shared foliage is assigned '
            'to the nearest connected wood core by graph distance. These are diagnostic scores, '
            'not proof of matching BDS feature RNG or exact feature origins.',
            'available_candidates':{f'{s}:{w}':len(v) for (s,w),v in sorted(groups.items())},
            'results':summary}
    (args.output/'summary.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')


if __name__=='__main__': main()
