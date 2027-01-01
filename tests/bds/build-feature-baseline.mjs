import { createReadStream, writeFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { features, featureJob, observeFeature, featureSummary } from './feature-rules.js';

const [output,...logs]=process.argv.slice(2);
if(!output||!logs.length) throw Error('Usage: node build-feature-baseline.mjs <baseline.js> <server.log>...');
const jobs=new Map(features.map(([key,feature])=>[key,featureJob(key,feature)]));
for(const log of logs) {
  const lines=createInterface({input:createReadStream(log),crlfDelay:Infinity});
  for await(const line of lines) {
    const marker='NATIVESAT SAMPLE ', at=line.indexOf(marker);
    if(at<0) continue;
    const {key,seq,blocks}=JSON.parse(line.slice(at+marker.length)), job=jobs.get(key);
    if(!job || seq!==job.n+1) throw Error('Invalid sequence '+key+':'+seq);
    observeFeature(job,blocks);
  }
}
const baseline={};
for(const [key,j] of jobs) {
  baseline[key]={n:j.n,full:[...j.full],wood:[...j.wood],local:[...j.local],metrics:j.metrics,status:j.status,failures:j.failures};
  console.log(JSON.stringify(featureSummary(j)));
}
writeFileSync(output,'export const baseline = '+JSON.stringify(baseline)+';\n');
