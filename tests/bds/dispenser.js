import { world, system, BlockPermutation, ItemStack } from "@minecraft/server";

const dim = () => world.getDimension("overworld");
const points = [];
for (let x = -48; x <= 48; x += 24)
  for (let z = -48; z <= 48; z += 24) points.push({x,z});
const out = (kind, data) => console.warn("OAKVERIFY " + kind + " " + JSON.stringify(data));
const block = (x,y,z) => dim().getBlock({x,y,z});
const set = (x,y,z,id) => block(x,y,z).setType(id);
const isLog = id => id === "minecraft:oak_log" || id === "minecraft:log";
let phase = "init", mode = "meal", batch = 0, cursor = 0, age = 0;
let active = [], pending = [], measured = [];
function prepare(p) {
  const {x,z} = p;
  dim().runCommand("fill "+(x-10)+" 100 "+(z-10)+" "+(x+10)+" 123 "+(z+10)+" air");
  set(x,99,z,"minecraft:grass_block");
  set(x,100,z,"minecraft:oak_sapling");
  if (mode === "meal") {
    block(x+1,100,z).setPermutation(BlockPermutation.resolve("minecraft:dispenser", {facing_direction:4}));
    const c = block(x+1,100,z).getComponent("minecraft:inventory").container;
    c.setItem(0, new ItemStack("minecraft:bone_meal", 64));
    set(x+2,100,z,"minecraft:redstone_block");
  }
}
function scan(p) {
  const {x,z} = p;
  let logs = 0, sideLogs = 0, maxLog = 0, maxLeaf = 0, axes = {};
  for (let dx=-10; dx<=10; dx++) for (let dz=-10; dz<=10; dz++)
    for (let dy=0; dy<24; dy++) {
      const b = block(x+dx,100+dy,z+dz);
      if (isLog(b.typeId)) {
        logs++; if(dx!==0 || dz!==0) sideLogs++;
        maxLog=Math.max(maxLog,dy+1);
        const axis=String(b.permutation.getState("pillar_axis") ?? "unknown");
        axes[axis]=(axes[axis]??0)+1;
      } else if (b.typeId.includes("leaves")) {
        maxLeaf=Math.max(maxLeaf,Math.abs(dx),Math.abs(dz));
      }
    }
  return {logs,sideLogs,maxLog,maxLeaf,axes};
}
system.runInterval(() => {
  try {
    if (phase === "init") {
      dim().runCommand("tickingarea add -64 90 -64 63 130 63 oakverify");
      dim().runCommand("gamerule randomtickspeed 0");
      out("INIT",{version:"1",points:points.length});
      phase="prepare"; cursor=0; return;
    }
    if (phase === "prepare") {
      prepare(points[cursor++]);
      if(cursor===points.length){active=points.slice();cursor=0;age=0;phase="grow";out("START",{mode,batch});}
      return;
    }
    if (phase === "grow") {
      age++;
      if (mode==="meal" && age%4===0) {
        for(const p of active) set(p.x+2,100,p.z,age%8===0 ? "minecraft:redstone_block" : "minecraft:air");
      }
      for(const p of active) if(isLog(block(p.x,100,p.z).typeId)) {
        pending.push(p);
      }
      active=active.filter(p=>!pending.includes(p));
      if(pending.length) { phase="scan"; return; }
      if(age>400) { out("TIMEOUT",{mode,batch,remaining:active.length}); phase="done"; }
      return;
    }
    if (phase === "scan") {
      const p=pending.shift();
      if(mode==="meal") {
        const remaining=block(p.x+1,100,p.z).getComponent("minecraft:inventory").container.getItem(0)?.amount ?? 0;
        p.used=64-remaining;
        set(p.x+2,100,p.z,"minecraft:air");
        set(p.x+1,100,p.z,"minecraft:air");
      }
      measured.push({...scan(p),mealUsed:p.used});
      if(!pending.length) {
        if(active.length) { phase="grow"; return; }
        out("BATCH",{mode,batch,trees:measured});
        measured=[]; batch++;
        if(batch===4) {phase="done";out("DONE",{});return;}
        cursor=0;phase="prepare";
      }
    }
  } catch(e) { out("ERROR",{phase,mode,batch,error:String(e),stack:String(e.stack)});phase="done"; }
}, 5);