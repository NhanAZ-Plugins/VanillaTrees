import { system, world, BlockPermutation, ItemStack } from '@minecraft/server';
const d=()=>world.getDimension('overworld');
const cases=[
  ...Array.from({length:8},(_,i)=>['axis',0,i+1,0]),
  ...Array.from({length:8},(_,i)=>['side2',2,i+1,0]),
  ...Array.from({length:8},(_,i)=>['side3',3,i+1,0]),
  ...['grass_block','dirt','coarse_dirt','dirt_with_roots','mud','moss_block','pale_moss_block','farmland'].map(s=>[s])
];
const jobs=[];
for(const kind of ['red_mushroom','brown_mushroom'])for(const test of cases){
  const i=jobs.length;jobs.push({kind,test,x:(i%8)*12,z:Math.floor(i/8)*12,n:0});
}
const set=(x,y,z,id)=>d().getBlock({x,y,z}).setType('minecraft:'+id);
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,active=[];
system.runInterval(()=>{
  try{
    if(phase==='done')return;
    if(phase==='init'){
      d().runCommand('tickingarea remove_all');
      d().runCommand('tickingarea add -8 80 -8 92 140 92 mushroomProbe');
      d().runCommand('gamerule randomtickspeed 0');d().runCommand('time set noon');
      phase='wait';age=0;return;
    }
    if(phase==='wait'){
      if(++age<100)return;
      const supported=[];
      for(const j of jobs){
        const {x,z,test,kind}=j;
        d().runCommand(`fill ${x-4} 100 ${z-4} ${x+4} 114 ${z+4} air`);
        try{set(x,99,z,test.length===1?test[0]:'mycelium');}
        catch(e){emit('RULE',{kind,test,unsupported:String(e)});continue;}
        set(x,100,z,kind);
        if(test.length===4)set(x+test[1],100+test[2],z+test[3],'stone');
        const disp=d().getBlock({x:x+1,y:100,z});
        disp.setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
        disp.getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
        supported.push(j);
      }
      active=supported;phase='pulse';return;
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
          emit('RULE',{kind:j.kind,test:j.test,origin,attempts:j.n,grown:origin==='minecraft:mushroom_stem'});
        }else next.push(j);
      }
      active=next;
      if(active.length)phase='pulse';else{emit('DONE',{cases:jobs.length});phase='done';}
    }
  }catch(e){emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
