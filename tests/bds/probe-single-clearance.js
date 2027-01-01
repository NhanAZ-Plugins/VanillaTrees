import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { sapling } from './native-capture.js';

const cases=[
  ['none',null],['center2',[0,2,0]],['east1y2',[1,2,0]],['west1y2',[-1,2,0]],
  ['east2y2',[2,2,0]],['east2y5',[2,5,0]],['east2y8',[2,8,0]],
  ['center5',[0,5,0]],['center8',[0,8,0]],['base_west',[-1,0,0]],['base_east',[1,0,0]]
];
const jobs=['spruce','birch','jungle','acacia','cherry','poplar','mangrove','azalea','flowering_azalea']
  .flatMap(s=>cases.map(([name,stone])=>({s,name,stone})));
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const dim=()=>world.getDimension('overworld');
const emit=(event,row)=>console.warn('VTSINGLE '+event+' '+JSON.stringify(row));
const players=[];
let phase='init',index=0,round=0,cursor=0,start=0,grown=[];
system.runInterval(()=>{
  try{
    const d=dim(),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtSingle').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';cursor=0;}
    if(phase==='prepare'){
      if(index===jobs.length){emit('DONE',{rounds:2,plots:slots.length});phase='done';return;}
      if(cursor===0)grown=slots.map(()=>false);
      const {s,stone}=jobs[index];
      for(let n=0;n<2&&cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        d.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 140 ${z+7} air`);
        d.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        d.getBlock({x,y:100,z}).setType(sapling(s));
        if(stone)d.getBlock({x:x+stone[0],y:100+stone[1],z:z+stone[2]}).setType('minecraft:stone');
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:d},
            'VTSingle'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-start,{s,name}=jobs[index];
      for(const [i,{x,z}] of slots.entries()){
        if(grown[i])continue;
        if(d.getBlock({x,y:100,z}).typeId!==sapling(s)){grown[i]=true;continue;}
        if(age%16===i)players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
      }
      if(grown.every(Boolean)||age>=161){
        const ground=slots.map(({x,z})=>d.getBlock({x,y:99,z}).typeId);
        emit('CASE',{s,case:name,round,total:slots.length,grown:grown.filter(Boolean).length,by_plot:grown.map(Number),ground});
        if(++round===2){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
