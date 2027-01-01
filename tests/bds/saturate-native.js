import { system, world } from '@minecraft/server';
import { variants, prepare, pulse, grown, cleanupDispenser, snapshot, remember } from './native-capture.js';
import { fingerprints } from './saturation-shape.js';
import { canopyState, observeCanopy, canopySummary } from './canopy-rules.js';
import { woodState, observeWood, woodSummary } from './wood-rules.js';
import { config } from './saturation-config.js';
import { baseline } from './saturation-baseline.js';

const emit=(event,data)=>console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
const dimension=()=>world.getDimension('overworld');
const selectedVariants=config.floweringAzalea?[...variants,['flowering_azalea',1]]:variants;
const jobs=selectedVariants.filter((_,i)=>i%(config.shards??1)===(config.shardIndex??0)).flatMap(([species,width])=>
  (species==='azalea'||species==='flowering_azalea'?['meal']:['natural','meal']).map(mode=>{
    const key=`${species}:${width}:${mode}`, old=baseline[key]??{};
    const initial=()=>({round:1,window:0,new:0,status:'collecting'});
    return {key,species,width,mode,n:old.n??0,wood:new Set(old.wood??[]),full:new Set(old.full??[]),
      metrics:old.metrics??{wood:initial(),full:initial()},canopy:canopyState(old.canopy),rules:woodState(old.rules),
      status:old.status??'collecting',failures:0};
  })).filter(j=>!config.onlyKeys || config.onlyKeys.includes(j.key));
const points=[];
for(const x of [-60,-20,20,60]) for(const z of [-60,-20,20,60]) points.push({x,z});
// Spend alpha across 25 variant/mode jobs, two metrics, and repeated windows.
const windowSize=round=>Math.ceil(Math.log((1-config.confidence)/(50*round*(round+1)))/Math.log(1-config.unseenMass));
const done=j=>j.status!=='collecting';
let phase='init', area=0, age=0, lanes=[], tasks=[], cursor=0, scan=[], wave=0, mode='';

function update(job,result) {
  const hashes=fingerprints(result.shape,job.width);
  if(config.woodRulesStop) {
    job.wood.add(hashes.wood);job.n++;
    if(observeWood(job.rules,result.shape,job.n,config.confidence,config.unseenMass))
      job.status='wood_rules_saturated';
    else if(job.n>=config.maxSamples) job.status='sample_limit';
    return {wood:hashes.wood};
  }
  if(config.canopyStop) {
    job.full.add(hashes.full); job.wood.add(hashes.wood); job.n++;
    if(observeCanopy(job.canopy,result.shape,job.n,config.confidence,config.unseenMass))
      job.status='canopy_saturated';
    else if(job.n>=config.maxSamples) job.status='sample_limit';
    return hashes;
  }
  if(config.woodOnly) {
    const fresh=!job.wood.has(hashes.wood);
    job.wood.add(hashes.wood); job.n++;
    const m=job.metrics.wood;
    if(job.n>64 && m.status!=='saturated') {
      m.window++; if(fresh) m.new++;
      if(m.window>=windowSize(m.round)) {
        if(!m.new) m.status='saturated';
        else {m.round++;m.window=0;m.new=0;}
      }
    }
    if(m.status==='saturated') job.status='wood_saturated';
    else if(job.n>=config.maxSamples) job.status='sample_limit';
    return {wood:hashes.wood};
  }
  const freshFull=!job.full.has(hashes.full), freshWood=!job.wood.has(hashes.wood);
  job.full.add(hashes.full); job.wood.add(hashes.wood); job.n++;
  if(job.n>64) {
    for(const [name,fresh] of [['full',freshFull],['wood',freshWood]]) {
      const m=job.metrics[name];
      if(m.status==='saturated') continue;
      m.window++;
      if(fresh) m.new++;
      if(m.window>=windowSize(m.round)) {
        if(m.new===0) m.status='saturated';
        else {m.round++;m.window=0;m.new=0;}
      }
    }
    if(job.metrics.full.status==='saturated' && job.metrics.wood.status==='saturated') job.status='saturated';
  }
  if(job.status==='collecting' && job.n>=config.maxSamples) job.status='sample_limit';
  return hashes;
}
function progress() {
  emit('PROGRESS',{wave,jobs:jobs.map(j=>({key:j.key,n:j.n,wood:j.wood.size,full:j.full.size,
    metrics:j.metrics,...(config.canopyStop?{canopy:canopySummary(j.canopy)}:{}),
    ...(config.woodRulesStop?{rules:woodSummary(j.rules)}:{}),
    status:j.status,failures:j.failures}))});
}
function schedule() {
  const live=jobs.filter(j=>!done(j));
  if(!live.length) {progress();emit('DONE',{wave});phase='done';return;}
  live.sort((a,b)=>a.n-b.n || a.key.localeCompare(b.key));
  mode=live[0].mode;
  lanes=live.filter(j=>j.mode===mode).slice(0,config.lanes).map((job,i)=>({job,
    points:points.map(p=>({x:p.x+i*224,z:p.z})),active:[]}));
  dimension().runCommand('gamerule randomtickspeed '+(mode==='natural'?400:0));
  tasks=lanes.flatMap(l=>l.points.map(p=>({lane:l,p})));
  cursor=0;scan=[];age=0;phase='prepare';wave++;
  if(wave===1 || wave%10===0) emit('WAVE',{wave,mode,lanes:lanes.map(l=>l.job.key)});
}
system.runInterval(()=>{
  try {
    if(phase==='init') {
      if(area===0) {
        // These worlds are disposable and dedicated to this collector.
        dimension().runCommand('tickingarea remove_all');
        dimension().runCommand('gamerule dodaylightcycle false');
        dimension().runCommand('time set day');
        dimension().runCommand('weather clear');
      }
      if(area<config.lanes) {
        const x=area*224;
        const result=dimension().runCommand(`tickingarea add ${x-80} 80 -80 ${x+79} 160 79 nativeSat${area}`);
        emit('AREA',{area,success:result.successCount});
        if(!result.successCount) throw Error(`Failed to add ticking area ${area}`);
        area++;return;
      }
      emit('BEGIN',{config,jobs:jobs.length});phase='wait';age=0;return;
    }
    if(phase==='wait') {
      age++;
      if(age%200===0) emit('WAIT',{age});
      if(age>2400) throw Error('Ticking areas did not load');
      if(age>=40 && dimension().getBlock({x:0,y:100,z:0})){phase='schedule';}
      return;
    }
    if(phase==='schedule') {schedule();return;}
    if(phase==='prepare') {
      for(let n=0;n<4 && cursor<tasks.length;n++,cursor++) {
        const {lane,p}=tasks[cursor];
        prepare(p,lane.job.species,lane.job.width,mode);lane.active.push(p);
      }
      if(cursor===tasks.length){phase='grow';age=0;}return;
    }
    if(phase==='grow') {
      age++;
      for(const lane of lanes) {
        if(mode==='meal' && age%4===0) for(const p of lane.active) pulse(p,lane.job.width,age);
        const waiting=[];
        for(const p of lane.active) {
          if(grown(p,lane.job.species)) scan.push({lane,p});
          else waiting.push(p);
        }
        lane.active=waiting;
      }
      if(scan.length){phase='scan';return;}
      if(age>(mode==='natural'?600:240)) {
        for(const lane of lanes) lane.job.failures+=lane.active.length;
        emit('TIMEOUT',{mode,remaining:lanes.map(l=>[l.job.key,l.active.length])});phase='finish';
      }return;
    }
    if(phase==='scan') {
      for(let n=0;n<2 && scan.length;n++) {
        const {lane,p}=scan.shift(), j=lane.job;
        if(mode==='meal') cleanupDispenser(p,j.width);
        const result=snapshot(p,j.species,!!config.woodOnly,false,!!config.captureVines);
        if((config.verifyCapture || config.captureVines) && !config.woodOnly && (j.n%128===0)) {
          const reference=snapshot(p,j.species,false,true,!!config.captureVines);
          const a=fingerprints(result.shape,j.width), b=fingerprints(reference.shape,j.width);
          if(a.full!==b.full || a.wood!==b.wood || result.boundary!==reference.boundary ||
             result.logs!==reference.logs) throw Error('Fast capture differs from reference '+j.key);
        }
        // Always clear the entire plot in directional-vine audits.
        if(!config.captureVines) remember(p,result,j.species);
        if(result.logs && !result.boundary && !done(j)) {
          const hashes=update(j,result);
          const location=config.captureVines ? {plot:[p.x,100,p.z],wave,scanTick:system.currentTick} : {};
          emit(config.woodOnly?'WOOD':'TREE',{variant:[j.species,j.width],mode,seq:j.n,...location,...hashes,shape:result.shape});
        } else if(!result.logs || result.boundary) {
          j.failures++;emit('REJECT',{key:j.key,logs:result.logs,boundary:result.boundary});
        }
      }
      if(scan.length) return;
      if(lanes.some(l=>l.active.length)) {phase='grow';return;}
      phase='finish';return;
    }
    if(phase==='finish') {progress();phase='schedule';return;}
  } catch(e) {emit('ERROR',{phase,error:String(e),stack:String(e.stack)});phase='done';}
},1);
