import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { variants, sapling } from './native-capture.js';

const emit=(event,data)=>console.warn('VTBEH '+event+' '+JSON.stringify(data));
const cases=['none','center_stone','side_stone','same','other','log','leaves','far_stone'];
const jobs=[...variants,['flowering_azalea',1]].flatMap(([s,w])=>cases.map(c=>({s,w,c})));
const slots=[-48,-16,16,48], repeats=8;
const d=()=>world.getDimension('overworld');
const set=(x,y,z,t)=>d().getBlock({x,y,z}).setType('minecraft:'+t);
let phase='init', job=0, cursor=0, tick=0, plots=[];
const players=new Map();
function meal(p,index){
  let player=players.get(index);
  if(!player){
    set(p.x,99,p.z+13,'stone');
    player=spawnSimulatedPlayer({x:p.x+0.5,y:100,z:p.z+13.5,dimension:d()},
      'VTBehavior'+index,GameMode.survival);
    players.set(index,player);
  }
  player.useItemOnBlock(new ItemStack('minecraft:bone_meal',1),
    {x:p.x,y:100,z:p.z},Direction.Up);
}

system.runInterval(()=>{
  try{
    const dim=d(), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init'){
      dim.runCommand('tickingarea remove_all');
      dim.runCommand('gamerule randomtickspeed 0');
      dim.runCommand('gamerule dodaylightcycle false');
      if(!dim.runCommand('tickingarea add -64 80 -64 63 145 63 vtBehavior').successCount) throw Error('No ticking area');
      tick=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-tick<100) return;
      for(const x of [-64,63]) for(const z of [-64,63]) if(!dim.getBlock({x,y:100,z})) return;
      phase='prepare';cursor=0;
    }
    if(phase==='prepare'){
      if(job===jobs.length){emit('DONE',{jobs:job,repeats});phase='done';return;}
      if(cursor===0) plots=Array.from({length:repeats},(_,i)=>({x:slots[Math.floor(i/4)],z:slots[i%4],grown:false}));
      const {s,w,c}=jobs[job];
      for(let n=0;n<2 && cursor<plots.length;n++,cursor++){
        const {x,z}=plots[cursor];
        dim.runCommand(`fill ${x-10} 100 ${z-10} ${x+10} 130 ${z+10} air`);
        dim.runCommand(`fill ${x-10} 99 ${z-10} ${x+10} 99 ${z+10} grass_block`);
        for(let dx=0;dx<w;dx++) for(let dz=0;dz<w;dz++) set(x+dx,100,z+dz,sapling(s).slice(10));
        if(c==='center_stone') set(x,102,z,'stone');
        if(c==='side_stone') set(x+w,102,z,'stone');
        if(c==='far_stone') set(x+w+2,102,z,'stone');
        if(c==='same') set(x+w,100,z,sapling(s).slice(10));
        if(c==='other') set(x+w,100,z,sapling(s==='birch'?'oak':'birch').slice(10));
        if(c==='log') set(x+w,100,z,'oak_log');
        if(c==='leaves') set(x+w,100,z,'oak_leaves');
      }
      if(cursor===plots.length){tick=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-tick,{s,w,c}=jobs[job];
      for(const [index,p] of plots.entries()){
        if(p.grown) continue;
        if(dim.getBlock({x:p.x,y:100,z:p.z}).typeId!==sapling(s)){p.grown=true;continue;}
        if(age%10===index%10) meal(p,index);
      }
      if(plots.every(p=>p.grown)||age>=130){
        emit('CASE',{s,w,c,total:plots.length,grown:plots.filter(p=>p.grown).length,attempts:Math.floor(age/10)});
        job++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,job,error:String(e),stack:String(e.stack)});phase='done';}
},1);
