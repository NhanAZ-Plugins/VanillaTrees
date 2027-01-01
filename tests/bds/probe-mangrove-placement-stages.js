import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const soils=['grass_block','mud','clay','dirt_with_roots'];
const jobs=Array.from({length:4},(_,repeat)=>soils.flatMap(soil=>['placed','setType'].map(method=>({soil,method,repeat})))).flat();
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const players=[];
const emit=(event,row)=>console.warn('VTMANGROVE '+event+' '+JSON.stringify(row));
let phase='init',wave=0,cursor=0,start=0,plots=[];
const state=b=>({type:b.typeId,states:b.permutation.getAllStates()});
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtMangrove').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';}
    if(phase==='prepare'){
      if(wave*slots.length>=jobs.length){emit('DONE',{jobs:jobs.length});phase='done';return;}
      if(cursor===0)plots=[];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor],job=jobs[wave*slots.length+cursor];
        d.runCommand('fill '+(x-8)+' 100 '+(z-8)+' '+(x+8)+' 140 '+(z+8)+' air');
        d.runCommand('fill '+(x-8)+' 96 '+(z-8)+' '+(x+8)+' 99 '+(z+8)+' '+job.soil);
        d.getBlock({x:x+11,y:99,z}).setType('minecraft:stone');
        const loc={x:x+11.5,y:100,z:z+0.5};
        if(!players[cursor])players[cursor]=spawnSimulatedPlayer({...loc,dimension:d},'VTMang'+cursor,GameMode.survival);
        else players[cursor].teleport(loc,{dimension:d});
        if(job.method==='placed')players[cursor].useItemOnBlock(new ItemStack('minecraft:mangrove_propagule',1),{x,y:99,z},Direction.Up);
        else d.getBlock({x,y:100,z}).setType('minecraft:mangrove_propagule');
        plots.push({...job,x,z,slot:cursor,initial:state(d.getBlock({x,y:100,z})),actions:[]});
      }
      if(cursor===slots.length){start=now;phase='grow';}return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const p of plots){
        const b=d.getBlock({x:p.x,y:100,z:p.z});
        if(p.done || b.typeId!=='minecraft:mangrove_propagule'){p.done=true;continue;}
        if(age%16===p.slot && p.actions.length<32){
          const before=state(b),used=players[p.slot].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x:p.x,y:100,z:p.z},Direction.Up);
          p.actions.push({before,used,after:state(d.getBlock({x:p.x,y:100,z:p.z}))});
        }
      }
      if(plots.every(p=>p.done||p.actions.length>=32)||age>=530){
        for(const p of plots)emit('CASE',{...p,final:state(d.getBlock({x:p.x,y:100,z:p.z}))});
        wave++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);
