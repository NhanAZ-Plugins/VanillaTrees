import { system, world, BlockVolume } from '@minecraft/server';
const d=()=>world.getDimension('overworld'), plots=[];
for(let i=0;i<16;i++) plots.push({x:(i%4)*24,z:Math.floor(i/4)*24,stable:0});
let phase=0,age=0,wave=0,seq=0;
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
system.runInterval(()=>{
  try{
    if(phase===3)return;
    if(phase===0){d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -16 80 -16 87 160 87 chorus');
      d().runCommand('gamerule randomtickspeed 1000');phase=1;age=0;return;}
    if(phase===1){if(++age<60)return;
      for(const p of plots){p.stable=0;p.done=false;d().runCommand(`fill ${p.x-10} 100 ${p.z-10} ${p.x+10} 134 ${p.z+10} air`);
        d().runCommand(`fill ${p.x-10} 99 ${p.z-10} ${p.x+10} 99 ${p.z+10} end_stone`);
        d().getBlock({x:p.x,y:100,z:p.z}).setType('minecraft:chorus_flower');}
      phase=2;age=0;return;}
    if(phase===2){if(++age%40!==0)return;
      let active=0;
      for(const p of plots){
        const all=d().getBlocks(new BlockVolume({x:p.x-10,y:100,z:p.z-10},{x:p.x+10,y:134,z:p.z+10}),
          {includeTypes:['minecraft:chorus_plant','minecraft:chorus_flower']},true);
        const blocks=[];let growing=0;
        for(const q of all.getBlockLocationIterator()){
          const b=d().getBlock(q),s=b.permutation.getAllStates();
          if(b.typeId==='minecraft:chorus_flower' && (s.age??s.growth??0)<5)growing++;
          blocks.push([q.x-p.x,q.y-100,q.z-p.z,b.typeId.slice(10),s]);
        }
        p.stable=growing===0?p.stable+1:0;
        if(p.stable<2)active++;
        else if(!p.done){p.done=true;emit('SAMPLE',{key:'chorus',seq:++seq,blocks});}
      }
      if(!active||age>=4000){
        if(active){emit('ERROR',{error:'Growth did not finish',active,ticks:age});phase=3;return;}
        if(++wave>=32){emit('DONE',{samples:seq,waves:wave});phase=3;}
        else {phase=1;age=60;}
      }
    }
  }catch(e){emit('ERROR',{error:String(e),stack:String(e.stack)});phase=3;}
},1);
