<?php

declare(strict_types=1);

namespace VanillaTreesLeafProbe;

use pocketmine\block\Leaves;
use pocketmine\block\VanillaBlocks;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use RuntimeException;
use Throwable;
use VanillaTrees\Main;

final class Probe extends PluginBase{
    /** @var array<string,bool|string> */
    private array $results = [];

    private function check(bool $ok, string $name) : void{
        $this->results[$name] = $ok;
        if(!$ok){ throw new RuntimeException($name); }
    }

    private function supported(object $controller, World $world, int $x, int $y, int $z) : bool{
        $cache = (new \ReflectionProperty($controller,'cache'))->getValue($controller);
        return ($cache[$world->getFolderName() . ":$x:$y:$z"][0] ?? null) === true;
    }

    /** @param \Closure():void $action */
    private function later(int $ticks, \Closure $action) : void{
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($action) : void{
            try{ $action(); }
            catch(Throwable $e){ $this->results['fatal'] = $e->getMessage(); $this->finish(); }
        }), $ticks);
    }

    protected function onEnable() : void{
        $this->later(40, function() : void{
            $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
            if(!$plugin instanceof Main){ throw new RuntimeException('Plugin unavailable'); }
            $controller = (new \ReflectionProperty(Main::class,'leafController'))->getValue($plugin);
            $world = $this->getServer()->getWorldManager()->getDefaultWorld();
            if($world === null){ throw new RuntimeException('World unavailable'); }
            $spawn = $world->getSpawnLocation();
            $x = (($spawn->getFloorX() >> 4) << 4) + 2;
            $z = (($spawn->getFloorZ() >> 4) << 4) + 8;
            $y = 250;
            for($cx = $x >> 4; $cx <= ($x+60) >> 4; ++$cx){ $world->loadChunk($cx,$z >> 4); }
            for($i=0; $i<=60; ++$i){ $world->setBlockAt($x+$i,$y,$z,VanillaBlocks::AIR(),false); }

            $tx = new BlockTransaction($world);
            $tx->addBlockAt($x,$y,$z,VanillaBlocks::OAK_LOG());
            for($i=1; $i<=12; ++$i){
                $tx->addBlockAt($x+$i,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false)->setCheckDecay(false));
            }
            $this->check($tx->apply(), 'placement');
            $leaf = $world->getBlockAt($x+12,$y,$z);
            if(!$leaf instanceof Leaves){ throw new RuntimeException('Missing leaf'); }
            $world->setBlockAt($x+12,$y,$z,$leaf->setCheckDecay(true),false);
            $world->getBlockAt($x+12,$y,$z)->onRandomTick();
            $this->later(80, fn() => $this->externalSupport($world,$controller,$x,$y,$z));
        });
    }

    private function externalSupport(World $world, object $controller, int $x, int $y, int $z) : void{
        $leaf = $world->getBlockAt($x+12,$y,$z);
        $this->check($leaf instanceof Leaves, 'connected_distant_leaf_retained');
        $this->check($this->supported($controller,$world,$x+12,$y,$z), 'connected_support_confirmed');
        if(!$leaf instanceof Leaves){ throw new RuntimeException('Missing leaf'); }
        $world->setBlockAt($x+12,$y,$z,$leaf->setCheckDecay(true),false);
        $world->getBlockAt($x+12,$y,$z)->onRandomTick();
        $leaf = $world->getBlockAt($x+12,$y,$z);
        $this->check($leaf instanceof Leaves && !$leaf->isCheckDecay(), 'connected_distant_leaf_protected');
        for($i=13; $i<20; ++$i){ $world->setBlockAt($x+$i,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false),false); }
        $world->setBlockAt($x+20,$y,$z,VanillaBlocks::OAK_LOG(),false);
        $controller->changed($world,$x,$y,$z);
        $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
        $this->later(80, function() use ($world,$controller,$x,$y,$z) : void{
            $leaf = $world->getBlockAt($x+12,$y,$z);
            $this->check($leaf instanceof Leaves, 'external_wood_retains_canopy');
            if(!$leaf instanceof Leaves){ throw new RuntimeException('Missing leaf'); }
            $world->setBlockAt($x+12,$y,$z,$leaf->setCheckDecay(true),false);
            $world->getBlockAt($x+12,$y,$z)->onRandomTick();
            $this->check($world->getBlockAt($x+12,$y,$z) instanceof Leaves, 'external_wood_prevents_decay');
            $this->later(80, fn() => $this->removeSupport($world,$controller,$x,$y,$z));
        });
    }

    private function removeSupport(World $world, object $controller, int $x, int $y, int $z) : void{
        $this->check($this->supported($controller,$world,$x+12,$y,$z), 'external_wood_support_confirmed');
        $controller->changed($world,$x+20,$y,$z);
        $world->setBlockAt($x+20,$y,$z,VanillaBlocks::AIR(),false);
        $world->setBlockAt($x+25,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(true),false);
        $this->later(80, function() use ($world,$controller,$x,$y,$z) : void{
            $leaf = $world->getBlockAt($x+12,$y,$z);
            $this->check($leaf instanceof Leaves && $leaf->isCheckDecay(), 'rearmed_after_last_log');
            for($i=1; $i<=12; ++$i){
                $block = $world->getBlockAt($x+$i,$y,$z);
                if($block instanceof Leaves && $block->isCheckDecay()){ $block->onRandomTick(); }
            }
            $remaining = 0;
            for($i=1; $i<=12; ++$i){ if($world->getBlockAt($x+$i,$y,$z) instanceof Leaves){ ++$remaining; } }
            $this->check($remaining === 0, 'unsupported_leaves_decay');
            $this->check($world->getBlockAt($x+25,$y,$z) instanceof Leaves, 'persistent_leaf_untouched');
            $this->testChunkBoundary($world,$controller,$x,$z);
        });
    }

    private function testChunkBoundary(World $world, object $controller, int $x, int $z) : void{
        $edge = (($x >> 4) + 2) << 4;
        $y = 252;
        $cz = $z >> 4;
        $cx = $edge >> 4;
        $world->loadChunk($cx-1,$cz);
        $world->loadChunk($cx,$cz);
        $world->setBlockAt($edge-1,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false),false);
        $world->setBlockAt($edge,$y,$z,VanillaBlocks::OAK_LEAVES()->setNoDecay(false),false);
        $world->setBlockAt($edge+1,$y,$z,VanillaBlocks::OAK_LOG(),false);
        $this->check($world->unloadChunk($cx,$cz,false), 'boundary_chunk_unloaded');
        $leaf = $world->getBlockAt($edge-1,$y,$z);
        if(!$leaf instanceof Leaves){ throw new RuntimeException('Missing boundary leaf'); }
        $world->setBlockAt($edge-1,$y,$z,$leaf->setCheckDecay(true),false);
        $world->getBlockAt($edge-1,$y,$z)->onRandomTick();
        $this->later(40, function() use ($world,$controller,$edge,$y,$z,$cx,$cz) : void{
            $this->check(!$world->isChunkLoaded($cx,$cz), 'no_forced_chunk_load');
            $this->check($world->loadChunk($cx,$cz) !== null, 'boundary_chunk_reloaded');
            $this->later(40, function() use ($world,$controller,$edge,$y,$z) : void{
                $this->check($this->supported($controller,$world,$edge-1,$y,$z), 'support_resumed_on_chunk_load');
                $this->finish();
            });
        });
    }

    private function finish() : void{
        file_put_contents($this->getServer()->getDataPath() . 'leaf-probe-results.json',
            json_encode($this->results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->getServer()->shutdown();
    }
}
