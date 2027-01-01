import { system, world, BlockVolume } from '@minecraft/server';
const d=()=>world.getDimension('overworld');
const plots=Array.from({length:16},(_,i)=>({x:(i%4)*24,z:Math.floor(i/4)*24,kind:i<8?'red_mushroom':'brown_mushroom'}));
let phase=0,ticks=0;
system.runInterval(()=>{
  try{
    if(phase===3)return;
    if(phase===0){
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -12 80 -12 84 150 84 mushroomSpread');
      d().runCommand('gamerule randomtickspeed 1000');phase=1;return;
    }
    if(phase===1){
      if(++ticks<100)return;
      for(const {x,z,kind} of plots){
        d().runCommand(`fill ${x-10} 100 ${z-10} ${x+10} 108 ${z+10} air`);
        d().runCommand(`fill ${x-10} 99 ${z-10} ${x+10} 99 ${z+10} mycelium`);
        d().getBlock({x,y:100,z}).setType('minecraft:'+kind);
      }
      phase=2;ticks=0;return;
    }
    if(phase===2&&++ticks%40===0){
      const counts={red_mushroom:[],brown_mushroom:[]};
      for(const {x,z,kind} of plots){
        const b=d().getBlocks(new BlockVolume({x:x-10,y:98,z:z-10},{x:x+10,y:104,z:z+10}),
          {includeTypes:['minecraft:'+kind]},true);
        counts[kind].push([...b.getBlockLocationIterator()].length);
      }
      console.warn('NATIVESAT SPREAD '+JSON.stringify({ticks,counts}));
      if(ticks>=600){console.warn('NATIVESAT DONE {}');phase=3;}
    }
  }catch(e){console.warn('NATIVESAT ERROR '+JSON.stringify({error:String(e)}));phase=3;}
},1);
