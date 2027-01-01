import { system, world, BlockVolume } from '@minecraft/server';

const dim = () => world.getDimension('overworld');
const emit = (event, data) => console.warn('VTTERRAIN ' + event + ' ' + JSON.stringify(data));
const features = [
  ['oak_tree_feature','oak_log'], ['birch_tree_feature','birch_log'],
  ['spruce_tree_feature','spruce_log'], ['jungle_tree_feature','jungle_log'],
  ['mega_jungle_tree_feature','jungle_log'], ['mega_spruce_tree_feature','spruce_log'],
  ['mega_pine_tree_feature','spruce_log'], ['savanna_tree_feature','acacia_log'],
  ['roofed_tree_feature','dark_oak_log'], ['pale_oak_tree_feature','pale_oak_log'],
  ['cherry_tree_feature','cherry_log'], ['red_poplar_tree_feature','poplar_log'],
  ['azalea_tree_feature','oak_log']
];
const cases = ['flat','center2','side1_2','side2_5','side2_8','center12',
  'stone_soil','clay_soil','water3','neighbor_log'];
const count = 6;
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
    if(f >= features.length) { emit('DONE',{count:index}); phase = 'done'; return; }
    const name = cases[Math.floor(index / count) % cases.length];
    const [feature,log] = features[f];
    if(phase === 'place') {
      const d = dim();
      d.runCommand('fill -12 100 -12 12 130 12 air');
      d.runCommand('fill -12 96 -12 12 99 12 dirt');
      if(name === 'stone_soil' || name === 'clay_soil')
        d.runCommand(`fill -12 99 -12 12 99 12 ${name === 'stone_soil' ? 'stone' : 'clay'}`);
      if(name === 'water3') d.runCommand('fill -12 100 -12 12 102 12 water');
      const stones = {center2:[0,2],side1_2:[1,2],side2_5:[2,5],side2_8:[2,8],center12:[0,12]};
      if(stones[name]) {
        const [x,y] = stones[name]; d.runCommand(`setblock ${x} ${100+y} 0 stone`);
      }
      if(name === 'neighbor_log') d.runCommand(`fill 2 100 0 2 108 0 ${log}`);
      failure = null;
      try { placed = d.placeFeature('minecraft:'+feature,{x:0,y:100,z:0},true); }
      catch(e) {
        if(!String(e).includes('could not be placed')) throw e;
        placed = false; failure = String(e);
      }
      phase = 'capture'; return;
    }
    const blocks = dim().getBlocks(new BlockVolume({x:-12,y:96,z:-12},{x:12,y:130,z:12}),
      {includeTypes:['minecraft:'+log]},true);
    let wood = 0;
    for(const p of blocks.getBlockLocationIterator()) {
      if(name === 'neighbor_log' && p.x === 2 && p.z === 0 && p.y >= 100 && p.y <= 108) continue;
      ++wood;
    }
    emit('SAMPLE',{feature,case:name,seq:index%count,placed,failure,counts:{[log]:wood}});
    ++index; phase = 'place';
  } catch(e) { emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)}); phase = 'done'; }
},1);
