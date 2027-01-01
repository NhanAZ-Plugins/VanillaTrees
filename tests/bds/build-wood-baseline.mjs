import fs from 'node:fs';
import zlib from 'node:zlib';
import { woodState, observeWood, serializeWood, woodSummary } from './wood-rules.js';

const [archive,output,...keys]=process.argv.slice(2);
if(!archive || !output || !keys.length) throw Error('Usage: node build-wood-baseline.mjs archive.jsonl.gz output.js key...');
const wanted=new Set(keys), jobs={}, states={};
for(const key of wanted) {
  jobs[key]={n:0,full:new Set(),wood:new Set(),status:'collecting'};
  states[key]=woodState();
}
for(const line of zlib.gunzipSync(fs.readFileSync(archive)).toString('utf8').split('\n')) {
  if(!line) continue;
  const r=JSON.parse(line), key=r.variant.join(':')+':'+r.mode;
  if(!wanted.has(key)) continue;
  const job=jobs[key];
  if(r.seq!==job.n+1) throw Error('Invalid sequence '+key+'/'+r.seq);
  job.n++;job.wood.add(r.wood);if(r.full) job.full.add(r.full);
  observeWood(states[key],r.shape,job.n);
}
const result={};
for(const key of wanted) {
  if(!jobs[key].n) throw Error('No samples for '+key);
  result[key]={...jobs[key],full:[...jobs[key].full],wood:[...jobs[key].wood],rules:serializeWood(states[key])};
  console.log(key,JSON.stringify(woodSummary(states[key])));
}
fs.writeFileSync(output,'export const baseline = '+JSON.stringify(result)+';\n');
