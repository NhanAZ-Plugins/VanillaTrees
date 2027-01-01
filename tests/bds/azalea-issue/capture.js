import { world, system, BlockPermutation, BlockVolume, ItemStack } from "@minecraft/server";

const dim = () => world.getDimension("overworld");
const at = (x,y,z) => dim().getBlock({x,y,z});
const set = (x,y,z,id) => at(x,y,z).setType(id);
const out = (kind,data) => console.warn("TREESVERIFY " + kind + " " + JSON.stringify(data));
const variants = [
  ["spruce",1],["spruce",2],["birch",1],["jungle",1],["jungle",2],
  ["acacia",1],["dark_oak",2],["cherry",1],["pale_oak",2],
  ["poplar",1],["mangrove",1],["azalea",1]
];
const points = [];
for(const x of [-24,24]) for(const z of [-36,-12,12,36]) points.push({x,z});
let phase="init", index=0, mode="natural", age=0, cursor=0, pending=[], active=[];

function prepare({x,z}, species, width) {
  dim().runCommand("fill "+(x-11)+" 100 "+(z-11)+" "+(x+11)+" 135 "+(z+11)+" air");
  dim().runCommand("fill "+(x-10)+" 88 "+(z-10)+" "+(x+10)+" 99 "+(z+10)+" dirt");
  dim().runCommand("fill "+(x-10)+" 99 "+(z-10)+" "+(x+10)+" 99 "+(z+10)+" grass_block");
  const id=species==="azalea"?"minecraft:azalea":species==="mangrove"?"minecraft:mangrove_propagule":"minecraft:"+species+"_sapling";
  for(let dx=0;dx<width;dx++) for(let dz=0;dz<width;dz++) set(x+dx,100,z+dz,id);
  if(mode==="meal") {
    at(x+width,100,z).setPermutation(BlockPermutation.resolve("minecraft:dispenser",{facing_direction:4}));
    at(x+width,100,z).getComponent("minecraft:inventory").container.setItem(0,new ItemStack("minecraft:bone_meal",64));
    set(x+width+1,100,z,"minecraft:redstone_block");
  }
}
function found({x,z}) {
  for(let dx=0;dx<2;dx++) for(let dz=0;dz<2;dz++) for(let dy=0;dy<16;dy++){
    const id=at(x+dx,100+dy,z+dz).typeId;
    if(id.endsWith("_log") || id==="minecraft:log") return true;
  }
  return false;
}
function scan({x,z}) {
  let logs=0, leaves=0, roots=0, maxLog=0, maxLeaf=0, sideLogs=0;
  const shape=[];
  const species=variants[index][0];
  const logsAndLeaves=species==="azalea"
    ? ["minecraft:oak_log","minecraft:azalea_leaves","minecraft:azalea_leaves_flowered"]
    : species==="poplar"
      ? ["minecraft:poplar_log","minecraft:red_poplar_leaves","minecraft:orange_poplar_leaves","minecraft:yellow_poplar_leaves"]
      : ["minecraft:"+species+"_log","minecraft:"+species+"_leaves"];
  if(species==="mangrove") logsAndLeaves.push("minecraft:mangrove_roots","minecraft:muddy_mangrove_roots");
  const volume=new BlockVolume({x:x-11,y:100,z:z-11},{x:x+11,y:135,z:z+11});
  const matching=dim().getBlocks(volume,{includeTypes:logsAndLeaves},true);
  for(const pos of matching.getBlockLocationIterator()){
    const dx=pos.x-x, dy=pos.y-100, dz=pos.z-z;
    const id=at(pos.x,pos.y,pos.z).typeId;
    if(id.endsWith("_log") || id==="minecraft:log"){
      logs++;maxLog=Math.max(maxLog,dy+1);if(dx!==0||dz!==0)sideLogs++;
      shape.push([dx,dy,dz,"log"]);
    }else if(id.includes("leaves")){
      leaves++;maxLeaf=Math.max(maxLeaf,Math.abs(dx),Math.abs(dz));shape.push([dx,dy,dz,"leaf"]);
    }else if(id.includes("mangrove_roots") || id==="minecraft:dirt_with_roots"){
      roots++;shape.push([dx,dy,dz,"root"]);
    }
  }
  return {logs,leaves,roots,maxLog,maxLeaf,sideLogs,shape};
}
system.runInterval(()=>{
  try {
    if(phase==="init"){
      dim().runCommand("tickingarea add -40 88 -52 40 140 52 treesverify");
      out("BEGIN",{version:2});age=0;phase="wait";return;
    }
    if(phase==="wait"){
      ++age;
      if(age>=20 && points.every(p=>at(p.x,100,p.z)!==undefined)){phase="prepare";age=0;}
      else if(age>240){out("TIMEOUT",{phase:"wait"});phase="done";}
      return;
    }
    if(phase==="prepare"){
      const [species,width]=variants[index];
      dim().runCommand("gamerule randomtickspeed "+(mode==="natural"?100:0));
      prepare(points[cursor++],species,width);
      if(cursor===points.length){active=points.slice();pending=[];cursor=0;age=0;phase="grow";}
      return;
    }
    if(phase==="grow"){
      age++;
      if(mode==="meal" && age%4===0)
        for(const p of active)set(p.x+variants[index][1]+1,100,p.z,age%8===0?"minecraft:redstone_block":"minecraft:air");
      for(const p of active)if(found(p))pending.push(p);
      active=active.filter(p=>!pending.includes(p));
      if(pending.length){phase="scan";return;}
      if(age>2400){out("TIMEOUT",{variant:variants[index],mode,remaining:active.length});phase="done";}
      return;
    }
    if(phase==="scan"){
      if(pending.length){
        const p=pending.shift();
        if(mode==="meal"){
          const width=variants[index][1];
          set(p.x+width+1,100,p.z,"minecraft:air");set(p.x+width,100,p.z,"minecraft:air");
        }
        out("TREE",{variant:variants[index],mode,...scan(p)});
        return;
      }
      if(active.length){phase="grow";return;}
      if(mode==="natural" && variants[index][0]!=="azalea"){mode="meal";}
      else {mode="natural";index++;}
      if(index===variants.length){out("DONE",{});phase="done";return;}
      if(variants[index][0]==="azalea")mode="meal";
      cursor=0;phase="prepare";
    }
  }catch(e){out("ERROR",{phase,index,mode,error:String(e),stack:String(e.stack)});phase="done";}
},5);
