import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { variants, prepare, pulse, grown, snapshot, cleanupDispenser, remember, setMealProvider } from './native-capture.js';

const emit=(event,data)=>console.warn('VTSAP '+event+' '+JSON.stringify(data));
const species=Array.from({length:3},()=>[['acacia',1],['cherry',1],['poplar',1],['azalea',1],['flowering_azalea',1]]).flat();
const slots=[2052,2090,2128,2166];
const rounds=32;
const players=new Map();
setMealProvider(p=>players.get(p.slot).useItemOnBlock(new ItemStack('minecraft:bone_meal',1),
  {x:p.x,y:100,z:p.z},Direction.Up));
let phase='init', tick=0, wave=0, cursor=0, plots=[], mode;

system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'), now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');
      d.runCommand('gamerule randomtickspeed 0');
      d.runCommand('gamerule dodaylightcycle false');
      d.runCommand('gamerule doweathercycle false');
      d.runCommand('time set day');
      d.runCommand('weather clear');
      if(!d.runCommand('tickingarea add 2032 80 2032 2191 160 2191 vtSap').successCount) throw Error('No ticking area');
      tick=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-tick<100) return;
      for(const x of [2032,2191]) for(const z of [2032,2191]) if(!d.getBlock({x,y:100,z})) return;
      phase='prepare';cursor=0;
    }
    if(phase==='prepare'){
      if(wave===rounds*2){emit('DONE',{wave});phase='done';return;}
      if(cursor===0){
        mode=wave%2?'natural':'meal';
        plots=species.map(([s,width],i)=>({variant:[s,width],mode,round:Math.floor(wave/2),slot:i,
          x:slots[Math.floor(i/4)],y:100,z:slots[i%4],attempts:[]}))
          .filter(p=>mode==='meal'||!p.variant[0].endsWith('azalea'));
      }
      for(let n=0;n<2 && cursor<plots.length;n++,cursor++){
        const p=plots[cursor];prepare(p,...p.variant,mode);p.planted=now;
        d.getBlock({x:p.x+10,y:99,z:p.z+10}).setType('minecraft:stone');
        const location={x:p.x+10.5,y:100,z:p.z+10.5};
        if(!players.has(p.slot)) players.set(p.slot,
          spawnSimulatedPlayer({...location,dimension:d},'VTHold'+p.slot,GameMode.survival));
        else players.get(p.slot).teleport(location,{dimension:d});
      }
      if(cursor===plots.length){
        d.runCommand('gamerule randomtickspeed '+(mode==='natural'?400:0));
        tick=now;phase='grow';
      }
      return;
    }
    if(phase==='grow'){
      const age=now-tick;
      for(const p of plots){
        if(p.status) continue;
        const [s,width]=p.variant;
        if(grown(p,s)){
          if(mode==='meal') cleanupDispenser(p,width);
          const result=snapshot(p,s,false,false,true);
          p.status=result.logs&&!result.boundary?'tree':'rejected';
          remember(p,result,s);
          emit('TREE',{...p,tick:now,logs:result.logs,boundary:result.boundary,shape:result.shape});
        }else if(age>=(mode==='meal'?320:500)){
          p.status='timeout';emit('TREE',{...p,tick:now});
        }else if(mode==='meal' && (age%8===1 || age%8===5)){
          pulse(p,width,8);p.attempts.push(now);
        }
      }
      if(plots.every(p=>p.status)){
        d.runCommand('gamerule randomtickspeed 0');
        wave++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);
