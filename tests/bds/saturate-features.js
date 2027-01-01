import { system, world, BlockVolume } from '@minecraft/server';
import { features, featureJob, observeFeature, featureSummary } from './feature-rules.js';
import { baseline } from './feature-baseline.js';
import { poplar } from './feature-config.js';

// These are BDS feature placements, not sapling growth events.
const types = ['oak_log','spruce_log','birch_log','jungle_log','dark_oak_log','poplar_log',
  'oak_leaves','spruce_leaves','birch_leaves','jungle_leaves','dark_oak_leaves',
  'red_poplar_leaves','orange_poplar_leaves','yellow_poplar_leaves','vine','red_mushroom',
  'brown_mushroom','shelf_mushroom'].map(s=>'minecraft:'+s);
const selected = poplar ? [['poplar_red','red_poplar_tree_feature'],['poplar_orange','orange_poplar_tree_feature'],
  ['poplar_yellow','yellow_poplar_tree_feature']] : features;
const jobs = selected.map(([key,feature])=>{
  const job=featureJob(key,feature), old=baseline[key];
  if(old) {Object.assign(job,old);job.full=new Set(old.full);job.wood=new Set(old.wood);job.local=new Set(old.local);}
  return job;
});
const emit = (event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
const dim = ()=>world.getDimension('overworld');
function capture(x) {
  const d=dim(), volume=new BlockVolume({x:x-16,y:100,z:-16},{x:x+16,y:135,z:16});
  const found=d.getBlocks(volume,{includeTypes:types},true), blocks=[];
  let boundary=false;
  for(const p of found.getBlockLocationIterator()) {
    const b=d.getBlock(p), dx=p.x-x,dy=p.y-100,dz=p.z;
    if(Math.abs(dx)===16||Math.abs(dz)===16||dy===35) boundary=true;
    const states=b.permutation.getAllStates(), relevant={};
    for(const k of ['pillar_axis','vine_direction_bits','huge_mushroom_bits','facing_direction','direction',
      ...(poplar?['growth','minecraft:cardinal_direction']:[])])
      if(states[k]!==undefined) relevant[k]=states[k];
    blocks.push([dx,dy,dz,b.typeId.replace('minecraft:',''),relevant]);
  }
  blocks.sort((a,b)=>a[1]-b[1]||a[2]-b[2]||a[0]-b[0]);
  return {blocks,boundary};
}
function progress() {
  emit('PROGRESS',{jobs:jobs.map(featureSummary)});
}
let phase='init',age=0,lanes=[];
system.runInterval(()=>{
  try {
    const d=dim();
    if(phase==='init') {
      d.runCommand('tickingarea remove_all');
      d.runCommand('tickingarea add -32 80 -32 111 160 31 featureSamples');
      d.runCommand('gamerule randomtickspeed 0');
      phase='wait';age=0;return;
    }
    if(phase==='wait') {if(++age>=100 && d.getBlock({x:0,y:100,z:0})) phase='schedule';return;}
    if(phase==='schedule') {
      const live=jobs.filter(j=>j.status==='collecting').sort((a,b)=>a.n-b.n);
      if(!live.length) {progress();emit('DONE',{});phase='done';return;}
      lanes=live.slice(0,2).map((job,i)=>({job,x:i*80}));
      phase='place';return;
    }
    if(phase==='place') {
      for(const {job,x} of lanes) {
        for(let y=100;y<=135;y+=20)
          d.runCommand('fill '+(x-16)+' '+y+' -16 '+(x+16)+' '+Math.min(135,y+19)+' 16 air');
        d.runCommand('fill '+(x-16)+' 99 -16 '+(x+16)+' 99 16 grass_block');
        try {job.placed=d.placeFeature('minecraft:'+job.feature,{x,y:100,z:0},true);}
        catch(e) {job.placed=false;emit('FEATURE_ERROR',{key:job.key,error:String(e)});}
      }
      phase='capture';return;
    }
    if(phase==='capture') {
      for(const {job,x} of lanes) {
        const {blocks,boundary}=capture(x);
        if(!job.placed||boundary||!blocks.length) {
          if(++job.failures>=32) job.status='blocked';
          continue;
        }
        observeFeature(job,blocks);
        if(poplar && job.metrics.local.status==='saturated' && job.status==='collecting')
          job.status='local_saturated_full_unresolved';
        emit('SAMPLE',{key:job.key,seq:job.n,blocks});
      }
      if(jobs.reduce((n,j)=>n+j.n,0)%128<2) progress();
      phase='schedule';
    }
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
