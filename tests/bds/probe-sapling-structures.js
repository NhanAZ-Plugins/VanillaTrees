import { system, world } from '@minecraft/server';
import { variants, prepare, pulse, grown, snapshot, cleanupDispenser, remember } from './native-capture.js';

const emit=(event,data)=>console.warn('VTSAP '+event+' '+JSON.stringify(data));
const species=[...variants,['flowering_azalea',1]];
const slots=[120,158,196,234];
const rounds=32;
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
      if(!d.runCommand('tickingarea add 96 80 96 255 160 255 vtSap').successCount) throw Error('No ticking area');
      tick=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-tick<100) return;
      for(const x of [96,255]) for(const z of [96,255]) if(!d.getBlock({x,y:100,z})) return;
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
        }else if(mode==='meal' && age%8===1){
          pulse(p,width,8);p.attempts.push(now);
        }else if(mode==='meal' && age%8===5){pulse(p,width,9);}
      }
      if(plots.every(p=>p.status)){
        d.runCommand('gamerule randomtickspeed 0');
        wave++;cursor=0;phase='prepare';
      }
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);
