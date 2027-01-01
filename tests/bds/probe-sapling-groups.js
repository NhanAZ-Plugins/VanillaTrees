import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';

const cases=[
  ['corner00',[[0,0],[1,0],[0,1],[1,1]],[0,0]],
  ['corner10',[[0,0],[1,0],[0,1],[1,1]],[1,0]],
  ['corner01',[[0,0],[1,0],[0,1],[1,1]],[0,1]],
  ['corner11',[[0,0],[1,0],[0,1],[1,1]],[1,1]],
  ['missing',[[0,0],[1,0],[0,1]],[0,0]],
  ['line',[[0,0],[1,0]],[0,0]], ['diagonal',[[0,0],[1,1]],[0,0]],
  ['mixed',[[0,0],[1,0],[0,1],[1,1]],[0,0],'mixed'],
  ['overlap',[[0,0],[1,0],[2,0],[0,1],[1,1],[2,1]],[1,0]],
  ['square3',Array.from({length:9},(_,i)=>[i%3,Math.floor(i/3)]),[1,1]],
  ['stone_other',[[0,0],[1,0],[0,1],[1,1]],[0,0],'stone'],
  ['stone_trigger',[[0,0],[1,0],[0,1],[1,1]],[0,0],'trigger']
];
const jobs=['spruce','jungle','dark_oak','pale_oak'].flatMap(s=>cases.map(([name,plants,target,soil])=>({s,name,plants,target,soil})));
const slots=[-48,-16,16,48].flatMap(x=>[-48,-16,16,48].map(z=>({x,z})));
const dim=()=>world.getDimension('overworld');
const emit=(event,row)=>console.warn('VTGROUP '+event+' '+JSON.stringify(row));
const players=[];
let phase='init',index=0,round=0,cursor=0,start=0,plots=[];
system.runInterval(()=>{
  try{
    const d=dim(),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add -64 80 -64 63 145 63 vtGroups').successCount)throw Error('No ticking area');
      start=now;phase='wait';return;
    }
    if(phase==='wait'){if(now-start<100)return;phase='prepare';cursor=0;}
    if(phase==='prepare'){
      if(index===jobs.length){emit('DONE',{rounds:2,plots:slots.length});phase='done';return;}
      if(cursor===0)plots=slots.map(()=>({grown:false,initial:[]}));
      const j=jobs[index];
      for(let n=0;n<2&&cursor<slots.length;n++,cursor++){
        const {x,z}=slots[cursor];
        d.runCommand(`fill ${x-7} 100 ${z-7} ${x+7} 130 ${z+7} air`);
        d.runCommand(`fill ${x-7} 99 ${z-7} ${x+7} 99 ${z+7} grass_block`);
        if(j.soil==='stone')d.getBlock({x:x+1,y:99,z:z+1}).setType('minecraft:stone');
        if(j.soil==='trigger')d.getBlock({x,y:99,z}).setType('minecraft:stone');
        for(const [dx,dz] of j.plants){
          const type=j.soil==='mixed'&&dx===1&&dz===1?'birch':j.s;
          d.getBlock({x:x+dx,y:100,z:z+dz}).setType('minecraft:'+type+'_sapling');
        }
        const [tx,tz]=j.target;
        plots[cursor].initial=j.plants.map(([dx,dz])=>d.getBlock({x:x+dx,y:100,z:z+dz}).typeId);
        if(!players[cursor]){
          d.getBlock({x,y:99,z:z+10}).setType('minecraft:stone');
          players[cursor]=spawnSimulatedPlayer({x:x+0.5,y:100,z:z+10.5,dimension:d},'VTGroup'+cursor,GameMode.survival);
        }
      }
      if(cursor===slots.length){start=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-start,j=jobs[index],[tx,tz]=j.target;
      for(const [i,{x,z}] of slots.entries()){
        if(plots[i].grown)continue;
        if(d.getBlock({x:x+tx,y:100,z:z+tz}).typeId!=='minecraft:'+j.s+'_sapling'){plots[i].grown=true;continue;}
        if(age%16===i)players[i].useItemOnBlock(new ItemStack('minecraft:bone_meal',1),{x:x+tx,y:100,z:z+tz},Direction.Up);
      }
      if(plots.every(p=>p.grown)||age>=161){
        const results=slots.map(({x,z},i)=>{
          const logs=[];
          for(let dx=-1;dx<=3;dx++)for(let dz=-1;dz<=3;dz++)
            if(d.getBlock({x:x+dx,y:100,z:z+dz}).typeId==='minecraft:'+j.s+'_log')logs.push([dx,dz]);
          return {...plots[i],base_logs:logs};
        });
        emit('CASE',{s:j.s,case:j.name,round,results});
        if(++round===2){round=0;index++;}
        cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,index,round,error:String(e),stack:String(e.stack)});phase='done';}
},1);
