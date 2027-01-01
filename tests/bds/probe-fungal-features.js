import { system, world, BlockVolume } from '@minecraft/server';
const names=['crimson_fungus_feature','warped_fungus_feature','huge_red_mushroom_feature',
  'huge_brown_mushroom_feature','chorus_plant_feature','chorus_flower_feature','chorus_plant','huge_mushroom_feature'];
const d=()=>world.getDimension('overworld');
let i=0,age=0,phase=0;
system.runInterval(()=>{
  try {
    if(phase===9)return;
    if(phase===0) {d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -32 80 -32 31 160 31 fungiProbe');phase=1;return;}
    if(phase===1) {if(++age<80)return;phase=2;return;}
    if(i>=names.length){console.warn('FUNGI DONE {}');phase=9;return;}
    if(phase===2){
      d().runCommand('fill -12 100 -12 12 139 12 air');
      d().runCommand('fill -12 99 -12 12 99 12 '+(i===0?'crimson_nylium':i===1?'warped_nylium':i===4||i===5||i===6?'end_stone':'mycelium'));
      let placed=false,error='';
      try {placed=d().placeFeature('minecraft:'+names[i],{x:0,y:100,z:0},true);}catch(e){error=String(e);}
      console.warn('FUNGI FEATURE '+JSON.stringify({name:names[i],placed,error}));phase=3;return;
    }
    if(phase===3){
      const counts={},states={};
      const all=d().getBlocks(new BlockVolume({x:-12,y:100,z:-12},{x:12,y:139,z:12}),{excludeTypes:['minecraft:air']},true);
      for(const p of all.getBlockLocationIterator()){
        const b=d().getBlock(p);counts[b.typeId]=(counts[b.typeId]??0)+1;
        if(!states[b.typeId]) states[b.typeId]=b.permutation.getAllStates();
      }
      console.warn('FUNGI BLOCKS '+JSON.stringify({name:names[i],counts,states}));i++;phase=2;
    }
  }catch(e){console.warn('FUNGI ERROR '+String(e)+' '+String(e.stack));phase=9;}
},1);
