import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const species=['oak','spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','mangrove','azalea','flowering_azalea'];
const soils=['grass_block','dirt','coarse_dirt','rooted_dirt','podzol','mycelium','mud','moss_block','pale_moss_block',
  'farmland','clay','muddy_mangrove_roots','dirt_path','sand','stone','gravel','crimson_nylium','warped_nylium'];
const jobs=species.flatMap(s=>soils.flatMap(soil=>[0,1].map(repeat=>({s,soil,repeat}))));
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const plant=s=>'minecraft:'+(s==='azalea'||s==='flowering_azalea'?s:s==='mangrove'?'mangrove_propagule':s+'_sapling');
const players=[];
const emit=(event,row)=>console.warn('VTSOILPLACE '+event+' '+JSON.stringify(row));
let phase='init',wave=0,cursor=0,start=0,plots=[];
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtSoilPlace').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';}
    if(phase==='prepare'){
      if(wave*slots.length>=jobs.length){emit('DONE',{jobs:jobs.length});phase='done';return;}
      if(cursor===0)plots=[];
      for(let n=0;n<2 && cursor<slots.length; n++,cursor++){
        const job=jobs[wave*slots.length+cursor];if(!job)continue;
        const {x,z}=slots[cursor],{soil,s}=job;
        try{
          d.runCommand('fill '+(x-8)+' 100 '+(z-8)+' '+(x+8)+' 135 '+(z+8)+' air');
          d.runCommand('fill '+(x-2)+' 99 '+(z-2)+' '+(x+2)+' 99 '+(z+2)+' minecraft:'+soil);
          d.getBlock({x:x+11,y:99,z}).setType('minecraft:stone');
          const loc={x:x+11.5,y:100,z:z+0.5};
          if(!players[cursor])players[cursor]=spawnSimulatedPlayer({...loc,dimension:d},'VTPlace'+cursor,GameMode.survival);
          else players[cursor].teleport(loc,{dimension:d});
          const used=players[cursor].useItemOnBlock(new ItemStack(plant(s),1),{x,y:99,z},Direction.Up);
          const placed=d.getBlock({x,y:100,z}).typeId===plant(s);
          const p={...job,x,z,slot:cursor,used,placed,attempts:0,soilBefore:d.getBlock({x,y:99,z}).typeId};
          if(placed && (s==='dark_oak'||s==='pale_oak')){
            for(const [dx,dz] of [[1,0],[0,1],[1,1]])d.getBlock({x:x+dx,y:100,z:z+dz}).setType(plant(s));
          }
          plots.push(p);
        }catch(e){emit('CASE',{...job,error:String(e)});}
      }
      if(cursor===slots.length){start=now;phase='grow';}return;
    }
    if(phase==='grow'){
      const age=now-start;
      for(const p of plots){
        if(!p.placed||p.grown)continue;
        const b=d.getBlock({x:p.x,y:100,z:p.z});
        if(b.typeId!==plant(p.s)){p.grown=true;continue;}
        if(age%16===p.slot && p.attempts<12){
          players[p.slot].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x:p.x,y:100,z:p.z},Direction.Up);
          p.attempts++;
        }
      }
      if(age>=200){
        for(const p of plots){
          const final=d.getBlock({x:p.x,y:100,z:p.z}).typeId;
          emit('CASE',{...p,grown:p.grown||false,final,soilAfter:d.getBlock({x:p.x,y:99,z:p.z}).typeId});
        }
        wave++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);

