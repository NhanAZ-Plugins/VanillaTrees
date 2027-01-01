<?php
// Disposable Axolotl-PM integration test for placed mangrove vines.
namespace VTMangrovePlacement;

use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\format\io\GlobalBlockStateHandlers;

final class Main extends PluginBase{
    protected function onEnable() : void{
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            try{
                $world = $this->getServer()->getWorldManager()->getDefaultWorld();
                $grower = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees')->getTreeGrower();
                for($x=246;$x<=282;++$x) for($z=246;$z<=282;++$z) for($y=199;$y<=245;++$y){
                    $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
                }
                $serializer = GlobalBlockStateHandlers::getSerializer();
                $sapling = StringToItemParser::getInstance()->parse('mangrove_propagule')->getBlock();
                $seed = 0; $positions = []; $vines = []; $checked = 0;
                $advance = null;
                $advance = function() use (&$advance,&$seed,&$positions,&$vines,&$checked,$world,$grower,$serializer,$sapling) : void{
                    try{
                        foreach($vines as [$x,$y,$z,$bits]){
                            $state = $serializer->serialize($world->getBlockAt($x,$y,$z)->getStateId());
                            if($state->getName() !== 'minecraft:vine' ||
                                $state->getState('vine_direction_bits')?->getValue() !== $bits){
                                throw new \RuntimeException("Vine changed at $x:$y:$z for seed $seed");
                            }
                            ++$checked;
                        }
                        foreach($positions as [$x,$y,$z]){ $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false); }
                        if($seed === 8){
                            if($checked === 0){ throw new \RuntimeException('No vines placed'); }
                            $this->getLogger()->info("VTMANGROVE PASS $checked vines across $seed seeds");
                            $this->getServer()->shutdown();
                            return;
                        }
                        $world->setBlockAt(264,199,264,VanillaBlocks::GRASS(),false);
                        $world->setBlockAt(264,200,264,clone $sapling,false);
                        $tx = $grower->generate($world->getBlockAt(264,200,264),'mangrove',$seed++);
                        if($tx === null){ throw new \RuntimeException('No mangrove transaction'); }
                        $positions = $vines = [];
                        foreach($tx->getBlocks() as [$x,$y,$z,$block]){
                            $positions[] = [$x,$y,$z];
                            $state = $serializer->serialize($block->getStateId());
                            if($state->getName() === 'minecraft:vine'){
                                $vines[] = [$x,$y,$z,$state->getState('vine_direction_bits')?->getValue()];
                            }
                        }
                        if(!$tx->apply()){ throw new \RuntimeException('Transaction rejected'); }
                        $this->getScheduler()->scheduleDelayedTask(new ClosureTask($advance),20);
                    }catch(\Throwable $e){
                        $this->getLogger()->error('VTMANGROVE FAIL '.$e->getMessage());
                        $this->getServer()->shutdown();
                    }
                };
                $advance();
            }catch(\Throwable $e){
                $this->getLogger()->error('VTMANGROVE FAIL '.$e->getMessage());
                $this->getServer()->shutdown();
            }
        }),100);
    }
}
