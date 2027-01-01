import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const cases=[['none',null],['east2y5',[2,5,0]],['east2y8',[2,8,0]],['center8',[0,8,0]]];
const jobs=['spruce','birch','jungle'].flatMap(s=>cases.map(([name,stone])=>({s,name,stone})));
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const players=[];
const emit=(event,row)=>console.warn('VTSTAGE '+event+' '+JSON.stringify(row));
let phase='init',index=0,round=0,cursor=0,start=0,plots=[];

system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtStages').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';cursor=0;}
    if(phase==='prepare'){
      if(index===jobs.length){emit('DONE',{rounds:4,plots:slots.length});phase='done';return;}
      if(cursor===0)plots=slots.map(()=>({actions:[],grown:false,pending:false}));
      const {s,stone}=jobs[index];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        d.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 140 ${z+7} air`);
        d.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        d.getBlock({x,y:100,z}).setType('minecraft:'+s+'_sapling');
        if(stone)d.getBlock({x:x+stone[0],y:100+stone[1],z:z+stone[2]}).setType('minecraft:stone');
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:d},'VTSingleStage'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}return;
    }
    if(phase==='grow'){
      const {s,name}=jobs[index],age=now-start;
      for(const [i,{x,z}] of slots.entries()){
        const p=plots[i],b=d.getBlock({x,y:100,z});
        if(p.grown)continue;
        if(b.typeId!=='minecraft:'+s+'_sapling'){
          p.grown=true;p.base=b.typeId;p.pending=false;continue;
        }
        const state=b.permutation.getAllStates();
        if(p.pending){p.actions[p.actions.length-1].after=state;p.pending=false;}
        if(age>0 && age%4===i%4 && p.actions.length<24){
          const used=players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
          p.actions.push({before:state,used});p.pending=true;
        }
      }
      if(plots.every(p=>p.grown)||age>=100){
        emit('CASE',{s,case:name,round,plots});
        if(++round===4){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
