import { system, world, GameMode, Direction, ItemStack, BlockVolume } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const cases=[{soil:'grass_block',depth:1},...['mud','clay','moss_block'].flatMap(soil=>[1,4,16].map(depth=>({soil,depth})))];
const jobs=Array.from({length:16},(_,repeat)=>cases.map(c=>({...c,repeat}))).flat();
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const players=[],emit=(event,row)=>console.warn('VTMANGROVE '+event+' '+JSON.stringify(row));
let phase='init',wave=0,cursor=0,start=0,plots=[];
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 75 -64 63 145 63 vtRootDepth').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';}
    if(phase==='prepare'){
      if(wave*slots.length>=jobs.length){emit('DONE',{jobs:jobs.length});phase='done';return;}
      if(cursor===0)plots=[];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const job=jobs[wave*slots.length+cursor];if(!job)continue;
        const {x,z}=slots[cursor];
        const fill=(y1,y2,block)=>d.runCommand('fill '+(x-8)+' '+y1+' '+(z-8)+' '+(x+8)+' '+y2+' '+(z+8)+' '+block);
        fill(100,140,'air');fill(80,99,'dirt');fill(100-job.depth,99,job.soil);
        d.getBlock({x:x+11,y:99,z}).setType('minecraft:stone');
        const loc={x:x+11.5,y:100,z:z+0.5};
        if(!players[cursor])players[cursor]=spawnSimulatedPlayer({...loc,dimension:d},'VTDepth'+cursor,GameMode.survival);
        else players[cursor].teleport(loc,{dimension:d});
        d.getBlock({x,y:100,z}).setType('minecraft:mangrove_propagule');
        plots.push({...job,x,z,slot:cursor,attempts:0});
      }
      if(cursor===slots.length){start=now;phase='grow';}return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const p of plots){
        if(p.done)continue;
        const b=d.getBlock({x:p.x,y:100,z:p.z});
        if(b.typeId!=='minecraft:mangrove_propagule'){p.done=true;continue;}
        if(age%16===p.slot && p.attempts<24){
          players[p.slot].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x:p.x,y:100,z:p.z},Direction.Up);p.attempts++;
        }
      }
      if(plots.every(p=>p.done||p.attempts>=24)||age>=400){
        for(const p of plots){
          const logs=d.getBlocks(new BlockVolume({x:p.x-8,y:100,z:p.z-8},{x:p.x+8,y:140,z:p.z+8}),
            {includeTypes:['minecraft:mangrove_log']},true).getBlockLocationIterator();
          let count=0;for(const unused of logs)count++;
          emit('CASE',{...p,logs:count,final:d.getBlock({x:p.x,y:100,z:p.z}).typeId});
        }
        wave++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);
