import { system, world, BlockVolume } from '@minecraft/server';

// Run only in the disposable server created by collect_terrain_features.py.
const dim = () => world.getDimension('overworld');
const emit = (event, data) => console.warn('VTTERRAIN ' + event + ' ' + JSON.stringify(data));
const cases = ['dirt', 'mud', 'clay', 'stone', 'water1', 'water3', 'water5',
  'above_water3', 'stem_stone', 'root_stone', 'neighbor_log', 'canopy_stone'];
const features = ['mangrove_tree_feature', 'tall_mangrove_tree_feature'];
const count = 24;
let phase = 'init', age = 0, index = 0, placed = false, failure = null;

function prepare(name) {
  const d = dim();
  d.runCommand('fill -11 100 -11 11 130 11 air');
  d.runCommand('fill -11 96 -11 11 98 11 dirt');
  const soil = name === 'clay' ? 'clay' : name === 'stone' ? 'stone' :
    name.startsWith('water') || name === 'above_water3' || name === 'mud' ? 'mud' : 'dirt';
  d.runCommand(`fill -11 99 -11 11 99 11 ${soil}`);
  const water = name === 'above_water3' ? 3 : name.startsWith('water') ? Number(name.slice(5)) : 0;
  if(water) d.runCommand(`fill -11 100 -11 11 ${99+water} 11 water`);
  if(name === 'stem_stone') d.runCommand('setblock 0 102 0 stone');
  if(name === 'root_stone') d.runCommand('fill -2 100 -2 2 104 2 stone');
  if(name === 'neighbor_log') d.runCommand('fill 2 100 0 2 108 0 mangrove_log');
  if(name === 'canopy_stone') d.runCommand('fill -6 108 -6 6 108 6 stone');
  return name === 'above_water3' ? 103 : 100;
}

system.runInterval(() => {
  try {
    if(phase === 'done') return;
    if(phase === 'init') {
      dim().runCommand('tickingarea add -16 90 -16 16 130 16 vtterrain true');
      dim().runCommand('gamerule randomtickspeed 0');
      phase = 'wait'; return;
    }
    if(phase === 'wait') { if(++age >= 100) phase = 'place'; return; }
    const f = Math.floor(index / (cases.length * count));
    if(f >= features.length) { emit('DONE', {count:index}); phase = 'done'; return; }
    const name = cases[Math.floor(index / count) % cases.length];
    if(phase === 'place') {
      const y = prepare(name);
      failure = null;
      try { placed = dim().placeFeature('minecraft:' + features[f], {x:0,y,z:0}, true); }
      catch(e) {
        if (!String(e).includes('could not be placed')) throw e;
        placed = false; failure = String(e);
      }
      phase = 'capture'; return;
    }
    const volume = new BlockVolume({x:-11,y:96,z:-11},{x:11,y:130,z:11});
    const blocks = dim().getBlocks(volume, {includeTypes:['minecraft:mangrove_log',
      'minecraft:mangrove_roots','minecraft:muddy_mangrove_roots','minecraft:mangrove_leaves']}, true);
    const counts = {}; let minY = 131, maxY = 95;
    for(const p of blocks.getBlockLocationIterator()) {
      if(name === 'neighbor_log' && p.x === 2 && p.z === 0 && p.y >= 100 && p.y <= 108) continue;
      const id = dim().getBlock(p).typeId;
      counts[id] = (counts[id] ?? 0) + 1; minY = Math.min(minY,p.y); maxY = Math.max(maxY,p.y);
    }
    emit('SAMPLE', {feature:features[f], case:name, seq:index % count, placed, failure, counts, minY, maxY});
    ++index; phase = 'place';
  } catch(e) { emit('ERROR', {phase,index,error:String(e),stack:String(e.stack)}); phase='done'; }
}, 1);
