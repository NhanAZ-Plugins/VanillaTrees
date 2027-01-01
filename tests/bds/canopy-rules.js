// Leaf-centered face edges and pairs of face neighbors, modulo D4.
const faces=[[1,0,0],[-1,0,0],[0,1,0],[0,-1,0],[0,0,1],[0,0,-1]];
const leaves='fabcoy', wood='lrmdh', cache=new Map();
function transform([ox,y,oz,label],turn) {
  let x=ox,z=oz,a=label;
  if(turn&4) x=-x;
  for(let i=0;i<(turn&3);i++) [x,z]=[-z,x];
  if((turn&1) && (a==='lx'||a==='lz')) a=a==='lx'?'lz':'lx';
  return [x,y,z,a].join(',');
}
function rule(center,neighbors) {
  let best=null;
  for(let t=0;t<8;t++) {
    const c=transform([0,0,0,center],t);
    const n=neighbors.map(v=>transform(v,t)).sort();
    const value=c+';'+n.join(';');
    if(best===null || value<best) best=value;
  }
  return best;
}
function local(center,neighbors) {
  const key=center+'|'+neighbors.map(n=>n.join(',')).join(';');
  let found=cache.get(key);
  if(found) return found;
  const edges=new Set(), junctions=new Set();
  for(let i=0;i<neighbors.length;i++) {
    edges.add(rule(center,[neighbors[i]]));
    for(let j=0;j<i;j++) junctions.add(rule(center,[neighbors[j],neighbors[i]]));
  }
  found={edges,junctions};
  if(cache.size>=100000) cache.clear();
  cache.set(key,found);return found;
}
export function canopyRules(shape) {
  const vox=new Map();
  for(const token of shape.split('.')) {
    if(!token) continue;
    const k=token.slice(-2,-1), a=token.slice(-1);
    if(!leaves.includes(k) && !wood.includes(k)) continue;
    const n=parseInt(token.slice(0,-2),36);
    const x=n%37-18,y=Math.floor(n/1369)-8,z=Math.floor(n/37)%37-18;
    vox.set([x,y,z].join(','),k==='l'?'l'+a:k);
  }
  const edges=new Set(),junctions=new Set();
  for(const [key,center] of vox) {
    if(!leaves.includes(center)) continue;
    const [x,y,z]=key.split(',').map(Number), ns=[];
    for(const [dx,dy,dz] of faces) {
      const label=vox.get([x+dx,y+dy,z+dz].join(','));
      if(label) ns.push([dx,dy,dz,label]);
    }
    const r=local(center,ns);
    for(const v of r.edges) edges.add(v);
    for(const v of r.junctions) junctions.add(v);
  }
  return {edges,junctions};
}

export function canopyState(old={}) {
  const result={};
  for(const name of ['edges','junctions']) {
    const m=old[name]??{};
    result[name]={seen:new Set(m.seen??[]),round:m.round??1,window:m.window??0,
      new:m.new??0,status:m.status??'collecting'};
  }
  return result;
}
export function observeCanopy(state,shape,n,confidence=.95,mass=.01) {
  const found=canopyRules(shape);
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
export function canopySummary(state) {
  return Object.fromEntries(Object.entries(state).map(([name,m])=>
    [name,{round:m.round,window:m.window,new:m.new,status:m.status,uniqueRules:m.seen.size}]));
}
export function serializeCanopy(state) {
  return Object.fromEntries(Object.entries(state).map(([name,m])=>[name,{...m,seen:[...m.seen]}]));
}
