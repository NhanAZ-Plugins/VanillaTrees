import { system, world, GameMode, Direction, ItemStack, BlockVolume } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const cases=[['none',null],['east1',[1,2,0]],['east2',[2,2,0]],['center2',[0,2,0]]];
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const d=()=>world.getDimension('overworld');
const emit=(event,row)=>console.warn('VTOAKSTAGE '+event+' '+JSON.stringify(row));
const players=[];
let phase='init',index=0,round=0,cursor=0,start=0,plots=[];
function state(d,x,z){
  const b=d.getBlock({x,y:100,z});
  return b.typeId==='minecraft:oak_sapling' ? b.permutation.getAllStates() : null;
}
function wood(d,x,z){
  const logs=d.getBlocks(new BlockVolume({x:x-7,y:100,z:z-7},{x:x+7,y:125,z:z+7}),
    {includeTypes:['minecraft:oak_log']},true);
  let count=0,horizontal=0;
  for(const p of logs.getBlockLocationIterator()){
    ++count;
    if(d.getBlock(p).permutation.getAllStates().pillar_axis!=='y') ++horizontal;
  }
  return {count,horizontal};
}
system.runInterval(()=>{
  try{
    const dim=d(),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      dim.runCommand('tickingarea remove_all');
      dim.runCommand('gamerule randomtickspeed 0');
      if(!dim.runCommand('tickingarea add -64 80 -64 63 145 63 vtStage').successCount) throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-start<100)return;
      phase='prepare';cursor=0;
    }
    if(phase==='prepare'){
      if(index===cases.length){emit('DONE',{rounds:4,plots:slots.length});phase='done';return;}
      if(cursor===0)plots=slots.map(()=>({actions:[],growth:null,pending:false}));
      const [,stone]=cases[index];
      for(let n=0;n<2&&cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        dim.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 125 ${z+7} air`);
        dim.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        dim.getBlock({x,y:100,z}).setType('minecraft:oak_sapling');
        if(stone)dim.getBlock({x:x+stone[0],y:100+stone[1],z:z+stone[2]}).setType('minecraft:stone');
        if(!players[cursor]){
          dim.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:dim},
            'VTStage'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const [i,{x,z}] of slots.entries()){
        const p=plots[i];
        if(p.growth)continue;
        const current=state(dim,x,z);
        if(current===null){p.growth=wood(dim,x,z);p.pending=false;continue;}
        if(p.pending){p.actions[p.actions.length-1].after=current;p.pending=false;}
        if(age%16===i && age>0){
          const used=players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
          p.actions.push({before:current,used});p.pending=true;
        }
      }
      if(plots.every(p=>p.growth)||age>=161){
        emit('CASE',{case:cases[index][0],round,plots});
        if(++round===4){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
