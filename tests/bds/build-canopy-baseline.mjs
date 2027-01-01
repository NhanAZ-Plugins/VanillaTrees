// Reconstruct the collector's resumable canopy state from full BDS samples.
import fs from 'node:fs';
import zlib from 'node:zlib';
import { canopyState, observeCanopy, canopySummary, serializeCanopy } from './canopy-rules.js';

const [archive,base,output,report]=process.argv.slice(2);
if(!archive || !base || !output) throw Error('Usage: node build-canopy-baseline.mjs archive.jsonl.gz baseline.js output.js [report.json]');
const text=fs.readFileSync(base,'utf8').trim();
const initial=JSON.parse(text.slice('export const baseline = '.length,-1));
const states={};
for(const [key,value] of Object.entries(initial)) states[key]=canopyState(value.canopy);
const lines=zlib.gunzipSync(fs.readFileSync(archive)).toString('utf8').split('\n');
const counts={};
for(const line of lines) {
  if(!line) continue;
  const r=JSON.parse(line);
  if(!r.full) continue;
  const key=r.variant.join(':')+':'+r.mode;
  const n=counts[key]=(counts[key]??0)+1;
  if(r.seq!==n || !states[key]) throw Error('Invalid sample sequence '+key+'/'+r.seq);
  observeCanopy(states[key],r.shape,n);
}
const summary={};
for(const [key,state] of Object.entries(states)) {
  if(counts[key]!==initial[key].n) throw Error('Baseline count mismatch '+key);
  initial[key].canopy=serializeCanopy(state);
  summary[key]={n:counts[key],metrics:canopySummary(state)};
}
fs.writeFileSync(output,'export const baseline = '+JSON.stringify(initial)+';\n');
if(report) fs.writeFileSync(report,JSON.stringify(summary,null,2)+'\n');
