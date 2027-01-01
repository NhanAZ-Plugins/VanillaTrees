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
// Eight disjoint 8x8 tiles, each surrounded by a one-chunk generation margin.
let tile=0, cx0=128, cz0=128, ready=0;
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('gamerule randomtickspeed 0');
      d.runCommand('tickingarea remove_all');
      phase='tile';return;
    }
    if(phase==='clear'){
      if(now<ready)return;
      phase='tile';
    }
    if(phase==='tile'){
      if(tile===8){emit('DONE',{});phase='done';return;}
      cx0=128+(tile%4)*10;cz0=128+Math.floor(tile/4)*10;
      d.runCommand('tickingarea remove_all');
      const x1=(cx0-1)*16,z1=(cz0-1)*16,x2=(cx0+9)*16-1,z2=(cz0+9)*16-1;
      const added=d.runCommand(`tickingarea add ${x1} 150 ${z1} ${x2} 319 ${z2} vtSeed`);
      if(!added.successCount)throw Error('No ticking area: '+added.statusMessage);
      ready=now+120;cursor=0;phase='wait';return;
    }
    if(phase==='wait'){
      if(now<ready)return;
      for(const [x,z] of [[(cx0-1)*16,(cz0-1)*16],[(cx0+9)*16-1,(cz0+9)*16-1]])
        if(!d.getBlock({x,y:200,z}))return;
      phase='capture';
    }
    for(let n=0;n<2 && cursor<64;n++,cursor++){
      const cx=cx0+Math.floor(cursor/8),cz=cz0+cursor%8,trees={};
      for(const spec of specs)trees[spec.name]=capture(d,cx,cz,spec);
      let biome64,biomeY;
      try{biome64=d.getBiome({x:cx*16+8,y:64,z:cz*16+8}).id;
        biomeY=d.getBiome({x:cx*16+8,y:250,z:cz*16+8}).id;}
      catch(e){biome64='error:'+String(e);}
      emit('CHUNK',{cx,cz,trees,biome64,biomeY});
    }
    if(cursor===64){
      tile++;d.runCommand('tickingarea remove_all');ready=now+120;phase='clear';
    }
  }catch(e){emit('ERROR',{phase,tile,error:String(e),stack:String(e.stack)});phase='done';}
},1);
