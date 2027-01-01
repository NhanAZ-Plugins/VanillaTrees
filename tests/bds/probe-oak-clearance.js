import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

// Each plot is reset between trials. A plot has its own simulated player.
const cases = [
  ['none', null], ['center2', [0,2,0]], ['east1', [1,1,0]],
  ['east2', [1,2,0]], ['west2', [-1,2,0]], ['south2', [0,2,1]],
  ['diagonal2', [1,2,1]], ['east3', [1,3,0]], ['east4', [1,4,0]],
  ['east5', [1,5,0]], ['two2', [2,2,0]], ['center5', [0,5,0]]
];
const slots = [-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const d = () => world.getDimension('overworld');
const emit = (event,row) => console.warn('VTOAK '+event+' '+JSON.stringify(row));
const players = [];
let phase='init', round=0, index=0, cursor=0, start=0, grown=[];

system.runInterval(()=>{
  try{
    const dim=d(), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init'){
      dim.runCommand('tickingarea remove_all');
      dim.runCommand('gamerule randomtickspeed 0');
      if(!dim.runCommand('tickingarea add -64 80 -64 63 145 63 vtOak').successCount) throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-start<100) return;
      phase='prepare';cursor=0;
    }
    if(phase==='prepare'){
      if(index===cases.length){emit('DONE',{rounds:4,plots:slots.length});phase='done';return;}
      if(cursor===0) grown=slots.map(()=>false);
      const [,stone]=cases[index];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        dim.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 124 ${z+7} air`);
        dim.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        dim.getBlock({x,y:100,z}).setType('minecraft:oak_sapling');
        if(stone) dim.getBlock({x:x+stone[0],y:100+stone[1],z:z+stone[2]}).setType('minecraft:stone');
        if(!players[cursor]){
          dim.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:dim},
            'VTOak'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const [i,{x,z}] of slots.entries()){
        if(grown[i]) continue;
        if(dim.getBlock({x,y:100,z}).typeId!=='minecraft:oak_sapling'){grown[i]=true;continue;}
        if(age%16===i) players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),
          {x,y:100,z},Direction.Up);
      }
      if(grown.every(Boolean)||age>=160){
        emit('CASE',{case:cases[index][0],round,total:slots.length,grown:grown.filter(Boolean).length,
          by_plot:grown.map(Number)});
        if(++round===4){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
