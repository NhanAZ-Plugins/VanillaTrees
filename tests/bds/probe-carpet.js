import { system, world } from '@minecraft/server';
const d=()=>world.getDimension('overworld');
const set=(x,y,z,type)=>d().getBlock({x,y,z}).setType('minecraft:'+type);
const states=(x,y,z)=>{const b=d().getBlock({x,y,z});return {type:b.typeId,states:b.permutation.getAllStates()};};
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0;
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -16 80 -16 63 130 31 carpetProbe');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';return;
    }
    if(phase==='wait') {if(++age>=100) phase='place';return;}
    if(phase==='place') {
      d().runCommand('fill -4 100 -4 52 104 8 air');d().runCommand('fill -4 99 -4 52 99 8 grass_block');
      for(let i=0;i<4;i++) {
        const x=i*14;
        if(i>0) set(x+1,100,0,'stone');
        if(i>1) set(x+1,101,0,'stone');
        if(i>2) set(x+1,102,0,'stone');
        set(x,100,0,'pale_moss_carpet');
      }
      phase='inspect';age=0;return;
    }
    if(phase==='inspect') {
      if(++age<20) return;
      const results=[];
      for(let i=0;i<4;i++) results.push([0,1,2].map(y=>states(i*14,100+y,0)));
      emit('CARPET',results);emit('DONE',{});phase='done';
    }
  } catch(e){emit('ERROR',{phase,error:String(e)});phase='done';}
},1);
