import { system, world, BlockPermutation, ItemStack } from '@minecraft/server';
const d=()=>world.getDimension('overworld');
const soils=['grass_block','dirt','coarse_dirt','dirt_with_roots','mud','muddy_mangrove_roots','moss_block',
  'pale_moss_block','farmland','mycelium','podzol','crimson_nylium','warped_nylium','stone'];
const jobs=[];
for(const kind of ['red_mushroom','brown_mushroom'])for(const soil of soils){
  const i=jobs.length;jobs.push({kind,soil,x:i%6*12,z:Math.floor(i/6)*12,n:0});
}
const set=(x,y,z,id)=>d().getBlock({x,y,z}).setType('minecraft:'+id);
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,dark=false,active=[];
system.runInterval(()=>{
  try{
    if(phase==='done')return;
    if(phase==='init'){
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -24 80 -24 84 150 72 mushroomSoils');
      d().runCommand('gamerule randomtickspeed 0');d().runCommand('time set noon');
      phase='wait';age=0;return;
    }
    if(phase==='wait'){
      if(++age<120)return;
      for(const j of jobs){
        const {x,z,kind,soil}=j;j.n=0;
        d().runCommand(`fill ${x-4} 100 ${z-4} ${x+4} 114 ${z+4} air`);
        try{set(x,99,z,soil);}catch(e){emit('RULE',{kind,soil,dark,unsupported:String(e)});j.skip=true;continue;}
        set(x,100,z,kind);
        const disp=d().getBlock({x:x+1,y:100,z});
        disp.setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        disp.getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
      }
      active=jobs.filter(j=>!j.skip);phase='pulse';return;
    }
    if(phase==='pulse'){
      for(const j of active){set(j.x+2,100,j.z,'redstone_block');j.n++;}
      age=0;phase='inspect';return;
    }
    if(phase==='inspect'){
      if(++age<12)return;
      const next=[];
      for(const j of active){
        set(j.x+2,100,j.z,'air');
        const origin=d().getBlock({x:j.x,y:100,z:j.z}).typeId;
        if(origin!=='minecraft:'+j.kind||j.n>=16){
          emit('RULE',{kind:j.kind,soil:j.soil,dark,origin,attempts:j.n,grown:origin==='minecraft:mushroom_stem'});
        }else next.push(j);
      }
      active=next;
      if(active.length)phase='pulse';
      else if(!dark){
        dark=true;d().runCommand('fill -24 120 -24 84 120 72 stone');phase='wait';age=0;
      }else{emit('DONE',{cases:jobs.length*2});phase='done';}
    }
  }catch(e){emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
