// Merge independent BDS streams in observation order and stop at local saturation.
import { openSync, closeSync, readSync, writeSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { featureJob, observeFeature, featureSummary } from './feature-rules.js';

const [config, output, ...roots] = process.argv.slice(2);
if(!config || !output || !roots.length) throw Error('Usage: node merge-live-world.mjs <baseline.js> <output.jsonl> <run-root>...');
const { baseline } = await import(pathToFileURL(config).href);
const old = baseline.tall_mangrove;
const job = featureJob('tall_mangrove', 'tall_mangrove_tree_feature');
Object.assign(job, old, { full:new Set(old.full), wood:new Set(old.wood), local:new Set(old.local), maxSamples:131072 });
const streams = roots.map(root => ({root, offset:0, pending:'', done:false, path:root+'/shard-0/instances/oaktest/logs/server.log'}));
const out = openSync(output, 'w'), buffer = Buffer.alloc(262144);
let nextReport = job.n + 1024;
try {
  while(job.metrics.local.status !== 'saturated' && job.n < job.maxSamples) {
    let activity = false;
    for(const s of streams) {
      if(!existsSync(s.path) || statSync(s.path).size <= s.offset) continue;
      const fd = openSync(s.path, 'r');
      let count;
      try { count = readSync(fd, buffer, 0, buffer.length, s.offset); } finally { closeSync(fd); }
      s.offset += count; activity ||= count > 0;
      const lines = (s.pending + buffer.toString('utf8', 0, count)).split('\n');
      s.pending = lines.pop();
      for(const line of lines) {
        if(line.includes('NATIVESAT DONE ') || line.includes('NATIVESAT ERROR ')) s.done = true;
        const marker = 'NATIVESAT SAMPLE ', i = line.indexOf(marker);
        if(i < 0) continue;
        const sample = JSON.parse(line.slice(i + marker.length));
        if(sample.key !== 'tall_mangrove') continue;
        if(job.metrics.local.status === 'saturated' || job.n >= job.maxSamples) break;
        observeFeature(job, sample.blocks);
        sample.seq = job.n;
        writeSync(out, JSON.stringify(sample)+'\n');
      }
    }
    if(streams.every(s => s.done)) break;
    if(job.n >= nextReport) { console.log(JSON.stringify(featureSummary(job))); nextReport = job.n + 1024; }
    if(!activity) await new Promise(resolve => setTimeout(resolve, 1000));
  }
  const final = featureSummary(job);
  writeFileSync(output+'.summary.json', JSON.stringify(final, null, 2)+'\n');
  console.log('FINAL '+JSON.stringify(final));
} finally {
  closeSync(out);
  for(const root of roots) writeFileSync(root+'/STOP', 'Coordinator finished.\n');
}
