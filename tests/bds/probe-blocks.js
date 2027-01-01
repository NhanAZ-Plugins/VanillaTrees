import { system, world, BlockPermutation } from '@minecraft/server';
const names=['moss_block','pale_moss_block','moss_carpet','pale_moss_carpet','pale_hanging_moss','creaking_heart','shelf_mushroom',
  'vine','red_mushroom','brown_mushroom','dirt_with_roots','azalea','flowering_azalea','mangrove_propagule'];
let i=0;
system.runInterval(()=>{
  if(i===names.length) {console.warn('NATIVESAT DONE {}');i++;return;}
  if(i>names.length) return;
  const name=names[i++];
  try {const p=BlockPermutation.resolve('minecraft:'+name);console.warn('NATIVESAT BLOCK '+JSON.stringify({name,states:p.getAllStates()}));}
  catch(e) {console.warn('NATIVESAT BLOCK '+JSON.stringify({name,error:String(e)}));}
},5);
