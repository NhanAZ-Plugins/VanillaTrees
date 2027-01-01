import { system, world, ItemStack, BlockPermutation } from '@minecraft/server';
import { sapling } from './native-capture.js';

const species=['oak','spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','mangrove','azalea','flowering_azalea'];
const soils=['grass_block','dirt','coarse_dirt','podzol','mycelium','moss_block','mud','muddy_mangrove_roots','clay','farmland','stone','sand'];
const mangroveOnly=false;
const neighborsOnly=false;
const matrixShard=null;
const neighborJobs=['oak','spruce','dark_oak'].flatMap(s=>['same','other','log','leaves'].flatMap(
  kind=>[1,3].map(distance=>({s,soil:'grass_block',obstacle:'neighbor',kind,distance,attempts:10,total:16}))));
const matrixJobs=['spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','flowering_azalea']
  .flatMap(s=>['grass_block','mud','clay','stone'].map(soil=>({s,soil,obstacle:'none',attempts:12,total:16})))
  .concat(['spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','flowering_azalea']
    .flatMap(s=>['center_above','side_above'].map(obstacle=>({s,soil:'grass_block',obstacle,attempts:12,total:16}))));
const jobs=(matrixShard!==null ? matrixJobs.filter((_,i)=>i%2===matrixShard) : neighborsOnly ? neighborJobs : [
  ...species.map(s=>({s,soil:'grass_block',obstacle:'none',attempts:1,total:64})),
  ...['oak','mangrove','azalea'].flatMap(s=>soils.map(soil=>({s,soil,obstacle:'none',attempts:10,total:16}))),
  ...['oak','azalea','mangrove'].flatMap(s=>['center_above','side_above','far_side','log_above','leaves_above'].map(
    obstacle=>({s,soil:'grass_block',obstacle,attempts:10,total:16})))
]).filter(j=>!mangroveOnly || j.s==='mangrove');
const d=()=>world.getDimension('overworld');
const set=(x,y,z,type)=>d().getBlock({x,y,z}).setType('minecraft:'+type);
const width=s=>['dark_oak','pale_oak'].includes(s)?2:1;
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,index=0,lanes=[],attempt=0,wave=0,totals={valid:0,grown:0,consumed:0};
function prepare(j,i) {
  const x=(i%4)*40,z=Math.floor(i/4)*40, w=width(j.s);
  for(let y=100;y<=150;y+=20)
    d().runCommand('fill '+(x-12)+' '+y+' '+(z-12)+' '+(x+12)+' '+Math.min(150,y+19)+' '+(z+12)+' air');
  d().runCommand('fill '+(x-12)+' 92 '+(z-12)+' '+(x+12)+' 98 '+(z+12)+' dirt');
  d().runCommand('fill '+(x-12)+' 99 '+(z-12)+' '+(x+12)+' 99 '+(z+12)+' '+j.soil);
  for(let dx=0;dx<w;dx++) for(let dz=0;dz<w;dz++)
    d().getBlock({x:x+dx,y:100,z:z+dz}).setType(sapling(j.s));
  if(j.obstacle==='center_above') set(x,102,z,'stone');
  if(j.obstacle==='side_above') set(x+1,102,z,'stone');
  if(j.obstacle==='far_side') set(x+3,102,z,'stone');
  if(j.obstacle==='log_above') set(x,102,z,'oak_log');
  if(j.obstacle==='leaves_above') set(x,102,z,'oak_leaves');
  if(j.obstacle==='neighbor') {
    const type=j.kind==='same'?sapling(j.s):j.kind==='other'?'minecraft:birch_sapling':
      'minecraft:oak_'+j.kind;
    d().getBlock({x:x-j.distance,y:100,z}).setType(type);
  }
  d().getBlock({x:x+w,y:100,z}).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
  const inv=d().getBlock({x:x+w,y:100,z}).getComponent('minecraft:inventory').container;
  inv.setItem(0,new ItemStack('minecraft:bone_meal',64));
  return {x,z,w,inv,valid:d().getBlock({x,y:100,z}).typeId===sapling(j.s),grown:false};
}
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');
      d().runCommand('tickingarea add -16 80 -16 143 160 143 growthProbe');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';age=0;return;
    }
    if(phase==='wait') {if(++age>=100 && d().getBlock({x:0,y:100,z:0})) phase='prepare';return;}
    if(phase==='prepare') {
      if(index>=jobs.length) {emit('DONE',{});phase='done';return;}
      lanes=[];
      for(let i=0;i<16;i++) lanes.push(prepare(jobs[index],i));
      attempt=0;phase='pulse';return;
    }
    if(phase==='pulse') {
      for(const p of lanes) if(!p.grown&&!p.blocked) set(p.x+p.w+1,100,p.z,'redstone_block');
      age=0;phase='inspect';return;
    }
    if(phase==='inspect') {
      if(++age<15) return;
      for(const p of lanes) {
        const b=d().getBlock({x:p.x,y:100,z:p.z});
        const remaining=p.inv.getItem(0)?.amount??0;
        if(b.typeId!==sapling(jobs[index].s) && (b.typeId!=='minecraft:air' ||
          (jobs[index].s==='mangrove' && remaining<64))) p.grown=true;
        if(attempt===0 && (p.inv.getItem(0)?.amount??0)===64) p.blocked=true;
        set(p.x+p.w+1,100,p.z,'air');
      }
      if(++attempt<jobs[index].attempts && lanes.some(p=>!p.grown&&!p.blocked)) {phase='cooldown';age=0;return;}
      const j=jobs[index];
      totals.valid+=lanes.filter(p=>p.valid).length; totals.grown+=lanes.filter(p=>p.grown).length;
      totals.consumed+=lanes.reduce((n,p)=>n+64-(p.inv.getItem(0)?.amount??0),0);
      if(++wave*16>=j.total) {emit('GROWTH',{...j,...totals});index++;wave=0;totals={valid:0,grown:0,consumed:0};}
      phase='prepare';return;
    }
    if(phase==='cooldown') {if(++age>=8) phase='pulse';return;}
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
