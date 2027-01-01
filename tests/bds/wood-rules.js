// Wood/root edges and junctions across all 26 adjacent positions.
import { canopyState, canopySummary, serializeCanopy } from './canopy-rules.js';
export { canopyState as woodState, canopySummary as woodSummary, serializeCanopy as serializeWood };
const offsets=[];
for(const x of [-1,0,1]) for(const y of [-1,0,1]) for(const z of [-1,0,1])
  if(x||y||z) offsets.push([x,y,z]);
const wood='lrmdh', localCache=new Map(), ruleCache=new Map();
function transform([ox,y,oz,label],turn) {
  let x=ox,z=oz,a=label;
  if(turn&4) x=-x;
  for(let i=0;i<(turn&3);i++) [x,z]=[-z,x];
  if((turn&1) && (a==='lx'||a==='lz')) a=a==='lx'?'lz':'lx';
  return [x,y,z,a].join(',');
}
function rule(center,neighbors) {
  const key=center+'|'+neighbors.map(n=>n.join(',')).sort().join(';');
  let value=ruleCache.get(key);
  if(value!==undefined) return value;
  let best=null;
  for(let t=0;t<8;t++) {
    const c=transform([0,0,0,center],t);
    const n=neighbors.map(v=>transform(v,t)).sort();
    const candidate=c+';'+n.join(';');
    if(best===null || candidate<best) best=candidate;
  }
  if(ruleCache.size>=200000) ruleCache.clear();
  ruleCache.set(key,best);return best;
}
function local(center,neighbors) {
  const key=center+'|'+neighbors.map(n=>n.join(',')).join(';');
  let result=localCache.get(key);
  if(result) return result;
  const edges=new Set(),junctions=new Set();
  for(let i=0;i<neighbors.length;i++) {
    edges.add(rule(center,[neighbors[i]]));
    for(let j=0;j<i;j++) junctions.add(rule(center,[neighbors[j],neighbors[i]]));
  }
  result={edges,junctions};
  if(localCache.size>=30000) localCache.clear();
  localCache.set(key,result);return result;
}
export function woodRules(shape) {
  const vox=new Map();
  for(const token of shape.split('.')) {
    if(!token) continue;
    const k=token.slice(-2,-1),a=token.slice(-1);
    if(!wood.includes(k)) continue;
    const n=parseInt(token.slice(0,-2),36);
    vox.set([n%37-18,Math.floor(n/1369)-8,Math.floor(n/37)%37-18].join(','),k==='l'?'l'+a:k);
  }
  const edges=new Set(),junctions=new Set();
  for(const [key,center] of vox) {
    const [x,y,z]=key.split(',').map(Number), ns=[];
    for(const [dx,dy,dz] of offsets) {
      const label=vox.get([x+dx,y+dy,z+dz].join(','));
      if(label) ns.push([dx,dy,dz,label]);
    }
    const r=local(center,ns);
    for(const v of r.edges) edges.add(v);
    for(const v of r.junctions) junctions.add(v);
  }
  return {edges,junctions};
}
export function observeWood(state,shape,n,confidence=.95,mass=.01) {
  const found=woodRules(shape);
  for(const name of ['edges','junctions']) {
    const m=state[name], values=found[name];
    let fresh=false;
    for(const v of values) {if(!m.seen.has(v)) fresh=true;m.seen.add(v);}
    if(n<=64 || m.status==='saturated') continue;
    m.window++;if(fresh) m.new++;
    const target=Math.ceil(Math.log((1-confidence)/(50*m.round*(m.round+1)))/Math.log(1-mass));
    if(m.window>=target) {
      if(!m.new) m.status='saturated';
      else {m.round++;m.window=0;m.new=0;}
    }
  }
  return ['edges','junctions'].every(name=>state[name].status==='saturated');
}
