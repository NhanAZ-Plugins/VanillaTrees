import { system, world } from '@minecraft/server';
import { snapshot } from './native-capture.js';

// Explicit feature placements at fixed positions, interleaved with other calls.
// This API may use a different random stream from terrain generation.
const features = [['oak','oak_tree_feature'],['birch','birch_tree_feature'],
  ['azalea','azalea_tree_feature'],['cherry','cherry_tree_feature'],['mangrove','mangrove_tree_feature']];
const plots = [{x:0,z:0},{x:48,z:0},{x:0,z:48}];
const emit=(event,row)=>console.warn('VTFREPEAT '+event+' '+JSON.stringify(row));
let phase='init', start=0, index=0, placed=false;

system.runInterval(()=>{
  try {
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init') {
      d.runCommand('tickingarea remove_all'); d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -32 80 -32 80 160 80 vtRepeat').successCount) throw Error('No ticking area');
      start=now; phase='wait'; return;
    }
    if(phase==='wait') { if(now-start>=100) phase='place'; return; }
    const round=Math.floor(index/(features.length*plots.length));
    if(round===32) { emit('DONE',{count:index});phase='done';return; }
    const [species,feature]=features[Math.floor(index/plots.length)%features.length];
    const slot=index%plots.length, p=plots[slot];
    if(phase==='place') {
      for(let y=100;y<=151;y+=20)
        d.runCommand(`fill ${p.x-18} ${y} ${p.z-18} ${p.x+18} ${Math.min(151,y+19)} ${p.z+18} air`);
      d.runCommand(`fill ${p.x-18} 92 ${p.z-18} ${p.x+18} 98 ${p.z+18} dirt`);
      d.runCommand(`fill ${p.x-18} 99 ${p.z-18} ${p.x+18} 99 ${p.z+18} grass_block`);
      try { placed=d.placeFeature('minecraft:'+feature,{x:p.x,y:100,z:p.z},true); }
      catch(e) { placed=false;emit('CASE',{feature,round,slot,error:String(e)}); }
      phase='capture'; return;
    }
    const result=snapshot(p,species,false,false,true);
    emit('TREE',{species,feature,round,slot,plot:[p.x,100,p.z],placed,
      logs:result.logs,boundary:result.boundary,shape:result.shape});
    index++; phase='place';
  } catch(e) {emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)});phase='done';}
},1);
