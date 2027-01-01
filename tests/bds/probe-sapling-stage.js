import { system, world, ItemStack, BlockPermutation } from '@minecraft/server';

const d=()=>world.getDimension('overworld');
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,plots=[];
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -8 80 -8 127 150 127 saplingStages');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';return;
    }
    if(phase==='wait') {if(++age>=100) phase='prepare';return;}
    if(phase==='prepare') {
      for(let i=0;i<64;i++) {
        const x=(i%8)*16,z=Math.floor(i/8)*16,ready=i>=32;
        d().runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 130 ${z+7} air`);
        d().runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        d().getBlock({x,y:100,z}).setPermutation(BlockPermutation.resolve('minecraft:oak_sapling',{age_bit:ready}));
        d().getBlock({x:x+1,y:100,z}).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        d().getBlock({x:x+1,y:100,z}).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',2));
        plots.push({x,z,ready});
      }
      phase='pulse';return;
    }
    if(phase==='pulse') {for(const p of plots) d().getBlock({x:p.x+2,y:100,z:p.z}).setType('minecraft:redstone_block');phase='inspect';age=0;return;}
    if(phase==='inspect') {
      if(++age<20) return;
      const counts={};
      for(const p of plots) {
        const b=d().getBlock({x:p.x,y:100,z:p.z}),state=b.typeId==='minecraft:oak_sapling'?String(b.permutation.getState('age_bit')):b.typeId;
        const key=String(p.ready);counts[key]??={states:{},consumed:0};
        counts[key].states[state]=(counts[key].states[state]??0)+1;
        counts[key].consumed+=2-(d().getBlock({x:p.x+1,y:100,z:p.z}).getComponent('minecraft:inventory').container.getItem(0)?.amount??0);
      }
      emit('SAPLING_STAGE',counts);emit('DONE',{});phase='done';
    }
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
