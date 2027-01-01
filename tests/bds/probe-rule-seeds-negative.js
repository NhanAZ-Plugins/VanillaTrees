import { system, world, BlockVolume } from '@minecraft/server';

const emit=(event,data)=>console.warn('VTSEED '+event+' '+JSON.stringify(data));
let phase='init', start=0;
system.runInterval(()=>{
  try {
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init') {
      d.runCommand('tickingarea remove_all');
      if(!d.runCommand('tickingarea add -2176 250 -2176 -2049 319 -2049 vtSeed').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(now-start<200) return;
    for(let cx=-136;cx<-128;cx++) for(let cz=-136;cz<-128;cz++) {
      const blocks=d.getBlocks(new BlockVolume({x:cx*16,y:300,z:cz*16},
        {x:cx*16+15,y:300,z:cz*16+15}),{includeTypes:['minecraft:gold_block']},true);
      const positions=[];
      for(const p of blocks.getBlockLocationIterator()) positions.push([p.x,p.z]);
      emit('CHUNK',{cx,cz,positions});
    }
    emit('DONE',{}); phase='done';
  } catch(e) { emit('ERROR',{phase,error:String(e),stack:String(e.stack)}); phase='done'; }
},1);
