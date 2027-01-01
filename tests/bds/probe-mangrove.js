import { system, world, ItemStack, BlockPermutation, BlockVolume } from '@minecraft/server';
const d=()=>world.getDimension('overworld');
let phase='init',age=0,round=0;
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');
      d().runCommand('tickingarea add -16 80 -16 127 160 15 mangroveProbe');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';age=0;return;
    }
    if(phase==='wait') {if(++age>100) phase='prepare';return;}
    if(phase==='prepare') {
      for(let i=0;i<5;i++) {
        const x=i*24;
        d().runCommand('fill '+(x-10)+' 100 -10 '+(x+10)+' 139 10 air');
        d().runCommand('fill '+(x-10)+' 92 -10 '+(x+10)+' 98 10 dirt');
        d().runCommand('fill '+(x-10)+' 99 -10 '+(x+10)+' 99 10 grass_block');
        d().getBlock({x,y:100,z:0}).setPermutation(BlockPermutation.resolve('minecraft:mangrove_propagule',
          {hanging:false,propagule_stage:i}));
        d().getBlock({x:x+1,y:100,z:0}).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        d().getBlock({x:x+1,y:100,z:0}).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
      }
      phase='pulse';return;
    }
    if(phase==='pulse') {
      for(let i=0;i<5;i++) d().getBlock({x:i*24+2,y:100,z:0}).setType('minecraft:redstone_block');
      phase='inspect';age=0;return;
    }
    if(phase==='inspect') {
      if(++age<20) return;
      const results=[];
      for(let i=0;i<5;i++) {
        const x=i*24,b=d().getBlock({x,y:100,z:0});
        const logs=d().getBlocks(new BlockVolume({x:x-10,y:100,z:-10},{x:x+10,y:139,z:10}),
          {includeTypes:['minecraft:mangrove_log']},true);
        results.push({initial:i,type:b.typeId,states:b.permutation.getAllStates(),logs:[...logs.getBlockLocationIterator()].length,
          meal:d().getBlock({x:x+1,y:100,z:0}).getComponent('minecraft:inventory').container.getItem(0)?.amount??0});
        d().getBlock({x:x+2,y:100,z:0}).setType('minecraft:air');
      }
      emit('MANGROVE',{round:++round,results});
      phase=round>=12?'done':'cooldown';age=0;
      if(phase==='done') emit('DONE',{});
      return;
    }
    if(phase==='cooldown' && ++age>=10) phase='pulse';
  } catch(e) {emit('ERROR',{error:String(e),stack:String(e.stack)});phase='done';}
},1);
