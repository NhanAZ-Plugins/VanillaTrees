import { system, world, GameMode, Direction, ItemStack, BlockVolume } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const cases=[['none',null],['side_dirt',[1,2,0,'dirt']],['center_dirt',[0,2,0,'dirt']],
  ['side_grass',[1,2,0,'grass_block']],['outer_dirt',[2,5,0,'dirt']],['side_clay',[1,2,0,'clay']],
  ['side_water',[1,2,0,'water']],['side_snow',[1,2,0,'snow_layer']],
  ['side_leaves',[1,2,0,'oak_leaves']],['side_log',[1,2,0,'oak_log']]];
const jobs=['oak','birch','acacia','azalea','mangrove'].flatMap(s=>cases.map(([name,block])=>({s,name,block})));
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const sapling=s=>'minecraft:'+(s==='azalea'?'azalea':s==='mangrove'?'mangrove_propagule':s+'_sapling');
const log=s=>'minecraft:'+(s==='azalea'?'oak':s)+'_log';
const emit=(event,row)=>console.warn('VTGROWTHSOIL '+event+' '+JSON.stringify(row));
const players=[];
let phase='init',index=0,round=0,cursor=0,start=0,done=[];

system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtSoil').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';cursor=0;}
    if(phase==='prepare'){
      if(index===jobs.length){emit('DONE',{rounds:2,plots:slots.length});phase='done';return;}
      if(cursor===0)done=slots.map(()=>false);
      const {s,block}=jobs[index];
      for(let n=0;n<2 && cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        d.runCommand(`fill ${x-9} 100 ${z-9} ${x+9} 140 ${z+9} air`);
        d.runCommand(`fill ${x-9} 99 ${z-9} ${x+9} 99 ${z+9} grass_block`);
        d.getBlock({x,y:100,z}).setType(sapling(s));
        if(block){const [dx,dy,dz,type]=block;d.getBlock({x:x+dx,y:100+dy,z:z+dz}).setType('minecraft:'+type);}
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+11}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+11.5,dimension:d},'VTSoil'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}return;
    }
    if(phase==='grow'){
      const age=now-start,{s,block,name}=jobs[index];
      for(const [i,{x,z}] of slots.entries()){
        if(done[i])continue;
        if(d.getBlock({x,y:100,z}).typeId!==sapling(s)){done[i]=true;continue;}
        if(age%16===i)players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x,y:100,z},Direction.Up);
      }
      if(done.every(Boolean)||age>=161){
        const plots=slots.map(({x,z},i)=>{
          const logs=d.getBlocks(new BlockVolume({x:x-8,y:100,z:z-8},{x:x+8,y:135,z:z+8}),{includeTypes:[log(s)]},true);
          let count=0;
          for(const p of logs.getBlockLocationIterator()){
            if(block && block[3]==='oak_log' && p.x===x+block[0] && p.y===100+block[1] && p.z===z+block[2])continue;
            ++count;
          }
          const obstacle=block?d.getBlock({x:x+block[0],y:100+block[1],z:z+block[2]}).typeId:null;
          return {removed:done[i],logs:count,obstacle};
        });
        emit('CASE',{s,case:name,round,plots});
        if(++round===2){round=0;index++;}cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
