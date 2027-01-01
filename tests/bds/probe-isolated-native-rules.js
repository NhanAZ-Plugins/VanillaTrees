import { system, world, BlockVolume } from '@minecraft/server';

const emit=(event,data)=>console.warn('VTSEED '+event+' '+JSON.stringify(data));
let phase='init', start=0;
function capture(d,cx,cz,y,species) {
  const x=cx*16+8,z=cz*16+8;
  const types=species==='azalea'?['oak_log','azalea_leaves','azalea_leaves_flowered','dirt_with_roots','hanging_roots']:
    ['cherry_log','cherry_leaves','pink_petals'];
  const result=[];
  for(const id of types) {
    const k=({oak_log:'l',cherry_log:'l',azalea_leaves:'a',azalea_leaves_flowered:'b',
      cherry_leaves:'f',dirt_with_roots:'d',hanging_roots:'h',pink_petals:'p'})[id];
    const blocks=d.getBlocks(new BlockVolume({x:x-12,y:y-1,z:z-12},{x:x+12,y:Math.min(319,y+18),z:z+12}),
      {includeTypes:['minecraft:'+id]},true);
    for(const p of blocks.getBlockLocationIterator()) {
      const axis=k==='l'?(d.getBlock(p).permutation.getState('pillar_axis')??'y'):'_';
      result.push([p.x-x,p.y-y,p.z-z,k,axis]);
    }
  }
  return result;
}
system.runInterval(()=>{
  try {
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init') {
      d.runCommand('tickingarea remove_all');
      if(!d.runCommand('tickingarea add 2048 150 2048 2175 319 2175 vtSeed').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(now-start<200) return;
    for(let cx=128;cx<136;cx++) for(let cz=128;cz<136;cz++) {
      const parity=(cx&1)*2+(cz&1);
      emit('CHUNK',{cx,cz,trees:{azalea:capture(d,cx,cz,160+25*parity,'azalea'),
        cherry:capture(d,cx,cz,260+15*parity,'cherry')}});
    }
    emit('DONE',{}); phase='done';
  } catch(e) { emit('ERROR',{phase,error:String(e),stack:String(e.stack)}); phase='done'; }
},1);
