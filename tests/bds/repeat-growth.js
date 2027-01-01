// Test only. Requires the GameTest level and the simulated-player module.
import { system, world, GameMode, Direction, ItemStack } from '@minecraft/server';
import { spawnSimulatedPlayer } from '@minecraft/server-gametest';
import { variants, prepare, pulse, grown, snapshot, setMealProvider } from './native-capture.js';

const emit = (event, data) => console.warn('NATIVESAT ' + event + ' ' + JSON.stringify(data));
const species = [...variants, ['flowering_azalea', 1]];
const rounds = 8;
const slots = [-60, -20, 20, 60];
let phase = 'init', start, wave = 0, mode, plots, cursor, age;

// A separate supported player per slot avoids cross-plot item cooldowns. The
// platform is in the gap between cleared volumes and outside the capture box.
const players = new Map();
setMealProvider(p => {
  let player = players.get(p.slot);
  if (!player) {
    const dimension = world.getDimension('overworld');
    const x = p.x, z = p.z + 19;
    dimension.getBlock({x, y:99, z}).setType('minecraft:stone');
    player = spawnSimulatedPlayer({x:x+0.5, y:100, z:z+0.5, dimension},
      'VTRepeat' + p.slot, GameMode.survival);
    players.set(p.slot, player);
  }
  player.useItemOnBlock(new ItemStack('minecraft:bone_meal', 1),
    {x:p.x, y:p.y, z:p.z}, Direction.Up);
});

// A slot always keeps the same species. Preserve timing even after early successes.
system.runInterval(() => {
  if (phase === 'done') return;
  try {
    const d = world.getDimension('overworld');
    const tick = system.currentTick;
    if (phase === 'init') {
      d.runCommand('tickingarea remove_all');
      d.runCommand('gamerule randomtickspeed 0');
      d.runCommand('gamerule dodaylightcycle false');
      d.runCommand('gamerule doweathercycle false');
      d.runCommand('time set day');
      d.runCommand('weather clear');
      if (!d.runCommand('tickingarea add -80 80 -80 79 160 79 repeatGrowth').successCount)
        throw Error('No ticking area');
      start = tick;
      emit('BEGIN', {tick, rounds, species});
      phase = 'wait';
      return;
    }
    if (phase === 'wait') {
      if (tick - start < 100) return;
      for (const x of [-79, 78]) for (const z of [-79, 78])
        if (!d.getBlock({x, y:100, z})) throw Error('Unloaded plot');
      phase = 'schedule';
    }
    if (phase === 'schedule') {
      if (wave === 2 * rounds) {
        emit('DONE', {wave, tick});
        phase = 'done';
        return;
      }
      mode = wave % 2 ? 'natural' : 'meal';
      plots = species.map(([s, width], i) => ({
        variant:[s, width], mode, round:Math.floor(wave / 2), slot:i,
        x:slots[Math.floor(i / 4)], y:100, z:slots[i % 4], attempts:[]
      })).filter(p => mode === 'meal' || !p.variant[0].endsWith('azalea'));
      cursor = 0;
      phase = 'prepare';
    }
    if (phase === 'prepare') {
      // Do not reuse remembered bounds. Fully clear and rebuild each plot.
      for (let k=0; k<2 && cursor<plots.length; k++, cursor++) {
        const p = plots[cursor];
        prepare(p, p.variant[0], p.variant[1], mode);
        p.planted = tick;
      }
      if (cursor === plots.length) {
        d.runCommand('gamerule randomtickspeed ' + (mode === 'natural' ? 400 : 0));
        for (const p of plots) p.enabled = tick;
        age = 0;
        phase = 'grow';
      }
      return;
    }
    age++;
    const end = age >= (mode === 'meal' ? 240 : 400);
    for (const p of plots) {
      if (p.status) continue;
      const [s, width] = p.variant;
      if (mode === 'meal' && (age - 1) % 10 === p.slot % 10 && !grown(p, s)) {
        pulse(p, width, age);
        p.attempts.push(tick);
      }
      if (grown(p, s)) {
        const result = snapshot(p, s, false, false, true);
        p.status = !result.logs || result.boundary ? 'rejected' : 'tree';
        emit('REPEAT', {...p, tick, logs:result.logs, boundary:result.boundary, shape:result.shape});
      } else if (end) {
        p.status = 'timeout';
        emit('REPEAT', {...p, tick});
      }
    }
    if (end) {
      d.runCommand('gamerule randomtickspeed 0');
      emit('WAVE', {wave, mode, tick, successes:plots.filter(p => p.status === 'tree').length});
      wave++;
      phase = 'schedule';
    }
  } catch(e) {
    emit('ERROR', {phase, wave, error:String(e), stack:String(e.stack)});
    phase = 'done';
  }
}, 1);
