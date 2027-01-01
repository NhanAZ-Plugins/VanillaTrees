import { system, world, BlockPermutation, ItemStack } from '@minecraft/server';

const d=()=>world.getDimension('overworld');
const jobs=['crimson_fungus','warped_fungus','red_mushroom','brown_mushroom']
  .map((plant,i)=>({plant,x:i*32,soil:['crimson_nylium','warped_nylium','mycelium','mycelium'][i]}));
const cases=['crimson_nylium','warped_nylium','dirt','mycelium','stone','podzol','soul_soil','farmland','stem_obstacle','side_obstacle'];
const set=(x,y,z,id)=>d().getBlock({x,y,z}).setType('minecraft:'+id);
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,index=0,active=[];

system.runInterval(()=>{
  try{
    if(phase==='done')return;
    if(phase==='init'){
      d().runCommand('tickingarea remove_all');
      d().runCommand('tickingarea add -16 80 -16 111 160 15 fungiRules');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';age=0;return;
    }
    if(phase==='wait'){if(++age>=100)phase='prepare';return;}
    if(phase==='prepare'){
      if(index>=cases.length){emit('DONE',{cases:cases.length});phase='done';return;}
      const test=cases[index];active=[];
      for(const j of jobs){
        const x=j.x,soil=test.endsWith('_obstacle')?j.soil:test;
        d().runCommand(`fill ${x-8} 100 -8 ${x+8} 125 8 air`);
        d().runCommand(`fill ${x-8} 99 -8 ${x+8} 99 8 ${soil}`);
        set(x,100,0,j.plant);
        if(test==='stem_obstacle')set(x,103,0,'stone');
        if(test==='side_obstacle')set(x-1,103,0,'stone');
        const disp=d().getBlock({x:x+1,y:100,z:0});
        disp.setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        disp.getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
        active.push({...j,test,attempts:0,initial:d().getBlock({x,y:100,z:0}).typeId});
      }
      phase='pulse';return;
    }
    if(phase==='pulse'){
      for(const j of active){set(j.x+2,100,0,'redstone_block');j.attempts++;}
      age=0;phase='inspect';return;
    }
    if(phase==='inspect'){
      if(++age<12)return;
      const retry=[];
      for(const j of active){
        set(j.x+2,100,0,'air');
        const origin=d().getBlock({x:j.x,y:100,z:0}).typeId;
        const grown=origin==='minecraft:crimson_stem'||origin==='minecraft:warped_stem'||origin==='minecraft:mushroom_stem';
        if(grown||j.attempts>=16||origin!=='minecraft:'+j.plant){
          const obstacle=j.test==='stem_obstacle'?d().getBlock({x:j.x,y:103,z:0}).typeId:
            j.test==='side_obstacle'?d().getBlock({x:j.x-1,y:103,z:0}).typeId:null;
          emit('RULE',{plant:j.plant,test:j.test,initial:j.initial,origin,grown,attempts:j.attempts,obstacle});
        }else retry.push(j);
      }
      active=retry;
      if(active.length)phase='pulse';else{index++;phase='prepare';}
    }
  }catch(e){emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
