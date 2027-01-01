// Canonicalize rotations/reflections about the centre of the sapling footprint.
// The offline auditor also compares canonical voxel strings without hashing.
export function fingerprints(shape,width) {
  const voxels=shape.split('.').filter(Boolean).map(t=>{
    const suffix=/v1[0-5]$/.test(t) ? 3 : 2;
    const n=parseInt(t.slice(0,-suffix),36);
    return [n%37-18,Math.floor(n/1369)-8,Math.floor(n/37)%37-18,t.slice(-suffix,1-suffix),t.slice(1-suffix)];
  });
  let full=null, wood=null;
  for(let turn=0;turn<8;turn++) {
    const all=[], stem=[];
    for(const [ox,y,oz,k,a] of voxels) {
      let x=2*ox-(width-1), z=2*oz-(width-1), axis=a;
      if(turn&4) x=-x;
      for(let j=0;j<(turn&3);j++) [x,z]=[-z,x];
      if((turn&1) && (axis==='x'||axis==='z')) axis=axis==='x'?'z':'x';
      const value=`${x},${y},${z},${k},${axis}`;
      all.push(value);
      if('lrmdh'.includes(k)) stem.push(value);
    }
    const a=all.sort().join(';'), b=stem.sort().join(';');
    if(full===null || a<full) full=a;
    if(wood===null || b<wood) wood=b;
  }
  return {full:hash(full),wood:hash(wood)};
}
function hash(s) {
  let a=2166136261, b=5381;
  for(let i=0;i<s.length;i++) {
    const c=s.charCodeAt(i);
    a=Math.imul(a^c,16777619)>>>0;
    b=(Math.imul(b,33)^c)>>>0;
  }
  return a.toString(16).padStart(8,'0')+b.toString(16).padStart(8,'0');
}
