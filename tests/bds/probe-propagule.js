import { system, world, ItemStack, BlockPermutation } from '@minecraft/server';

const d=()=>world.getDimension('overworld');
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
const set=(x,y,z,type)=>d().getBlock({x,y,z}).setType('minecraft:'+type);
let phase='init',age=0,plots=[];
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -16 80 -16 63 130 63 propagules');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';return;
    }
    if(phase==='wait') {if(++age>=100) phase='prepare';return;}
    if(phase==='prepare') {
      d().runCommand('fill -4 100 -4 52 102 48 air');
      for(let i=0;i<144;i++) {
        const x=(i%12)*4,z=Math.floor(i/12)*4,stage=i<120?Math.floor(i/24):null;
        if(stage===null) set(x,100,z,'mangrove_leaves');
        else {
          set(x,101,z,'mangrove_leaves');
          d().getBlock({x,y:100,z}).setPermutation(BlockPermutation.resolve('minecraft:mangrove_propagule',
            {hanging:true,propagule_stage:stage}));
        }
        d().getBlock({x:x+1,y:100,z}).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        d().getBlock({x:x+1,y:100,z}).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',2));
        plots.push({x,z,stage});
      }
      phase='pulse';return;
    }
    if(phase==='pulse') {for(const p of plots) set(p.x+2,100,p.z,'redstone_block');phase='inspect';age=0;return;}
    if(phase==='inspect') {
      if(++age<20) return;
      const counts={};
      for(const p of plots) {
        const b=d().getBlock({x:p.x,y:p.stage===null?99:100,z:p.z});
        const state=b.typeId==='minecraft:mangrove_propagule'?String(b.permutation.getState('propagule_stage')):b.typeId;
        const meal=d().getBlock({x:p.x+1,y:100,z:p.z}).getComponent('minecraft:inventory').container.getItem(0)?.amount??0;
        const key=String(p.stage);counts[key]??={states:{},consumed:0};
        counts[key].states[state]=(counts[key].states[state]??0)+1;counts[key].consumed+=2-meal;
      }
      emit('PROPAGULE',counts);emit('DONE',{});phase='done';
    }
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
