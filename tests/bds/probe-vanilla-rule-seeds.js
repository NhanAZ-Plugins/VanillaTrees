import { system, world, BlockVolume } from '@minecraft/server';

const emit=(event,data)=>console.warn('VTSEED '+event+' '+JSON.stringify(data));
let phase='init', start=0;
system.runInterval(()=>{
  try {
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init') {
      d.runCommand('tickingarea remove_all');
      if(!d.runCommand('tickingarea add 2048 250 2048 2175 319 2175 vtSeed').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(now-start<200) return;
    for(let cx=128;cx<136;cx++) for(let cz=128;cz<136;cz++) {
      const positions={};
      for(const y of [290,300,310]) {
        const blocks=d.getBlocks(new BlockVolume({x:cx*16,y,z:cz*16},
          {x:cx*16+15,y,z:cz*16+15}),{includeTypes:['minecraft:gold_block']},true);
        positions[y]=[];
        for(const p of blocks.getBlockLocationIterator()) positions[y].push([p.x,p.z]);
      }
      emit('CHUNK',{cx,cz,positions});
    }
    emit('DONE',{}); phase='done';
  } catch(e) { emit('ERROR',{phase,error:String(e),stack:String(e.stack)}); phase='done'; }
},1);
