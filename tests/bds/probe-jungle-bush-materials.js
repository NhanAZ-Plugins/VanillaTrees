import { system, world, BlockVolume } from '@minecraft/server';

// Inspect actual block IDs after each isolated placement of the BDS feature.
const emit=(event,data)=>console.warn('VTBUSH '+event+' '+JSON.stringify(data));
let phase='init', start=0, index=0, placed=false;
system.runInterval(()=>{
  try {
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init') {
      d.runCommand('tickingarea remove_all'); d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -32 80 -32 31 160 31 vtBush').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(phase==='wait') { if(now-start>=100) phase='place'; return; }
    if(index===64) { emit('DONE',{count:index}); phase='done'; return; }
    if(phase==='place') {
      d.runCommand('fill -6 100 -6 6 115 6 air');
      d.runCommand('fill -6 99 -6 6 99 6 grass_block');
      placed=d.placeFeature('minecraft:jungle_bush_feature',{x:0,y:100,z:0},true);
      phase='capture'; return;
    }
    const counts={}, all=d.getBlocks(new BlockVolume({x:-6,y:100,z:-6},{x:6,y:115,z:6}),
      {excludeTypes:['minecraft:air']},true);
    for(const p of all.getBlockLocationIterator()) {
      const id=d.getBlock(p).typeId; counts[id]=(counts[id]??0)+1;
    }
    emit('TREE',{index,placed,counts}); index++; phase='place';
  } catch(e) { emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)}); phase='done'; }
},1);
