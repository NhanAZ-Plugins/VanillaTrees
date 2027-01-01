import { world, system, BlockPermutation, ItemStack } from "@minecraft/server";

const dim = () => world.getDimension("overworld");
const block = (x,y,z) => dim().getBlock({x,y,z});
const set = (x,y,z,id) => block(x,y,z).setType(id);
const out = (kind,data) => console.warn("OAKSTRUCT " + kind + " " + JSON.stringify(data));
const points = [];
for (let x=-48; x<=48; x+=24)
  for (let z=-48; z<=48; z+=24) points.push({x,z});

let phase="init", mode="natural", batch=0, cursor=0, age=0;
let active=[], pending=[];
function prepare({x,z}) {
  dim().runCommand("fill "+(x-10)+" 100 "+(z-10)+" "+(x+10)+" 123 "+(z+10)+" air");
  set(x,99,z,"minecraft:grass_block");
  set(x,100,z,"minecraft:oak_sapling");
  if(mode==="dispenser") {
    block(x+1,100,z).setPermutation(BlockPermutation.resolve("minecraft:dispenser",{facing_direction:4}));
    block(x+1,100,z).getComponent("minecraft:inventory").container.setItem(0,new ItemStack("minecraft:bone_meal",64));
    set(x+2,100,z,"minecraft:redstone_block");
  }
}
function snapshot({x,z}) {
  const parts=[];
  let boundary=false, leafStates=null;
  for(let dy=0;dy<24;dy++) for(let dz=-10;dz<=10;dz++) for(let dx=-10;dx<=10;dx++){
    const b=block(x+dx,100+dy,z+dz);
    let kind="";
    if(b.typeId==="minecraft:oak_log" || b.typeId==="minecraft:log"){
      const axis=b.permutation.getState("pillar_axis");
      if(axis!=="x" && axis!=="y" && axis!=="z") throw Error("Unexpected log axis "+axis);
      kind=axis;
    } else if(b.typeId==="minecraft:oak_leaves" || b.typeId==="minecraft:leaves"){
      kind="l";
      if(leafStates===null) leafStates=b.permutation.getAllStates();
    }
    if(!kind)continue;
    if(Math.abs(dx)===10 || Math.abs(dz)===10 || dy===23)boundary=true;
    const index=(dy*21+dz+10)*21+dx+10;
    parts.push(index.toString(36)+kind);
  }
  return {voxels:parts.join("."),boundary,leafStates};
}
system.runInterval(()=>{
  try{
    if(phase==="init"){
      dim().runCommand("tickingarea add -64 90 -64 63 130 63 oakstruct");
      dim().runCommand("gamerule randomtickspeed 100");
      out("BEGIN",{mode,batch});phase="prepare";return;
    }
    if(phase==="prepare"){
      prepare(points[cursor++]);
      if(cursor===points.length){active=points.slice();cursor=0;age=0;phase="grow";}
      return;
    }
    if(phase==="grow"){
      age++;
      if(mode==="dispenser" && age%4===0)
        for(const p of active)set(p.x+2,100,p.z,age%8===0?"minecraft:redstone_block":"minecraft:air");
      for(const p of active)if(["minecraft:oak_log","minecraft:log"].includes(block(p.x,100,p.z).typeId))pending.push(p);
      active=active.filter(p=>!pending.includes(p));
      if(pending.length){phase="scan";return;}
      if(age>(mode==="natural"?2400:400)){out("TIMEOUT",{mode,batch,remaining:active.length});phase="done";}
      return;
    }
    if(phase==="scan"){
      const p=pending.shift();
      let mealUsed=null;
      if(mode==="dispenser"){
        mealUsed=64-(block(p.x+1,100,p.z).getComponent("minecraft:inventory").container.getItem(0)?.amount??0);
        set(p.x+2,100,p.z,"minecraft:air");set(p.x+1,100,p.z,"minecraft:air");
      }
      out("TREE",{mode,batch,mealUsed,...snapshot(p)});
      if(!pending.length){
        if(active.length){phase="grow";return;}
        batch++;
        if(batch===4){
          if(mode==="natural"){
            mode="dispenser";batch=0;
            dim().runCommand("gamerule randomtickspeed 0");
            out("BEGIN",{mode,batch});
          }else{phase="done";out("DONE",{});return;}
        }
        phase="prepare";
      }
    }
  }catch(e){out("ERROR",{phase,mode,batch,error:String(e),stack:String(e.stack)});phase="done";}
},5);
