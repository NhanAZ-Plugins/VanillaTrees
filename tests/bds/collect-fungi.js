import { system, world, BlockVolume, BlockPermutation, ItemStack } from '@minecraft/server';
const jobs=[['crimson_fungus','crimson_nylium'],['warped_fungus','warped_nylium'],
  ['red_mushroom','mycelium'],['brown_mushroom','mycelium']].map(([plant,soil],i)=>({plant,soil,x:i*36,n:0,attempts:0}));
const limit=1024, d=()=>world.getDimension('overworld');
const types=['crimson_stem','warped_stem','nether_wart_block','warped_wart_block','shroomlight','weeping_vines',
  'twisting_vines','crimson_roots','warped_roots','nether_sprouts','red_mushroom_block','brown_mushroom_block','mushroom_stem']
  .map(x=>'minecraft:'+x);
const set=(x,y,z,id)=>d().getBlock({x,y,z}).setType('minecraft:'+id);
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,active=[];
function prepare(j){
  const x=j.x;
  if(!j.bounds){
    d().runCommand(`fill ${x-12} 100 -12 ${x+12} 139 12 air`);
    d().runCommand(`fill ${x-12} 99 -12 ${x+12} 99 12 ${j.soil}`);
  }else{
    const [x1,y1,z1,x2,y2,z2]=j.bounds;
    d().runCommand(`fill ${x+x1} ${100+y1} ${z1} ${x+x2} ${100+y2} ${z2} air`);
    set(x+1,100,0,'air');set(x+2,100,0,'air');
  }
  set(x,100,0,j.plant);
  const disp=d().getBlock({x:x+1,y:100,z:0});
  disp.setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
  disp.getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
}
function capture(j){
  const x=j.x, found=d().getBlocks(new BlockVolume({x:x-12,y:100,z:-12},{x:x+12,y:139,z:12}),{includeTypes:types},true);
  const blocks=[];
  for(const p of found.getBlockLocationIterator()){
    const b=d().getBlock(p);blocks.push([p.x-x,p.y-100,p.z,b.typeId.slice(10),b.permutation.getAllStates()]);
  }
  blocks.sort((a,b)=>a[1]-b[1]||a[2]-b[2]||a[0]-b[0]);
  if(blocks.length){
    j.bounds=[Math.min(0,...blocks.map(b=>b[0])),0,Math.min(0,...blocks.map(b=>b[2])),
      Math.max(2,...blocks.map(b=>b[0])),Math.max(0,...blocks.map(b=>b[1])),Math.max(0,...blocks.map(b=>b[2]))];
  }
  return blocks;
}
system.runInterval(()=>{
  try{
    if(phase==='done')return;
    if(phase==='init') {d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -16 80 -16 127 160 15 fungi');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';age=0;return;}
    if(phase==='wait'){if(++age>=100)phase='prepare';return;}
    if(phase==='prepare'){
      active=jobs.filter(j=>j.n<limit);
      if(!active.length){emit('DONE',{jobs});phase='done';return;}
      for(const j of active){prepare(j);j.attempts=0;}phase='pulse';return;
    }
    if(phase==='pulse'){for(const j of active){set(j.x+2,100,0,'redstone_block');j.attempts++;}age=0;phase='inspect';return;}
    if(phase==='inspect'){
      if(++age<12)return;
      const retry=[];
      for(const j of active){
        set(j.x+2,100,0,'air');
        const b=d().getBlock({x:j.x,y:100,z:0});
        if(b.typeId!=='minecraft:'+j.plant){
          const blocks=capture(j);
          if(blocks.length>1){j.n++;emit('SAMPLE',{key:j.plant,seq:j.n,blocks,attempts:j.attempts});}
          else {emit('ERROR',{key:j.plant,error:'Missing structure',type:b.typeId});phase='done';return;}
        }else if(j.attempts<32)retry.push(j);
        else {emit('ERROR',{key:j.plant,error:'Growth attempts exhausted'});phase='done';return;}
      }
      active=retry;phase=active.length?'pulse':'prepare';return;
    }
  }catch(e){emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
