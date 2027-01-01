import { system, world } from '@minecraft/server';
import { prepare, snapshot, remember } from './native-capture.js';

const emit=(event,data)=>console.warn('VTSAP '+event+' '+JSON.stringify(data));
const cases=[['flat',null],['center',[0,3,0]],['near',[1,3,0]],
  ['branch3',[3,5,0]],['branch4',[4,6,0]],['outer',[3,8,0]]];
const species=[['acacia','savanna_tree_feature'],['cherry','cherry_tree_feature']];
const slots=[2052,2090,2128,2166];
let phase='init', tick=0, wave=0, index=0, plots=[];
system.runInterval(()=>{
  try{
    const d=world.getDimension('overworld'),now=system.currentTick;
    if(phase==='done')return;
    if(phase==='init'){
      d.runCommand('tickingarea remove_all');d.runCommand('gamerule randomtickspeed 0');
      if(!d.runCommand('tickingarea add 2032 80 2032 2191 160 2191 vtObs').successCount)throw Error('No ticking area');
      tick=now;phase='wait';return;
    }
    if(phase==='wait'){
      if(now-tick<100)return;
      for(const x of [2032,2191])for(const z of [2032,2191])if(!d.getBlock({x,y:100,z}))return;
      phase='prepare';
    }
    if(phase==='prepare'){
      if(wave===32){emit('DONE',{wave});phase='done';return;}
      if(index===0)plots=species.flatMap(([s,feature])=>cases.map(([name,stone])=>({s,feature,name,stone})))
        .map((p,i)=>({...p,x:slots[Math.floor(i/4)],y:100,z:slots[i%4]}));
      for(let n=0;n<2 && index<plots.length;n++,index++){
        const p=plots[index];prepare(p,p.s,1,'natural');
        d.getBlock({x:p.x,y:100,z:p.z}).setType('minecraft:air');
        if(p.stone){
          const [x,y,z]=p.stone;
          d.getBlock({x:p.x+x,y:100+y,z:p.z+z}).setType('minecraft:stone');
        }
      }
      if(index===plots.length){index=0;phase='place';}
      return;
    }
    if(phase==='place'){
      const p=plots[index],origin={x:p.x,y:100,z:p.z};
      let placed=false;
      try{placed=d.placeFeature('minecraft:'+p.feature,origin,true);}
      catch(e){if(!String(e).includes('could not be placed'))throw e;}
      const result=snapshot(p,p.s,true);
      remember(p,result,p.s);
      const stone=p.stone?d.getBlock({x:p.x+p.stone[0],y:100+p.stone[1],z:p.z+p.stone[2]}).typeId:null;
      emit('TREE',{variant:[p.s,1],mode:p.name,round:wave,status:placed?'tree':'failed',
        x:p.x,y:100,z:p.z,logs:result.logs,stone,shape:result.shape});
      if(++index===plots.length){index=0;wave++;phase='prepare';}
    }
  }catch(e){emit('ERROR',{phase,wave,index,error:String(e),stack:String(e.stack)});phase='done';}
},1);
