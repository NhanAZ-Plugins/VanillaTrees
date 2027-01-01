import { system, world } from '@minecraft/server';
import { sapling } from './native-capture.js';

// Measures elapsed server ticks at an accelerated random tick speed. This is
// an experiment, and does not establish an exact conversion to normal speed.
const species=['oak','spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','mangrove'];
const speed=100, waves=4, maxTicks=12000;
const dim=()=>world.getDimension('overworld');
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,wave=0,plots=[],start=0;
system.runInterval(()=>{
  try {
    const d=dim();
    if(phase==='init') {
      d.runCommand('tickingarea remove_all');
      d.runCommand('tickingarea add -16 80 -16 127 160 127 timeProbe');
      d.runCommand('gamerule dodaylightcycle false');d.runCommand('time set 1000');
      d.runCommand('gamerule randomtickspeed '+speed);phase='wait';age=0;return;
    }
    if(phase==='wait') {if(++age>=5 && d.getBlock({x:0,y:100,z:0})) phase='prepare';return;}
    if(phase==='prepare') {
      if(wave>=waves) {emit('DONE',{speed,waves});phase='done';return;}
      plots=[];
      for(let i=0;i<species.length*2;i++) {
        const x=(i%5)*28,z=Math.floor(i/5)*28,s=species[i%species.length];
        d.runCommand(`fill ${x-12} 100 ${z-12} ${x+12} 135 ${z+12} air`);
        d.runCommand(`fill ${x-12} 94 ${z-12} ${x+12} 98 ${z+12} dirt`);
        d.runCommand(`fill ${x-12} 99 ${z-12} ${x+12} 99 ${z+12} grass_block`);
        const width=['dark_oak','pale_oak'].includes(s)?2:1;
        for(let dx=0;dx<width;dx++) for(let dz=0;dz<width;dz++)
          d.getBlock({x:x+dx,y:100,z:z+dz}).setType(sapling(s));
        plots.push({x,z,s,elapsed:null});
      }
      start=system.currentTick;phase='observe';return;
    }
    if(phase==='observe') {
      const elapsed=system.currentTick-start;
      for(const p of plots) if(p.elapsed===null && d.getBlock({x:p.x,y:100,z:p.z}).typeId!==sapling(p.s)) p.elapsed=elapsed;
      if(elapsed>0 && elapsed%1200===0) emit('HEARTBEAT',{speed,wave,elapsed,remaining:plots.filter(p=>p.elapsed===null).length});
      if(plots.every(p=>p.elapsed!==null)||elapsed>=maxTicks) {
        emit('TIME',{speed,wave:++wave,interval:20,results:plots.map(({s,elapsed})=>({s,elapsed}))});
        phase='prepare';
      }
    }
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},20);
