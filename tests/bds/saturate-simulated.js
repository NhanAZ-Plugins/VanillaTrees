// Optional collector bootstrap for worlds with the Beta APIs experiment enabled.
import { GameMode, Direction, ItemStack, world } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { setMealProvider } from './native-capture.js';
import './saturate-native.js';

const players=new Map();
setMealProvider(p=>{
  const lane=Math.round(p.x/224);
  // Each player services one column of plots, avoiding item-use cooldown contention.
  const column=Math.max(0,Math.min(3,Math.floor((p.x-lane*224+60)/40)));
  const key=`${lane}:${column}`;
  let player=players.get(key);
  if(!player) {
    const dimension=world.getDimension('overworld');
    player=spawnSimulatedPlayer({x:lane*224+72,y:101,z:68+column,dimension},
      `VTM${lane}_${column}`,GameMode.survival);
    players.set(key,player);
  }
  player.useItemOnBlock(new ItemStack('minecraft:bone_meal',1),
    {x:p.x,y:100,z:p.z},Direction.Up);
});
