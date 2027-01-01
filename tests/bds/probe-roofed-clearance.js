import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

// Coordinates are relative to the northwest sapling in the 2x2 group.
const cases = [
  ['none',null], ['center2',[0,2,0]], ['inside2',[1,2,1]],
  ['east1',[2,1,0]], ['east2',[2,2,0]], ['west2',[-1,2,0]],
  ['south2',[0,2,2]], ['north2',[0,2,-1]], ['diagonal2',[2,2,2]],
  ['east4',[2,4,0]], ['east6',[2,6,0]], ['east8',[2,8,0]],
  ['two4',[3,4,0]], ['center6',[0,6,0]], ['center9',[0,9,0]]
];
const jobs = ['dark_oak','pale_oak'].flatMap(s=>cases.map(([name,stone])=>({s,name,stone})));
const slots = [-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const dim = () => world.getDimension('overworld');
const emit = (event,row) => console.warn('VTROOF '+event+' '+JSON.stringify(row));
const players=[];
let phase='init', round=0, index=0, cursor=0, start=0, grown=[];

system.runInterval(()=>{
  try{
    const d=dim(), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');
      d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtRoof').successCount) throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-start<100) return;
      phase='prepare';cursor=0;
    }
    if(phase==='prepare'){
      if(index===jobs.length){emit('DONE',{rounds:2,plots:slots.length});phase='done';return;}
      if(cursor===0) grown=slots.map(()=>false);
      const {s,stone}=jobs[index];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        d.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 130 ${z+7} air`);
        d.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        for(let dx=0;dx<2;dx++) for(let dz=0;dz<2;dz++)
          d.getBlock({x:x+dx,y:100,z:z+dz}).setType('minecraft:'+s+'_sapling');
        if(stone) d.getBlock({x:x+stone[0],y:100+stone[1],z:z+stone[2]}).setType('minecraft:stone');
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:d},
            'VTRoof'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-start, {s,name,stone}=jobs[index];
      for(const [i,{x,z}] of slots.entries()){
        if(grown[i]) continue;
        if(d.getBlock({x,y:100,z}).typeId!=='minecraft:'+s+'_sapling'){grown[i]=true;continue;}
        if(age%16===i) players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
      }
      if(grown.every(Boolean)||age>=160){
        const stoneKept=stone ? slots.map(({x,z})=>Number(d.getBlock({
          x:x+stone[0],y:100+stone[1],z:z+stone[2]}).typeId==='minecraft:stone')) : null;
        emit('CASE',{s,case:name,round,total:slots.length,grown:grown.filter(Boolean).length,
          by_plot:grown.map(Number),stone_kept:stoneKept});
        if(++round===2){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
