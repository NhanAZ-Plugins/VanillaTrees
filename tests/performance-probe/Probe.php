<?php

declare(strict_types=1);

namespace VanillaTreesPerformanceProbe;

use pocketmine\block\VanillaBlocks;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\World;
use ReflectionProperty;
use Throwable;
use VanillaTrees\Main;
use VanillaTrees\NativeTreeGenerator;

/** Run only on a disposable world. Restores each placement after measuring it. */
final class Probe extends PluginBase{
    /** @var list<array{string,int,int}> */
    private array $cases = [];
    /** @var array<string,list<array<string,int|float|bool>>> */
    private array $results = [];
    private NativeTreeGenerator $generator;
    private World $world;
    private int $x;
    private int $z;
    private int $index = 0;

    protected function onEnable() : void{
        // Spawn chunks may still be generating when the plugin is enabled.
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            try{ $this->prepare(); }
            catch(Throwable $e){ $this->getLogger()->error($e->getMessage()); $this->results['fatal'] = [['failed'=>true]]; $this->finish(); }
        }),200);
    }

    private function prepare() : void{
        $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
        $world = $this->getServer()->getWorldManager()->getDefaultWorld();
        if(!$plugin instanceof Main || $world === null){ throw new \RuntimeException('Missing plugin or world'); }
        $grower = $plugin->getTreeGrower();
        $this->generator = (new ReflectionProperty($grower,'generator'))->getValue($grower);
        $this->world = $world;
        $spawn = $world->getSpawnLocation();
        $this->x = (($spawn->getFloorX() >> 4) << 4) + 8;
        $this->z = (($spawn->getFloorZ() >> 4) << 4) + 8;
        for($cx = ($this->x >> 4)-2; $cx <= ($this->x >> 4)+2; ++$cx){
            for($cz = ($this->z >> 4)-2; $cz <= ($this->z >> 4)+2; ++$cz){
                if($world->loadChunk($cx,$cz) === null){ throw new \RuntimeException('Benchmark chunk is not generated'); }
            }
        }
        for($dx=-8; $dx<=8; ++$dx) for($dz=-8; $dz<=8; ++$dz) for($y=241; $y<=249; ++$y){
            $world->setBlockAt($this->x+$dx,$y,$this->z+$dz,$y === 249 ? VanillaBlocks::GRASS() : VanillaBlocks::DIRT(),false);
        }
        foreach([['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
            ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],
            ['mangrove',1],['azalea',1],['flowering_azalea',1]] as [$species,$width]){
            for($seed=0; $seed<18; ++$seed){ $this->cases[] = [$species,$width,$seed]; }
        }
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->measure(...)),1);
    }

    private function measure() : void{
        try{
            if(!isset($this->cases[$this->index])){ $this->finish(); return; }
            [$species,$width,$seed] = $this->cases[$this->index++];
            $x = $this->x; $y = 250; $z = $this->z;
            $saplings = [];
            for($dx=0; $dx<$width; ++$dx) for($dz=0; $dz<$width; ++$dz){
                $this->world->setBlockAt($x+$dx,$y-1,$z+$dz,VanillaBlocks::GRASS(),false);
                $saplings[] = [$x+$dx,$y,$z+$dz];
            }
            $start = hrtime(true);
            $tx = $this->generator->generate($this->world,$x,$y,$z,$species,$width,$seed,$saplings);
            $generate = (hrtime(true)-$start)/1e6;
            $key = "$species:$width";
            if($tx === null){ $this->results[$key][] = ['failed'=>true]; return; }
            $old = [];
            foreach($tx->getBlocks() as [$bx,$by,$bz,$block]){
                $old[] = [$bx,$by,$bz,$this->world->getBlockAt($bx,$by,$bz)];
            }
            $start = hrtime(true);
            $applied = $tx->apply();
            $apply = (hrtime(true)-$start)/1e6;
            if($seed >= 2){ $this->results[$key][] = [
                'generate_ms'=>$generate,'apply_ms'=>$apply,'blocks'=>count($old),'applied'=>$applied
            ]; }
            foreach(array_reverse($old) as [$bx,$by,$bz,$block]){ $this->world->setBlockAt($bx,$by,$bz,$block,false); }
        }catch(Throwable $e){ $this->results['fatal'] = [['failed'=>true]]; $this->getLogger()->error($e->getMessage()); $this->finish(); }
    }

    private function finish() : void{
        file_put_contents($this->getServer()->getDataPath() . 'tree-performance.json',
            json_encode($this->results,JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->getServer()->shutdown();
    }
}
