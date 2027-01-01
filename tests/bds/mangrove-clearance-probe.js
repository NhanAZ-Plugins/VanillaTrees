import { system, world, BlockVolume } from '@minecraft/server';

const dim = () => world.getDimension('overworld');
const emit = (event, data) => console.warn('VTTERRAIN ' + event + ' ' + JSON.stringify(data));
const cases = [];
for(const x of [0,1,2,3,4]) for(const y of [0,2,5,8,12]) cases.push({x,y});
const features = ['mangrove_tree_feature', 'tall_mangrove_tree_feature'];
const count = 8;
let phase = 'init', age = 0, index = 0, placed = false, failure = null;
system.runInterval(() => {
  try {
    if(phase === 'done') return;
    if(phase === 'init') {
      dim().runCommand('tickingarea add -16 90 -16 16 130 16 vtclear true');
      dim().runCommand('gamerule randomtickspeed 0');
      phase = 'wait'; return;
    }
    if(phase === 'wait') { if(++age >= 100) phase = 'place'; return; }
    const f = Math.floor(index / (cases.length * count));
    if(f >= features.length) { emit('DONE', {count:index}); phase = 'done'; return; }
    const c = cases[Math.floor(index / count) % cases.length];
    if(phase === 'place') {
      dim().runCommand('fill -11 100 -11 11 130 11 air');
      dim().runCommand('fill -11 96 -11 11 99 11 dirt');
      dim().runCommand(`setblock ${c.x} ${100+c.y} 0 stone`);
      failure = null;
      try { placed = dim().placeFeature('minecraft:' + features[f], {x:0,y:100,z:0}, true); }
      catch(e) {
        if(!String(e).includes('could not be placed')) throw e;
        placed = false; failure = String(e);
      }
      phase = 'capture'; return;
    }
    const blocks = dim().getBlocks(new BlockVolume({x:-11,y:96,z:-11},{x:11,y:130,z:11}),
      {includeTypes:['minecraft:mangrove_log','minecraft:mangrove_roots','minecraft:muddy_mangrove_roots']}, true);
    const counts = {};
    for(const p of blocks.getBlockLocationIterator()) {
      const id = dim().getBlock(p).typeId; counts[id] = (counts[id] ?? 0) + 1;
    }
    emit('SAMPLE', {feature:features[f], case:`x${c.x}_y${c.y}`, seq:index % count, placed, failure, counts});
    ++index; phase = 'place';
  } catch(e) { emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)}); phase = 'done'; }
}, 1);
