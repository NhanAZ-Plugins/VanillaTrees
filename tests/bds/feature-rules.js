export const features = [
  ['oak_vines','oak_tree_with_vines_feature'], ['spruce_vines','spruce_tree_with_vines_feature'],
  ['jungle_vines','undecorated_jungle_tree_with_vines_feature'], ['dark_oak_vines','roofed_tree_with_vines_feature'],
  ['fallen_oak','fallen_oak_tree_feature'], ['fallen_spruce','fallen_spruce_tree_feature'],
  ['fallen_birch','fallen_birch_tree_feature'], ['fallen_super_birch','fallen_super_birch_tree_feature'],
  ['fallen_jungle','fallen_jungle_tree_feature'], ['fallen_poplar','fallen_poplar_tree_feature']
];
const initial = () => ({round:1,window:0,new:0,status:'collecting'});
const offsets = [[1,0,0],[-1,0,0],[0,1,0],[0,-1,0],[0,0,1],[0,0,-1]];
const key = (x,y,z)=>x+','+y+','+z;
const windowSize = round => Math.ceil(Math.log(0.05/(features.length*3*round*(round+1)))/Math.log(0.99));
function updateMetric(m,fresh) {
  if(m.status==='saturated') return;
  m.window++; if(fresh) m.new++;
  if(m.window>=windowSize(m.round)) {
    if(!m.new) m.status='saturated';
    else {m.round++;m.window=0;m.new=0;}
  }
}
function digest(s) {
  let a=2166136261,b=0x9e3779b9;
  for(let i=0;i<s.length;i++) {a=Math.imul(a^s.charCodeAt(i),16777619);b=Math.imul(b^s.charCodeAt(i),0x85ebca6b);}
  return (a>>>0).toString(16)+':'+(b>>>0).toString(16);
}
function localRules(blocks) {
  const cells=new Map(), rules=new Set();
  for(const [x,y,z,id,states] of blocks) cells.set(key(x,y,z),id+JSON.stringify(states));
  for(const [x,y,z] of blocks) {
    const here=cells.get(key(x,y,z)), neighbors=[];
    for(let i=0;i<6;i++) {
      const [dx,dy,dz]=offsets[i], next=cells.get(key(x+dx,y+dy,z+dz));
      if(next!==undefined) {rules.add('e'+JSON.stringify([here,i,next]));neighbors.push([i,next]);}
    }
    for(let a=0;a<neighbors.length;a++) for(let b=a+1;b<neighbors.length;b++)
      rules.add('t'+JSON.stringify([here,neighbors[a],neighbors[b]]));
  }
  return rules;
}
export function featureJob(key, feature) {
  return {key,feature,n:0,full:new Set(),wood:new Set(),local:new Set(),
    metrics:{full:initial(),wood:initial(),local:initial()},failures:0,status:'collecting'};
}
export function observeFeature(job,blocks) {
  const hash=digest(JSON.stringify(blocks)), fresh=!job.full.has(hash);
  job.full.add(hash);
  const woodHash=digest(JSON.stringify(blocks.filter(b=>b[3].endsWith('_log')))), freshWood=!job.wood.has(woodHash);
  job.wood.add(woodHash);
  let newLocal=false;
  for(const r of localRules(blocks)) if(!job.local.has(r)) {job.local.add(r);newLocal=true;}
  job.n++;
  if(job.n>64) {updateMetric(job.metrics.full,fresh);updateMetric(job.metrics.wood,freshWood);updateMetric(job.metrics.local,newLocal);}
  if(job.metrics.full.status==='saturated' && job.metrics.wood.status==='saturated' && job.metrics.local.status==='saturated') job.status='saturated';
  // Vined crowns have a combinatorial number of full shapes. Collect until
  // local rules stabilize, while keeping the full-shape result explicit.
  else if(job.key.endsWith('_vines') && job.metrics.local.status==='saturated')
    job.status='local_saturated_full_unresolved';
  else if(job.metrics.wood.status==='saturated' && job.metrics.local.status==='saturated')
    job.status='wood_local_saturated_full_unresolved';
  else if(job.n>=(job.maxSamples??8192)) job.status='sample_limit';
}
export function featureSummary(job) {
  return {key:job.key,n:job.n,full:job.full.size,wood:job.wood.size,local:job.local.size,
    metrics:job.metrics,status:job.status,failures:job.failures};
}
