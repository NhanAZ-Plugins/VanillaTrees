import { system, world, GameMode, Direction, ItemStack, BlockVolume } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { prepare, grown, snapshot, remember } from './native-capture.js';

const cases=[['none',null,0],['dandelion','dandelion',0],['cherry_leaves','cherry_leaves',0],
  ['mangrove_propagule','mangrove_propagule',0],['spore_blossom','spore_blossom',0],
  ['chorus_flower','chorus_flower',0],['flowering_azalea','flowering_azalea',0],
  ['wildflowers','wildflowers',0],['pink_petals','pink_petals',0],['cactus_flower','cactus_flower',0]];
const slots=[2052,2090,2128,2166], players=new Map();
const emit=(event,data)=>console.warn('VTSAP '+event+' '+JSON.stringify(data));
let phase='init',tick=0,wave=0,index=0,plots=[];
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      d.runCommand('gamerule dodaylightcycle false');d.runCommand('time set day');
      if(!d.runCommand('tickingarea add 2032 80 2032 2191 160 2191 vtFlowers').successCount)throw Error('No ticking area');
      tick=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-tick<100)return;
      for(const x of [2032,2191])for(const z of [2032,2191])if(!d.getBlock({x,y:100,z}))return;
      phase='prepare';
    }
    if(phase==='prepare'){
      if(wave===32){emit('DONE',{wave});phase='done';return;}
      if(index===0)plots=Array.from({length:16},(_,i)=>{
        const [name,flower,height]=cases[(i+wave*16)%cases.length];
        return {variant:['birch',1],mode:name,flower,height,round:wave,slot:i,
          x:slots[Math.floor(i/4)],y:100,z:slots[i%4],attempts:0};
      });
      for(let n=0;n<2 && index<plots.length;n++,index++){
        const p=plots[index];prepare(p,'birch',1,'natural');
        if(p.flower){
          const fx=p.x+2,fz=p.z+2,fy=100+p.height;
          // Give the test flower a grass support and open sky, including below the sapling.
          for(let y=Math.min(fy,100);y<Math.max(fy,100)+1;y++)
            d.getBlock({x:fx,y,z:fz}).setType('minecraft:air');
          d.getBlock({x:fx,y:fy-1,z:fz}).setType('minecraft:grass_block');
          try{
            d.getBlock({x:fx,y:fy,z:fz}).setType('minecraft:'+p.flower);
            p.flowerPlaced=d.getBlock({x:fx,y:fy,z:fz}).typeId;
          }catch(e){p.unavailable=String(e);}

        }
        const loc={x:p.x+10.5,y:100,z:p.z+10.5};
        if(!players.has(p.slot))players.set(p.slot,spawnSimulatedPlayer({...loc,dimension:d},'VTFlower'+p.slot,GameMode.survival));
        else players.get(p.slot).teleport(loc,{dimension:d});
      }
      if(index===plots.length){index=0;tick=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-tick;
      for(const p of plots){
        if(p.status)continue;
        if(p.unavailable){p.status='unavailable';emit('TREE',p);continue;}
        if(p.flower && !p.flowerChecked){
          p.flowerChecked=true;
          p.flowerAtGrowth=d.getBlock({x:p.x+2,y:100+p.height,z:p.z+2}).typeId;
        }
        if(grown(p,'birch')){
          const vol=new BlockVolume({x:p.x-8,y:100,z:p.z-8},{x:p.x+8,y:120,z:p.z+8});
          const nests=[...d.getBlocks(vol,{includeTypes:['minecraft:bee_nest']},true).getBlockLocationIterator()];
          p.status='tree';emit('TREE',{...p,nests:nests.map(q=>[q.x-p.x,q.y-100,q.z-p.z])});
          const result=snapshot(p,'birch',false,false,true);remember(p,result,'birch');
        }else if(age>=320){p.status='timeout';emit('TREE',p);}
        else if(age%8===1){
          players.get(p.slot).useItemOnBlock(new ItemStack('minecraft:bone_meal',1),
            {x:p.x,y:100,z:p.z},Direction.Up);p.attempts++;
        }
      }
      if(plots.every(p=>p.status)){wave++;index=0;phase='prepare';}
    }
  }catch(e){emit('ERROR',{phase,wave,index,error:String(e),stack:String(e.stack)});phase='done';}
},1);
