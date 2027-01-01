import { world, BlockVolume, BlockPermutation, ItemStack } from '@minecraft/server';

export const variants = [['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
  ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],['azalea',1]];
const dim = () => world.getDimension('overworld');
const at = (x,y,z) => dim().getBlock({x,y,z});
const set = (x,y,z,id) => at(x,y,z).setType(id);
export const sapling = s => 'minecraft:' + (s==='azalea'||s==='flowering_azalea' ? s : s==='mangrove' ? 'mangrove_propagule' : s+'_sapling');
const previous = new Map();
let mealProvider = null;
export function setMealProvider(provider) { mealProvider=provider; }
const plotKey = p => `${p.x},${p.z}`;
function fill(d,x1,y1,z1,x2,y2,z2,type) {
  const step=Math.max(1,Math.floor(32768/((x2-x1+1)*(z2-z1+1))));
  for(let y=y1;y<=y2;y+=step)
    d.runCommand(`fill ${x1} ${y} ${z1} ${x2} ${Math.min(y2,y+step-1)} ${z2} ${type}`);
}
// A completed snapshot bounds all captured blocks. Failed or clipped plots
// retain the full reset path. The margin covers subsequent vine growth.
export function remember(p,result,s) {
  if(!result.boundary && result.logs && result.bounds)
    previous.set(plotKey(p),{...result.bounds,species:s,roots:s==='mangrove'||s==='azalea'||s==='flowering_azalea'});
}

export function prepare(p,s,width,mode) {
  const {x,z}=p, d=dim();
  const old=previous.get(plotKey(p)); previous.delete(plotKey(p));
  let resetAll=!old;
  if(old) {
    const x1=x+Math.max(-18,Math.min(-2,old.x1-4)), x2=x+Math.min(18,Math.max(4,old.x2+4));
    const z1=z+Math.max(-18,Math.min(-2,old.z1-4)), z2=z+Math.min(18,Math.max(2,old.z2+4));
    fill(d,x1,100,z1,x2,Math.min(151,Math.max(102,100+old.y2+3)),z2,'air');
    if(old.roots || old.y1<0) {
      fill(d,x1,92,z1,x2,98,z2,'dirt');
      fill(d,x1,99,z1,x2,99,z2,'grass_block');
    }
    // A vine or root may have changed since the snapshot. Never reuse a
    // plot containing a captured block from the previous tree.
    resetAll=!!snapshot(p,old.species).shape;
  }
  if(resetAll) {
    fill(d,x-18,92,z-18,x+18,151,z+18,'air');
    fill(d,x-18,92,z-18,x+18,98,z+18,'dirt');
    fill(d,x-18,99,z-18,x+18,99,z+18,'grass_block');
  }
  for(let dx=0;dx<width;dx++) for(let dz=0;dz<width;dz++) set(x+dx,100,z+dz,sapling(s));
  if(mode==='meal' && !mealProvider) {
    at(x+width,100,z).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
    at(x+width,100,z).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
    set(x+width+1,100,z,'minecraft:redstone_block');
  }
}
export function pulse(p,width,age) {
  if(mealProvider) { mealProvider(p); return; }
  set(p.x+width+1,100,p.z,age%8===0?'minecraft:redstone_block':'minecraft:air');
}
export function grown(p,s) { return at(p.x,100,p.z).typeId!==sapling(s); }
export function cleanupDispenser(p,width) {
  if(mealProvider) return;
  set(p.x+width+1,100,p.z,'minecraft:air'); set(p.x+width,100,p.z,'minecraft:air');
}
function kind(id) {
  const n=id.replace('minecraft:','');
  if(n.endsWith('_log') || n.endsWith('_wood') || n==='log') return 'l';
  if(n==='azalea_leaves') return 'a';
  if(n==='azalea_leaves_flowered') return 'b';
  if(n==='red_poplar_leaves') return 'c';
  if(n==='orange_poplar_leaves') return 'o';
  if(n==='yellow_poplar_leaves') return 'y';
  if(n.endsWith('_leaves') || n==='leaves') return 'f';
  return ({mangrove_roots:'r',muddy_mangrove_roots:'m',dirt_with_roots:'d',hanging_roots:'h',
    vine:'v',pink_petals:'p',moss_carpet:'g',mangrove_propagule:'s'})[n] ?? null;
}
export function snapshot(p,s,woodOnly=false,slow=false,includeExtraVines=false) {
  const ids = (s==='azalea'||s==='flowering_azalea') ? ['oak_log','azalea_leaves','azalea_leaves_flowered','dirt_with_roots','hanging_roots'] :
    s==='poplar' ? ['poplar_log','red_poplar_leaves','orange_poplar_leaves','yellow_poplar_leaves'] :
    [s+'_log',s+'_wood',s+'_leaves',...(s==='mangrove'?['mangrove_roots','muddy_mangrove_roots','mangrove_propagule','moss_carpet','vine']:[]),
      ...((s==='jungle'||s==='dark_oak'||(includeExtraVines && (s==='oak'||s==='spruce')))?['vine']:[]),
      ...(s==='cherry'?['pink_petals']:[])];
  const volume=new BlockVolume({x:p.x-18,y:92,z:p.z-18},{x:p.x+18,y:151,z:p.z+18});
  const all=dim().getBlocks(volume,{includeTypes:ids.map(n=>'minecraft:'+n)},true);
  const blocks=woodOnly ? dim().getBlocks(volume,{includeTypes:ids.filter(n=>
    'lrmdh'.includes(kind('minecraft:'+n)??'!')).map(n=>'minecraft:'+n)},true) : all;
  const tokens=[]; let boundary=false,logs=0;
  const bounds={x1:18,x2:-18,y1:51,y2:-8,z1:18,z2:-18};
  for(const q of all.getBlockLocationIterator()) {
    const x=q.x-p.x,y=q.y-100,z=q.z-p.z;
    bounds.x1=Math.min(bounds.x1,x); bounds.x2=Math.max(bounds.x2,x);
    bounds.y1=Math.min(bounds.y1,y); bounds.y2=Math.max(bounds.y2,y);
    bounds.z1=Math.min(bounds.z1,z); bounds.z2=Math.max(bounds.z2,z);
    if(Math.abs(x)===18 || Math.abs(z)===18 || y===-8 || y===51) boundary=true;
  }
  const append=(q,k,axis)=>{
    const x=q.x-p.x,y=q.y-100,z=q.z-p.z;
    if(k==='l') logs++;
    tokens.push((((y+8)*37+z+18)*37+x+18).toString(36)+k+axis);
  };
  if(woodOnly || slow) {
    for(const q of blocks.getBlockLocationIterator()) {
      const b=at(q.x,q.y,q.z), k=kind(b.typeId); if(!k) continue;
      append(q,k,k==='l'?(b.permutation.getState('pillar_axis')??'y'):
        k==='v'?String(b.permutation.getState('vine_direction_bits')??0):'_');
    }
  } else {
    // The block filter already identifies each kind. Only logs need a block
    // lookup for their pillar axis; leaves and decorations share axis '_'.
    const groups=new Map();
    for(const id of ids) {
      const k=kind('minecraft:'+id); if(!k) continue;
      if(!groups.has(k)) groups.set(k,[]);
      groups.get(k).push('minecraft:'+id);
    }
    for(const [k,types] of groups) {
      const part=dim().getBlocks(volume,{includeTypes:types},true);
      for(const q of part.getBlockLocationIterator()) {
        const axis=k==='l'?(at(q.x,q.y,q.z).permutation.getState('pillar_axis')??'y'):
          k==='v'?String(at(q.x,q.y,q.z).permutation.getState('vine_direction_bits')??0):'_';
        append(q,k,axis);
      }
    }
  }
  return {shape:tokens.join('.'),boundary,logs,bounds};
}
