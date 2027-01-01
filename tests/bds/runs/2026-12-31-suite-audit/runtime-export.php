<?php
// Test-only exporter. Clears a fixed area of the disposable Axolotl-PM world.
namespace VTExport;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
final class Main extends PluginBase{
 protected function onEnable() : void{
  $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
   try{
    $w=$this->getServer()->getWorldManager()->getDefaultWorld();
    $g=$this->getServer()->getPluginManager()->getPlugin('VanillaTrees')->getTreeGrower();
    for($x=246;$x<=282;++$x) for($z=246;$z<=282;++$z) for($y=199;$y<=245;++$y) $w->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
    $out=fopen($this->getDataFolder().'generated.jsonl','wb');
    $serializer=GlobalBlockStateHandlers::getSerializer();
    $variants=[['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],['azalea',1],['flowering_azalea',1]];
    foreach($variants as [$species,$width]){
     $name=in_array($species,['azalea','flowering_azalea'],true)?$species:($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
     $sap=StringToItemParser::getInstance()->parse($name)->getBlock();
     for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){$w->setBlockAt(264+$dx,199,264+$dz,VanillaBlocks::GRASS(),false);$w->setBlockAt(264+$dx,200,264+$dz,clone $sap,false);}
     for($seed=0;$seed<128;++$seed){
      $tx=$g->generate($w->getBlockAt(264,200,264),$species,$seed);
      if($tx===null) throw new \RuntimeException("Null $species $seed");
      $shape=[];
      foreach($tx->getBlocks() as [$x,$y,$z,$b]){
       $state=$serializer->serialize($b->getStateId()); $n=str_replace('minecraft:','',$state->getName()); $axis='_';
       if(str_ends_with($n,'_log')){$k='l';$axis=$state->getState('pillar_axis')?->getValue()??'y';}
       elseif($n==='azalea_leaves')$k='a'; elseif($n==='azalea_leaves_flowered')$k='b';
       elseif($n==='red_poplar_leaves')$k='c'; elseif($n==='orange_poplar_leaves')$k='o'; elseif($n==='yellow_poplar_leaves')$k='y';
       elseif(str_ends_with($n,'_leaves'))$k='f'; elseif($n==='mangrove_roots')$k='r'; elseif($n==='muddy_mangrove_roots')$k='m';
       elseif(in_array($n,['dirt_with_roots','rooted_dirt'],true))$k='d'; elseif($n==='hanging_roots')$k='h';
       elseif($n==='vine'){$k='v';$axis=$state->getState('vine_direction_bits')?->getValue()??0;} elseif($n==='pink_petals')$k='p'; elseif($n==='moss_carpet')$k='g'; elseif($n==='mangrove_propagule')$k='s';
       else continue;
       $shape[]=[$x-264,$y-200,$z-264,$k,(string)$axis];
      }
      fwrite($out,json_encode(['variant'=>[$species,$width],'seed'=>$seed,'shape'=>$shape],JSON_THROW_ON_ERROR)."\n");
     }
    }
    fclose($out); $this->getLogger()->info('VTEXPORT PASS');
   }catch(\Throwable $e){$this->getLogger()->error('VTEXPORT FAIL '.$e->getMessage().' '.$e->getTraceAsString());}
   finally{$this->getServer()->shutdown();}
  }),100);
 }
}
