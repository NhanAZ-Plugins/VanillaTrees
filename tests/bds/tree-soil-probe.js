import { system, world, BlockVolume } from '@minecraft/server';

const dim = () => world.getDimension('overworld');
const emit = (event,data) => console.warn('VTTERRAIN '+event+' '+JSON.stringify(data));
const features = ['oak_tree_feature','birch_tree_feature','spruce_tree_feature','jungle_tree_feature',
  'mega_jungle_tree_feature','mega_spruce_tree_feature','mega_pine_tree_feature','savanna_tree_feature',
  'roofed_tree_feature','pale_oak_tree_feature','cherry_tree_feature','red_poplar_tree_feature',
  'azalea_tree_feature','mangrove_tree_feature','tall_mangrove_tree_feature'];
const soils = ['grass_block','dirt','mud','farmland','moss_block','pale_moss_block','clay','stone'];
const count = 4;
let phase='init', age=0, index=0, placed=false, failure=null;
system.runInterval(() => {
  try {
    if(phase==='done') return;
    if(phase==='init') {
      dim().runCommand('tickingarea add -16 90 -16 16 130 16 vtsoil true');
      dim().runCommand('gamerule randomtickspeed 0'); phase='wait'; return;
    }
    if(phase==='wait') {if(++age>=100) phase='place'; return;}
    const f=Math.floor(index/(soils.length*count));
    if(f>=features.length) {emit('DONE',{count:index}); phase='done'; return;}
    const soil=soils[Math.floor(index/count)%soils.length], feature=features[f];
    if(phase==='place') {
      const d=dim();
      d.runCommand('fill -12 100 -12 12 130 12 air');
      d.runCommand('fill -12 96 -12 12 98 12 dirt');
      d.runCommand(`fill -12 99 -12 12 99 12 ${soil}`);
      failure=null;
      try {placed=d.placeFeature('minecraft:'+feature,{x:0,y:100,z:0},true);}
      catch(e) {
        if(!String(e).includes('could not be placed')) throw e;
        placed=false; failure=String(e);
      }
      phase='capture'; return;
    }
    emit('SAMPLE',{feature,case:soil,seq:index%count,placed,failure,counts:{}});
    ++index; phase='place';
  } catch(e) {emit('ERROR',{phase,index,error:String(e),stack:String(e.stack)}); phase='done';}
},1);
