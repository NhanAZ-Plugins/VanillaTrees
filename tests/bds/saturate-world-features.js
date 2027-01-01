import { system, world, BlockVolume } from '@minecraft/server';
import { featureJob, observeFeature, featureSummary } from './feature-rules.js';
import { only, baseline } from './world-feature-config.js';

// Standing features that are not ordinary sapling variants.
const jobs=[['super_birch','super_birch_tree_feature'],['swamp_oak','swamp_tree_feature'],
  ['jungle_bush','jungle_bush_feature'],['tall_mangrove','tall_mangrove_tree_feature']].filter(([k])=>!only||k===only).map(([k,f])=>{
    const job=featureJob(k,f), old=baseline[k];
    if(k==='tall_mangrove') job.maxSamples=131072;
    if(old) {Object.assign(job,old);job.full=new Set(old.full);job.wood=new Set(old.wood);job.local=new Set(old.local);}
    return job;
  });
const types=['birch_log','birch_leaves','oak_log','oak_leaves','jungle_log','mangrove_log','mangrove_leaves',
  'mangrove_roots','muddy_mangrove_roots','mangrove_propagule','moss_carpet','vine'].map(n=>'minecraft:'+n);
const d=()=>world.getDimension('overworld');
const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
let phase='init',age=0,lanes=[];
function capture(x) {
  const found=d().getBlocks(new BlockVolume({x:x-16,y:92,z:-16},{x:x+16,y:140,z:16}),{includeTypes:types},true);
  const blocks=[];let boundary=false;
  for(const p of found.getBlockLocationIterator()) {
    const b=d().getBlock(p),dx=p.x-x,dy=p.y-100,dz=p.z,states=b.permutation.getAllStates(),relevant={};
    if(Math.abs(dx)===16||Math.abs(dz)===16||dy===-8||dy===40) boundary=true;
    for(const k of ['pillar_axis','vine_direction_bits','hanging','propagule_stage']) if(states[k]!==undefined) relevant[k]=states[k];
    blocks.push([dx,dy,dz,b.typeId.replace('minecraft:',''),relevant]);
  }
  blocks.sort((a,b)=>a[1]-b[1]||a[2]-b[2]||a[0]-b[0]);return {blocks,boundary};
}
system.runInterval(()=>{
  try {
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');d().runCommand('tickingarea add -32 80 -32 127 160 31 worldFeatures');
      d().runCommand('gamerule randomtickspeed 0');phase='wait';age=0;return;
    }
    if(phase==='wait') {if(++age>=100) phase='schedule';return;}
    if(phase==='schedule') {
      const live=jobs.filter(j=>j.status==='collecting').sort((a,b)=>a.n-b.n);
      if(!live.length) {emit('PROGRESS',{jobs:jobs.map(featureSummary)});emit('DONE',{});phase='done';return;}
      lanes=only==='tall_mangrove' ? Array.from({length:4},(_,i)=>({job:live[0],x:i*36})) :
        live.slice(0,2).map((job,i)=>({job,x:i*80}));
      phase='place';return;
    }
    if(phase==='place') {
      for(const lane of lanes) {
        const {x,job}=lane;
        d().runCommand(`fill ${x-16} 100 -16 ${x+16} 128 16 air`);
        d().runCommand(`fill ${x-16} 129 -16 ${x+16} 140 16 air`);
        d().runCommand(`fill ${x-16} 92 -16 ${x+16} 98 16 dirt`);
        d().runCommand(`fill ${x-16} 99 -16 ${x+16} 99 16 grass_block`);
        try {lane.placed=d().placeFeature('minecraft:'+job.feature,{x,y:100,z:0},true);}
        catch(e) {lane.placed=false;if(job.failures<3) emit('FEATURE_ERROR',{key:job.key,error:String(e)});}
      }
      phase='capture';return;
    }
    if(phase==='capture') {
      for(const {job,x,placed} of lanes) {
        if(job.status!=='collecting') continue;
        const {blocks,boundary}=capture(x);
        if(!placed||boundary||!blocks.length) {
          if(++job.failures>=128) job.status='blocked';
          continue;
        }
        job.failures=0;
        observeFeature(job,blocks);
        if(job.metrics.local.status==='saturated' && job.status==='collecting') job.status='local_saturated_full_unresolved';
        emit('SAMPLE',{key:job.key,seq:job.n,blocks});
      }
      if(jobs.reduce((n,j)=>n+j.n,0)%128<2) emit('PROGRESS',{jobs:jobs.map(featureSummary)});
      phase='schedule';
    }
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
