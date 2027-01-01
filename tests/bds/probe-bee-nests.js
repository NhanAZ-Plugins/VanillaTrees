import { system, world, BlockVolume, BlockPermutation, ItemStack } from '@minecraft/server';

// Disposable BDS world only. Each plot is reset before every trial.
const emit=(event,data)=>console.warn('VTNEST '+event+' '+JSON.stringify(data));
const species=['oak','birch','cherry','mangrove'];
const groups=species.flatMap(s=>[false,true].map(flower=>({s,flower})));
const slots=[-48,-16,16,48];
const waves=128;
let phase='init', tick=0, wave=0, cursor=0, plots=[];
const d=()=>world.getDimension('overworld');
const block=(x,y,z)=>d().getBlock({x,y,z});
const set=(x,y,z,t)=>block(x,y,z).setType('minecraft:'+t);
const command=c=>d().runCommand(c);
const sapling=s=>s==='mangrove'?'mangrove_propagule':s+'_sapling';

system.runInterval(()=>{
  try{
    const now=system.currentTick;
    if(phase==='done') return;
    if(phase==='init'){
      command('tickingarea remove_all');
      command('gamerule randomtickspeed 0');
      command('gamerule dodaylightcycle false');
      command('time set day');
      if(!command('tickingarea add -64 80 -64 63 140 63 vtNest').successCount) throw Error('No ticking area');
      tick=now; phase='wait'; return;
    }
    if(phase==='wait'){
      if(now-tick<100) return;
      for(const x of [-63,62]) for(const z of [-63,62]) if(!block(x,100,z)) return;
      phase='prepare'; cursor=0;
    }
    if(phase==='prepare'){
      if(wave===waves){emit('DONE',{wave});phase='done';return;}
      if(cursor===0) plots=groups.map((g,i)=>({...g,x:slots[Math.floor(i/4)],z:slots[i%4],attempts:0}));
      for(let n=0;n<2 && cursor<plots.length;n++,cursor++){
        const p=plots[cursor],{x,z}=p;
        command(`fill ${x-10} 100 ${z-10} ${x+10} 130 ${z+10} air`);
        command(`fill ${x-10} 99 ${z-10} ${x+10} 99 ${z+10} grass_block`);
        set(x,100,z,sapling(p.s));
        if(p.flower) set(x-2,100,z,'dandelion');
        block(x+1,100,z).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        block(x+1,100,z).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
        set(x+2,100,z,'air');
      }
      if(cursor===plots.length){tick=now;phase='grow';}
      return;
    }
    if(phase==='grow'){
      const age=now-tick;
      for(let i=0;i<plots.length;i++){
        const p=plots[i],{x,z}=p;
        if(p.done) continue;
        if(block(x,100,z).typeId!=='minecraft:'+sapling(p.s)){
          set(x+2,100,z,'air');set(x+1,100,z,'air');
          const volume=new BlockVolume({x:x-10,y:100,z:z-10},{x:x+10,y:130,z:z+10});
          const nests=[...d().getBlocks(volume,{includeTypes:['minecraft:bee_nest']},true).getBlockLocationIterator()];
          p.done=true; emit('TREE',{wave,s:p.s,flower:p.flower,attempts:p.attempts,nests:nests.map(q=>[q.x-x,q.y-100,q.z-z])});
        }else if(age>=320){
          p.done=true;emit('TIMEOUT',{wave,s:p.s,flower:p.flower,attempts:p.attempts});
        }else if(age%8===1){
          set(x+2,100,z,'redstone_block');p.attempts++;
        }else if(age%8===5){set(x+2,100,z,'air');}
      }
      if(plots.every(p=>p.done)){wave++;cursor=0;phase='prepare';}
    }
  }catch(e){emit('ERROR',{phase,wave,error:String(e),stack:String(e.stack)});phase='done';}
},1);
