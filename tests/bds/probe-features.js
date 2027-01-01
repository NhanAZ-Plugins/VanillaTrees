import { system, world, BlockVolume } from '@minecraft/server';

// Feature names are resolved by BDS, and may differ across releases.
const names = ['fallen_tree','fallen_spruce_tree','fallen_birch_tree','fallen_jungle_tree','fallen_poplar_tree',
  'oak_tree_with_vines_feature','spruce_tree_with_vines_feature','undecorated_jungle_tree_with_vines_feature',
  'roofed_tree_with_vines_feature'];
let step = -1, age = 0;
const emit = (event, data) => console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
system.runInterval(() => {
  const d = world.getDimension('overworld');
  try {
    if(step === -1) {
      d.runCommand('tickingarea remove_all');
      d.runCommand('tickingarea add -80 80 -80 79 160 79 featureProbe');
      step = 0; return;
    }
    if(age++ < 80) return;
    if(step === names.length) { emit('DONE',{probe:true}); step++; return; }
    if(step > names.length) return;
    const name = 'minecraft:'+names[step++];
    d.runCommand('fill -12 100 -12 12 145 12 air');
    d.runCommand('fill -12 99 -12 12 99 12 grass_block');
    try {
      const result = d.placeFeature(name,{x:0,y:100,z:0},true);
      const blocks = d.getBlocks(new BlockVolume({x:-12,y:100,z:-12},{x:12,y:145,z:12}),
        {excludeTypes:['minecraft:air']},true);
      const counts = {};
      for(const p of blocks.getBlockLocationIterator()) {
        const id = d.getBlock(p).typeId; counts[id] = (counts[id]??0)+1;
      }
      emit('PROBE',{name,result,counts});
    } catch(e) { emit('PROBE',{name,error:String(e)}); }
  } catch(e) { emit('ERROR',{error:String(e),stack:String(e.stack)}); step = names.length; }
}, 5);
