import { system, world } from '@minecraft/server';
import { snapshot } from './native-capture.js';
import { reverseVariants, reversePlots } from './paired-config.js';

// These are individual Bedrock features, not biome selectors.
const variants = [
  ['oak',1,'oak_tree_feature'], ['spruce',1,'spruce_tree_feature'],
  ['spruce',2,'mega_spruce_tree_feature'], ['birch',1,'birch_tree_feature'],
  ['jungle',1,'jungle_tree_feature'], ['jungle',2,'mega_jungle_tree_feature'],
  ['acacia',1,'savanna_tree_feature'], ['dark_oak',2,'roofed_tree_feature'],
  ['cherry',1,'cherry_tree_feature'], ['pale_oak',2,'pale_oak_tree_feature'],
  ['poplar',1,'red_poplar_tree_feature'], ['mangrove',1,'mangrove_tree_feature'],
  ['azalea',1,'azalea_tree_feature'], ['flowering_azalea',1,'azalea_tree_feature']
];
const d = () => world.getDimension('overworld');
const emit = (event, data) => console.warn('NATIVESAT '+event+' '+JSON.stringify(data));
const plots = [];
for(const center of [0,160]) for(const dx of [-44,0,44]) for(const z of [-44,0,44])
  plots.push({x:center+dx,z});
const variantOrder=variants.map((_,i)=>i), plotOrder=plots.map((_,i)=>i);
if(reverseVariants) variantOrder.reverse();
if(reversePlots) plotOrder.reverse();
let phase='init', age=0, index=0, placed=false;
const reset = ({x,z}) => {
  const dim=d();
  // Split fills below the command block limit.
  dim.runCommand(`fill ${x-18} 92 ${z-18} ${x+18} 98 ${z+18} dirt`);
  for(let y=100;y<=151;y+=20) {
    const end=Math.min(151,y+19);
    dim.runCommand(`fill ${x-18} ${y} ${z-18} ${x+18} ${end} ${z+18} air`);
  }
  dim.runCommand(`fill ${x-18} 99 ${z-18} ${x+18} 99 ${z+18} grass_block`);
};
system.runInterval(() => {
  try {
    if(phase==='done') return;
    if(phase==='init') {
      d().runCommand('tickingarea remove_all');
      d().runCommand('gamerule randomtickspeed 0');
      d().runCommand('gamerule dodaylightcycle false');
      for(const x of [0,160]) {
        const r=d().runCommand(`tickingarea add ${x-64} 80 -64 ${x+63} 160 63 paired${x}`);
        if(!r.successCount) throw Error('Cannot load region '+x);
      }
      phase='wait'; return;
    }
    if(phase==='wait') {if(++age>=100) phase='place'; return;}
    const variant=variants[variantOrder[Math.floor(index/plots.length)]];
    if(!variant) {emit('DONE',{count:index}); phase='done'; return;}
    const seq=plotOrder[index%plots.length];
    const [species,width,feature]=variant, p=plots[seq];
    if(phase==='place') {
      reset(p);
      placed=d().placeFeature('minecraft:'+feature,{x:p.x,y:100,z:p.z},true);
      phase='capture'; return;
    }
    if(phase==='capture') {
      const result=snapshot(p,species,false,false,true);
      if(!placed || !result.logs || result.boundary)
        throw Error(`Invalid feature ${feature} at ${p.x},${p.z}: ${placed},${result.logs},${result.boundary}`);
      emit('TREE',{variant:[species,width],feature,plot:[p.x,100,p.z],seq,shape:result.shape});
      index++; phase='place';
    }
  } catch(e) {emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)}); phase='done';}
},1);
