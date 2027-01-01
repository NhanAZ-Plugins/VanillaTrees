import { world, system, BlockVolume, BlockPermutation, ItemStack } from '@minecraft/server';

// A disposable flat world. Each cell has 40 blocks of horizontal separation.
const target = 32;
const variants = [['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
  ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],['azalea',1]];
const jobs = variants.flatMap(v => (v[0] === 'azalea' ? ['meal'] : ['natural','meal']).map(mode => ({v,mode})));
const points = [];
for (const x of [-60,-20,20,60]) for (const z of [-60,-20,20,60]) points.push({x,z});
const dim = () => world.getDimension('overworld');
const at = (x,y,z) => dim().getBlock({x,y,z});
const set = (x,y,z,id) => at(x,y,z).setType(id);
const emit = (kind,data) => console.warn('NATIVETRAIN ' + kind + ' ' + JSON.stringify(data));
const sapling = s => 'minecraft:' + (s === 'azalea' ? 'azalea' : s === 'mangrove' ? 'mangrove_propagule' : s + '_sapling');
let phase='init', job=0, batch=0, cursor=0, age=0, active=[], pending=[], good=0, failures=0;

function prepare(p, s, width, mode) {
  const {x,z}=p, d=dim();
  for (const [a,b] of [[92,110],[111,130],[131,151]]) d.runCommand(`fill ${x-18} ${a} ${z-18} ${x+18} ${b} ${z+18} air`);
  d.runCommand(`fill ${x-18} 92 ${z-18} ${x+18} 98 ${z+18} dirt`);
  d.runCommand(`fill ${x-18} 99 ${z-18} ${x+18} 99 ${z+18} grass_block`);
  for(let dx=0;dx<width;dx++) for(let dz=0;dz<width;dz++) set(x+dx,100,z+dz,sapling(s));
  if(mode === 'meal') {
    at(x+width,100,z).setPermutation(BlockPermutation.resolve('minecraft:dispenser',{facing_direction:4}));
    at(x+width,100,z).getComponent('minecraft:inventory').container.setItem(0,new ItemStack('minecraft:bone_meal',64));
    set(x+width+1,100,z,'minecraft:redstone_block');
  }
}
function kind(id,s) {
  const n=id.replace('minecraft:','');
  if(n.endsWith('_log') || n.endsWith('_wood') || n==='log') return 'l';
  if(n==='azalea_leaves') return 'a';
  if(n==='azalea_leaves_flowered') return 'b';
  if(n==='red_poplar_leaves') return 'c';
  if(n==='orange_poplar_leaves') return 'o';
  if(n==='yellow_poplar_leaves') return 'y';
  if(n.endsWith('_leaves') || n==='leaves') return 'f';
  return ({mangrove_roots:'r',muddy_mangrove_roots:'m',dirt_with_roots:'d',hanging_roots:'h',vine:'v',pink_petals:'p',moss_carpet:'g',mangrove_propagule:'s'})[n] ?? null;
}
function snapshot(p,s) {
  const ids = s==='azalea' ? ['oak_log','azalea_leaves','azalea_leaves_flowered','dirt_with_roots','hanging_roots'] :
    s==='poplar' ? ['poplar_log','red_poplar_leaves','orange_poplar_leaves','yellow_poplar_leaves'] :
    [s+'_log',s+'_wood',s+'_leaves',...(s==='mangrove'?['mangrove_roots','muddy_mangrove_roots','mangrove_propagule','moss_carpet']:[]),
      ...(s==='jungle'?['vine']:[]),...(s==='cherry'?['pink_petals']:[])];
  const types=ids.map(n=>'minecraft:'+n);
  const volume=new BlockVolume({x:p.x-18,y:92,z:p.z-18},{x:p.x+18,y:151,z:p.z+18});
  const blocks=dim().getBlocks(volume,{includeTypes:types},true);
  const tokens=[]; let boundary=false, logs=0;
  for(const q of blocks.getBlockLocationIterator()) {
    const b=at(q.x,q.y,q.z), k=kind(b.typeId,s); if(!k) continue;
    const dx=q.x-p.x, dy=q.y-100, dz=q.z-p.z;
    if(Math.abs(dx)===18 || Math.abs(dz)===18 || dy===-8 || dy===51) boundary=true;
    let axis='_';
    if(k==='l') { axis=b.permutation.getState('pillar_axis') ?? 'y'; logs++; }
    const index=((dy+8)*37+dz+18)*37+dx+18;
    tokens.push(index.toString(36)+k+axis);
  }
  return {shape:tokens.join('.'),boundary,logs};
}
function grown(p,s) { return at(p.x,100,p.z).typeId !== sapling(s); }
system.runInterval(() => {
  try {
    if(phase==='init') {
      dim().runCommand('tickingarea add -80 80 -80 79 160 79 nativegrow');
      emit('BEGIN',{version:1,target,jobs:jobs.length}); phase='wait'; return;
    }
    if(phase==='wait') { if(++age>=20 && at(0,100,0)) {phase='prepare';age=0;} return; }
    if(phase==='prepare') {
      const {v,mode}=jobs[job];
      if(cursor===0) dim().runCommand('gamerule randomtickspeed '+(mode==='natural'?200:0));
      prepare(points[cursor],v[0],v[1],mode);
      if(++cursor===points.length) {active=points.slice();pending=[];cursor=0;age=0;phase='grow';} return;
    }
    if(phase==='grow') {
      const {v,mode}=jobs[job]; age++;
      if(mode==='meal' && age%4===0) for(const p of active) set(p.x+v[1]+1,100,p.z,age%8===0?'minecraft:redstone_block':'minecraft:air');
      for(const p of active) if(grown(p,v[0])) pending.push(p);
      active=active.filter(p=>!pending.includes(p));
      if(pending.length) {phase='scan';return;}
      if(age> (mode==='natural'?600:120)) {
        emit('TIMEOUT',{variant:v,mode,remaining:active.length,batch}); failures+=active.length; phase='next';
      } return;
    }
    if(phase==='scan') {
      const {v,mode}=jobs[job];
      if(pending.length) {
        const p=pending.shift();
        if(mode==='meal') {set(p.x+v[1]+1,100,p.z,'minecraft:air');set(p.x+v[1],100,p.z,'minecraft:air');}
        const result=snapshot(p,v[0]);
        if(result.logs && !result.boundary) { emit('TREE',{variant:v,mode,batch,cell:points.indexOf(p),...result}); good++; }
        else { emit('REJECT',{variant:v,mode,batch,cell:points.indexOf(p),logs:result.logs,boundary:result.boundary}); failures++; }
        return;
      }
      if(active.length) {phase='grow';return;} phase='next';
    }
    if(phase==='next') {
      cursor=0;age=0;
      if(++batch*points.length>=target) {batch=0;job++;}
      if(job>=jobs.length) {emit('DONE',{good,failures});phase='done';return;}
      phase='prepare';
    }
  } catch(e) {emit('ERROR',{job,batch,phase,error:String(e),stack:String(e.stack)});phase='done';}
}, 2);
