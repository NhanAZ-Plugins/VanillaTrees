<?php
// Test-only matrix. Clears a fixed area of the disposable Axolotl-PM world.
namespace VTMatrix;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
final class Main extends PluginBase{
 protected function onEnable() : void{
  $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
   try{
    $w=$this->getServer()->getWorldManager()->getDefaultWorld();
    $g=$this->getServer()->getPluginManager()->getPlugin('VanillaTrees')->getTreeGrower();
    $prop=new \ReflectionProperty($g,'fungi'); $fungi=$prop->getValue($g);
    $stream=$this->getResource('cases.json'); $cases=json_decode(stream_get_contents($stream),true,512,JSON_THROW_ON_ERROR); fclose($stream);
    $block=static function(string $name){
     if($name==='grass_block') return VanillaBlocks::GRASS(); if($name==='clay') return VanillaBlocks::CLAY();
     $result=StringToItemParser::getInstance()->parse($name)?->getBlock(); if($result===null || $result->getTypeId()===\pocketmine\block\BlockTypeIds::AIR) throw new \RuntimeException("Invalid block $name"); return $result;
    };
    for($x=258;$x<=270;++$x) for($z=258;$z<=270;++$z) for($y=199;$y<=210;++$y) $w->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
    $out=['trees'=>[],'fungi'=>[]];
    foreach($cases['growth_matrix'] as $case){
     $s=$case['s']; $width=in_array($s,['dark_oak','pale_oak'],true)?2:1;
     for($x=263;$x<=266;++$x) for($z=263;$z<=266;++$z){$w->setBlockAt($x,200,$z,VanillaBlocks::AIR(),false);$w->setBlockAt($x,202,$z,VanillaBlocks::AIR(),false);}
     $name=in_array($s,['azalea','flowering_azalea'],true)?$s:($s==='mangrove'?'mangrove_propagule':$s.'_sapling');
     $sap=$block($name);$soil=$block($case['soil']);
     for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){$w->setBlockAt(264+$dx,199,264+$dz,$soil,false);$w->setBlockAt(264+$dx,200,264+$dz,clone $sap,false);}
     if($case['obstacle']==='center_above') $w->setBlockAt(264,202,264,VanillaBlocks::STONE(),false);
     if($case['obstacle']==='side_above') $w->setBlockAt(265,202,264,VanillaBlocks::STONE(),false);
     $success=0;for($seed=0;$seed<64;++$seed){if($g->generate($w->getBlockAt(264,200,264),$s,$seed)!==null) ++$success;}
     $out['trees'][]=['case'=>$case,'plugin_valid_seeds'=>$success,'seeds_tested'=>64];
    }
    foreach($cases['fungal_rules'] as $case){
     $s=$case['plant'];$test=$case['test'];
     for($x=263;$x<=265;++$x) for($y=200;$y<=205;++$y) $w->setBlockAt($x,$y,264,VanillaBlocks::AIR(),false);
     $soil=str_ends_with($test,'_obstacle') ? (str_starts_with($s,'crimson')?'crimson_nylium':(str_starts_with($s,'warped')?'warped_nylium':'mycelium')) : $test;
     $w->setBlockAt(264,199,264,$block($soil),false);$w->setBlockAt(264,200,264,$block($s),false);
     if($test==='stem_obstacle')$w->setBlockAt(264,203,264,VanillaBlocks::STONE(),false);
     if($test==='side_obstacle')$w->setBlockAt(263,203,264,VanillaBlocks::STONE(),false);
     $success=0;for($seed=0;$seed<64;++$seed){if($fungi->generate($w,264,200,264,$s,$seed,true)!==null)++$success;}
     $out['fungi'][]=['case'=>$case,'plugin_valid_seeds'=>$success,'seeds_tested'=>64];
    }
    file_put_contents($this->getDataFolder().'matrix.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    $this->getLogger()->info('VTMATRIX PASS');
   }catch(\Throwable $e){$this->getLogger()->error('VTMATRIX FAIL '.$e->getMessage().' '.$e->getTraceAsString());}
   finally{$this->getServer()->shutdown();}
  }),100);
 }
}