import { createReadStream, writeFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { featureJob, observeFeature, featureSummary } from './feature-rules.js';

const [output,...logs]=process.argv.slice(2);
if(!output||!logs.length) throw Error('Usage: node build-world-baseline.mjs <output.js> <server.log>...');
const job=featureJob('tall_mangrove','tall_mangrove_tree_feature');
job.maxSamples=32768;
for(const log of logs) {
  const lines=createInterface({input:createReadStream(log),crlfDelay:Infinity});
  for await(const line of lines) {
    const marker='NATIVESAT SAMPLE ',at=line.indexOf(marker);
    if(at<0) continue;
    const {key,seq,blocks}=JSON.parse(line.slice(at+marker.length));
    if(key!=='tall_mangrove') continue;
    if(seq!==job.n+1) throw Error('Invalid sequence '+seq);
    observeFeature(job,blocks);
  }
}
const baseline={tall_mangrove:{n:job.n,full:[...job.full],wood:[...job.wood],local:[...job.local],
  metrics:job.metrics,status:'collecting',failures:0}};
console.log(JSON.stringify(featureSummary(job)));
writeFileSync(output,"export const only = 'tall_mangrove';\nexport const baseline = "+JSON.stringify(baseline)+';\n');
