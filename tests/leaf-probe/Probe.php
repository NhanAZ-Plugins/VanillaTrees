<?php

declare(strict_types=1);

namespace VanillaTreesLeafProbe;

use pocketmine\block\Leaves;
use pocketmine\block\VanillaBlocks;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use RuntimeException;
use Throwable;
use VanillaTrees\Main;
use VanillaTrees\TreePlacementTransaction;

final class Probe extends PluginBase{
    private array $results = [];

    private function check(bool $ok, string $name) : void{
        $this->results[$name] = $ok;
        if(!$ok){ throw new RuntimeException($name); }
    }

    protected function onEnable() : void{
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            try{
                $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
                if(!$plugin instanceof Main){ throw new RuntimeException('Plugin unavailable'); }
                $controller = (new \ReflectionProperty(Main::class, 'leafController'))->getValue($plugin);
                $world = $this->getServer()->getWorldManager()->getDefaultWorld();
                if($world === null){ throw new RuntimeException('World unavailable'); }
                $spawn = $world->getSpawnLocation();
                $x = (($spawn->getFloorX() >> 4) << 4) + 2;
                $z = (($spawn->getFloorZ() >> 4) << 4) + 8;
                $y = 250;
                $world->loadChunk($x >> 4, $z >> 4);
                $world->loadChunk(($x+20) >> 4, $z >> 4);
                for($i=0; $i<=20; ++$i){ $world->setBlockAt($x+$i,$y,$z,VanillaBlocks::AIR(),false); }
                // Exercise the public world-generation API with a real oak.
                $gx = $x+40;
                for($cx=(($gx-8) >> 4); $cx<=(($gx+8) >> 4); ++$cx){
                    for($cz=(($z-8) >> 4); $cz<=(($z+8) >> 4); ++$cz){ $world->loadChunk($cx,$cz); }
                }
                for($dx=-8; $dx<=8; ++$dx) for($dz=-8; $dz<=8; ++$dz){
                    for($dy=0; $dy<=15; ++$dy){ $world->setBlockAt($gx+$dx,$y+$dy,$z+$dz,VanillaBlocks::AIR(),false); }
                    $world->setBlockAt($gx+$dx,$y-1,$z+$dz,VanillaBlocks::DIRT(),false);
                }
                $oak = $plugin->getTreeGrower()->generateAt($world,$gx,$y,$z,'oak',1);
                $this->check($oak !== null && $oak->apply(), 'generated_oak');
                $store = (new \ReflectionProperty(Main::class, 'leafStore'))->getValue($plugin);
                $owned = 0;
                foreach($oak->getBlocks() as [$bx,$by,$bz,$block]){
                    if($block instanceof Leaves && $store->treeAt($world->getFolderName(),$bx,$by,$bz,$block->getLeavesType()->name) !== null){ ++$owned; }
                }
                $this->check($owned > 0, 'generated_oak_leaves_recorded');
                $tx = new TreePlacementTransaction($world,$controller);
                $tx->addBlockAt($x,$y,$z,VanillaBlocks::OAK_LOG());
                for($i=1; $i<=10; ++$i){
                    $tx->addBlockAt($x+$i,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false)->setCheckDecay(false));
                }
                $this->check($tx->apply(), 'placement');
                $leaf = $world->getBlockAt($x+10,$y,$z);
                $this->check($leaf instanceof Leaves, 'distant_leaf_exists');
                $world->setBlockAt($x+10,$y,$z,$leaf->setCheckDecay(true),false);
                $world->getBlockAt($x+10,$y,$z)->onRandomTick();
                $leaf = $world->getBlockAt($x+10,$y,$z);
                $this->check($leaf instanceof Leaves && !$leaf->isCheckDecay(), 'distant_leaf_retained');
                $world->setBlockAt($x+11,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false),false);
                $world->setBlockAt($x+12,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false),false);
                $world->setBlockAt($x+13,$y,$z,VanillaBlocks::OAK_LOG(),false);
                $world->setBlockAt($x+17,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false)->setCheckDecay(true),false);
                $world->getBlockAt($x+17,$y,$z)->onRandomTick();
                $this->check(!$world->getBlockAt($x+17,$y,$z) instanceof Leaves, 'untracked_leaf_uses_native_decay');
                $world->setBlockAt($x+18,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(true),false);
                $controller->changed($world,$x,$y,$z);
                $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
                $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world,$x,$y,$z) : void{
                    try{
                        $leaf = $world->getBlockAt($x+10,$y,$z);
                        if($leaf instanceof Leaves){
                            $world->setBlockAt($x+10,$y,$z,$leaf->setCheckDecay(true),false);
                            $world->getBlockAt($x+10,$y,$z)->onRandomTick();
                        }
                        $this->check($world->getBlockAt($x+10,$y,$z) instanceof Leaves, 'external_wood_supports_canopy');
                        $controller = (new \ReflectionProperty(Main::class, 'leafController'))->getValue(
                            $this->getServer()->getPluginManager()->getPlugin('VanillaTrees'));
                        $controller->changed($world,$x+13,$y,$z);
                        $world->setBlockAt($x+13,$y,$z,VanillaBlocks::AIR(),false);
                        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world,$x,$y,$z) : void{
                            try{
                                $leaf = $world->getBlockAt($x+10,$y,$z);
                                $this->check($leaf instanceof Leaves && $leaf->isCheckDecay(), 'rearmed_after_last_log');
                                for($i=1; $i<=10; ++$i){
                                    $block = $world->getBlockAt($x+$i,$y,$z);
                                    if($block instanceof Leaves){ $block->onRandomTick(); }
                                }
                                $remaining = 0;
                                for($i=1; $i<=10; ++$i){
                                    if($world->getBlockAt($x+$i,$y,$z) instanceof Leaves){ ++$remaining; }
                                }
                                $this->check($remaining === 0, 'unsupported_leaves_decay');
                                $this->check($world->getBlockAt($x+18,$y,$z) instanceof Leaves, 'persistent_leaf_untouched');
                            }catch(Throwable $e){ $this->results['fatal'] = $e->getMessage(); }
                            $this->finish();
                        }), 45);
                    }catch(Throwable $e){ $this->results['fatal'] = $e->getMessage(); $this->finish(); }
                }), 45);
            }catch(Throwable $e){
                $this->results['fatal'] = $e->getMessage();
                $this->finish();
            }
        }), 40);
    }

    private function finish() : void{
        file_put_contents($this->getServer()->getDataPath() . 'leaf-probe-results.json', json_encode($this->results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->getServer()->shutdown();
    }
}
