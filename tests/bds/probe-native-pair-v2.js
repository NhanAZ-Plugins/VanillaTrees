import { system, world, BlockVolume } from '@minecraft/server';

const specs=__VT_SPECS__;
const emit=(event,data)=>console.warn('VTSEED '+event+' '+JSON.stringify(data));
let phase='init', start=0, cursor=0;
function capture(d,cx,cz,spec) {
  const x=cx*16+spec.x,z=cz*16+spec.z,y=spec.base+spec.stride*((cx&1)*2+(cz&1));
  const result=[];
  for(const [id,k] of Object.entries(spec.blocks)) {
    const blocks=d.getBlocks(new BlockVolume({x:x-13,y:y-8,z:z-13},{x:x+13,y:Math.min(319,y+40),z:z+13}),
      {includeTypes:['minecraft:'+id]},true);
    for(const p of blocks.getBlockLocationIterator()) {
      const state=d.getBlock(p).permutation;
      const axis=k==='l'?(state.getState('pillar_axis')??'y'):
        k==='v'?String(state.getState('vine_direction_bits')??0):
        k==='S'?String(state.getState('minecraft:cardinal_direction')??'unknown')+':'+String(state.getState('growth')??-1):'_';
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
      d.runCommand('gamerule randomtickspeed 0');
      d.runCommand('tickingarea remove_all');
      if(!d.runCommand('tickingarea add 2032 150 2032 2191 319 2191 vtSeed').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(now-start<200) return;
    for(let n=0;n<2 && cursor<64;n++,cursor++) {
      const cx=128+Math.floor(cursor/8),cz=128+cursor%8;
      const trees={};
      for(const spec of specs) trees[spec.name]=capture(d,cx,cz,spec);
      const diagnostics={};
      for(const spec of specs) if(spec.name.includes('mangrove') && cursor===0) {
        const x=cx*16+spec.x,z=cz*16+spec.z,y=spec.base+spec.stride*((cx&1)*2+(cz&1));
        diagnostics[spec.name]=[];
        for(const dy of [-4,-3,-2,-1,0,1]) for(const dx of [-9,-4,0,4,9]) {
          const b=d.getBlock({x:x+dx,y:y+dy,z});
          diagnostics[spec.name].push([dx,dy,b?.typeId??null]);
        }
      }
      emit('CHUNK',{cx,cz,trees,...(Object.keys(diagnostics).length?{diagnostics}:{})});
    }
    if(cursor===64) { emit('DONE',{}); phase='done'; }
  } catch(e) { emit('ERROR',{phase,error:String(e),stack:String(e.stack)}); phase='done'; }
},1);
