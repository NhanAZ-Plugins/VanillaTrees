// Continue a world-feature baseline with a merged JSONL stream.
import { createReadStream, writeFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { pathToFileURL } from 'node:url';
import { featureJob, observeFeature, featureSummary } from './feature-rules.js';

const [config, samples, output] = process.argv.slice(2);
if(!config || !samples || !output) throw Error('Usage: node advance-world-baseline.mjs <baseline.js> <samples.jsonl> <output.js>');
const { baseline } = await import(pathToFileURL(config).href);
const old = baseline.tall_mangrove;
const job = featureJob('tall_mangrove', 'tall_mangrove_tree_feature');
Object.assign(job, old, { full:new Set(old.full), wood:new Set(old.wood), local:new Set(old.local), maxSamples:131072 });
for await(const line of createInterface({ input:createReadStream(samples), crlfDelay:Infinity })) {
  const sample = JSON.parse(line);
  if(sample.key !== job.key || sample.seq !== job.n+1) throw Error('Invalid sample '+sample.seq);
  observeFeature(job, sample.blocks);
}
console.log(JSON.stringify(featureSummary(job)));
const next = { tall_mangrove:{ n:job.n, full:[...job.full], wood:[...job.wood], local:[...job.local],
  metrics:job.metrics, status:'collecting', failures:0 } };
writeFileSync(output, "export const only = 'tall_mangrove';\nexport const baseline = "+JSON.stringify(next)+';\n');
