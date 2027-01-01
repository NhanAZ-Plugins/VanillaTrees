import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const jobs=[['dark_oak','single'],['pale_oak','single'],['dark_oak','group'],['pale_oak','group'],
  ['dark_oak','blocked'],['pale_oak','blocked'],['oak','blocked'],['oak','open'],['azalea','open']];
const slots=Array.from({length:jobs.length},(_,i)=>({x:(i%3-1)*32,z:(Math.floor(i/3)-1)*32}));
const players=[];
const emit=(event,row)=>console.warn('VTMEAL '+event+' '+JSON.stringify(row));
let phase='init',round=0,cursor=0,start=0,plots=[];
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtMeal').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';}
    if(phase==='prepare'){
      if(round===3){emit('DONE',{rounds:3});phase='done';return;}
      if(cursor===0)plots=jobs.map(()=>({actions:[]}));
      if(cursor<slots.length){
        const {x,z}=slots[cursor], [s,c]=jobs[cursor],id='minecraft:'+(s==='azalea'?s:s+'_sapling');
        d.runCommand(`fill ${x-8} 100 ${z-8} ${x+8} 135 ${z+8} air`);
        d.runCommand(`fill ${x-8} 99 ${z-8} ${x+8} 99 ${z+8} grass_block`);
        const w=(c==='group'||(c==='blocked' && (s==='dark_oak'||s==='pale_oak')))?2:1;
        for(let dx=0;dx<w;dx++)for(let dz=0;dz<w;dz++)d.getBlock({x:x+dx,y:100,z:z+dz}).setType(id);
        if(c==='blocked')d.getBlock({x,y:102,z}).setType('minecraft:stone');
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:d},'VTMeal'+cursor,GameMode.survival);
        }
        cursor++;return;
      }
      start=now;phase='grow';return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const [i,{x,z}] of slots.entries()){
        const p=plots[i],[s]=jobs[i],b=d.getBlock({x,y:100,z}),id='minecraft:'+(s==='azalea'?s:s+'_sapling');
        if(b.typeId!==id)continue;
        if(age>0 && age%16===i){
          const before=b.permutation.getAllStates();
          const used=players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
          p.actions.push({before,used});
        }
      }
      if(age>=97){
        for(let i=0;i<jobs.length;i++){
          const {x,z}=slots[i], [s,c]=jobs[i];
          emit('CASE',{s,case:c,round,actions:plots[i].actions,final:d.getBlock({x,y:100,z}).typeId});
        }
        round++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
