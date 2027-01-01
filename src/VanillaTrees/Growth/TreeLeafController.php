<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\Leaves;
use pocketmine\block\Wood;
use pocketmine\event\block\LeavesDecayEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use Throwable;

/** Coordinates leaf support checks and rechecks after wood or leaves change. */
final class TreeLeafController{
    /** @var array<string,array{int,?bool}> */
    private array $cache = [];
    /** @var array<string,array{World,int}> */
    private array $queue = [];
    /** @var array<string,true> */
    private array $released = [];

    public function __construct(private PluginBase $plugin, private TreeLeafStore $store){
        $plugin->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->process(...)), 20);
    }

    public function record(World $world, BlockTransaction $transaction) : void{
        try{ $this->store->record($world, $transaction); }
        catch(Throwable $e){ $this->plugin->getLogger()->error("Cannot record tree leaf support: " . $e->getMessage()); }
    }

    private function key(World $world, int $id) : string{ return $world->getFolderName() . ':' . $id; }

    private function probe(World $world, int $x, int $y, int $z) : string{
        if(!$world->isInWorld($x,$y,$z)){ return 'other'; }
        if(!$world->isChunkLoaded($x >> 4,$z >> 4)){ return 'unloaded'; }
        $block = $world->getBlockAt($x,$y,$z);
        return $block instanceof Wood ? 'wood' : ($block instanceof Leaves ? 'leaf' : 'other');
    }

    private function support(World $world, int $id) : ?bool{
        $key = $this->key($world,$id);
        $tick = $this->plugin->getServer()->getTick();
        if(isset($this->cache[$key]) && $this->cache[$key][0] >= $tick){ return $this->cache[$key][1]; }
        $unknown = false;
        foreach($this->store->woods($id) as [$x,$y,$z]){
            $kind = $this->probe($world,$x,$y,$z);
            if($kind === 'wood'){ $this->cache[$key] = [$tick + 20,true]; return true; }
            if($kind === 'unloaded'){ $unknown = true; }
        }
        if($unknown){ $this->cache[$key] = [$tick + 20,null]; return null; }
        $leaves = [];
        foreach($this->store->leaves($id) as [$x,$y,$z,$kind]){
            if($world->isChunkLoaded($x >> 4,$z >> 4)){
                $block = $world->getBlockAt($x,$y,$z);
                if(!$block instanceof Leaves || $block->isNoDecay() || $block->getLeavesType()->name !== $kind){ continue; }
            }
            $leaves[] = [$x,$y,$z];
        }
        $result = LeafSupportSearch::search($leaves, fn(int $x,int $y,int $z) => $this->probe($world,$x,$y,$z));
        $this->cache[$key] = [$tick + 20,$result];
        return $result;
    }

    private function enqueue(World $world, int $id) : void{
        $key = $this->key($world,$id);
        if(isset($this->queue[$key])){ return; }
        $this->queue[$key] = [$world,$id];
        $this->store->pending($id,true);
    }

    public function onDecay(LeavesDecayEvent $event) : void{
        $block = $event->getBlock();
        if(!$block instanceof Leaves || $block->isNoDecay()){ return; }
        $pos = $block->getPosition();
        $world = $pos->getWorld();
        $x = $pos->getFloorX(); $y = $pos->getFloorY(); $z = $pos->getFloorZ();
        $id = $this->store->treeAt($world->getFolderName(),$x,$y,$z,$block->getLeavesType()->name);
        if($id === null){ return; }
        $key = $this->key($world,$id);
        $cached = isset($this->cache[$key]) && $this->cache[$key][0] >= $this->plugin->getServer()->getTick();
        $support = $this->support($world,$id);
        if($support !== false){
            $event->cancel();
            // A cached result may predate a non-player block edit.
            if($cached && $support === true){ $this->enqueue($world,$id); }
            if($support === null){ $this->store->pending($id,true); }
            return;
        }
        if(!isset($this->released[$this->key($world,$id)])){ $this->enqueue($world,$id); }
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world,$x,$y,$z,$block) : void{
            if($world->isLoaded() && $world->isChunkLoaded($x >> 4,$z >> 4)){
                $current = $world->getBlockAt($x,$y,$z);
                if(!$current instanceof Leaves || $current->isNoDecay() || $current->getLeavesType() !== $block->getLeavesType()){
                    $this->store->forget($world->getFolderName(),$x,$y,$z);
                }
            }
        }), 1);
    }

    /** Called before a player changes wood or leaves. Rechecks run after the change. */
    public function changed(World $world, int $x, int $y, int $z, bool $trace = true) : void{
        $this->cache = [];
        $this->released = [];
        $name = $world->getFolderName();
        $ids = array_fill_keys($this->store->affected($name,$x,$y,$z),true);
        // Wood can support a canopy through leaves placed by another source.
        // Search the loaded leaf network before the changed block is removed.
        if($trace && $this->store->hasLeavesNear($name,$x,$z)){
            $sides = [[0,-1,0],[0,1,0],[0,0,-1],[0,0,1],[-1,0,0],[1,0,0]];
            $queue = [[$x,$y,$z]];
            foreach($sides as [$dx,$dy,$dz]){ $queue[] = [$x+$dx,$y+$dy,$z+$dz]; }
            $seen = [];
            $leaves = [];
            $minX = $maxX = $x;
            $minZ = $maxZ = $z;
            for($i=0; $i<count($queue) && count($seen)<4096; ++$i){
                [$bx,$by,$bz] = $queue[$i];
                $key = "$bx:$by:$bz";
                if(isset($seen[$key])){ continue; }
                $seen[$key] = true;
                if($this->probe($world,$bx,$by,$bz) !== 'leaf'){ continue; }
                $leaves[$key] = true;
                $minX = min($minX,$bx); $maxX = max($maxX,$bx);
                $minZ = min($minZ,$bz); $maxZ = max($maxZ,$bz);
                foreach($sides as [$dx,$dy,$dz]){ $queue[] = [$bx+$dx,$by+$dy,$bz+$dz]; }
            }
            foreach($this->store->leafOwnersInBounds($name,$minX,$maxX,$minZ,$maxZ) as [$bx,$by,$bz,$id]){
                if(isset($leaves["$bx:$by:$bz"])){ $ids[$id] = true; }
            }
        }
        foreach(array_keys($ids) as $id){ $this->enqueue($world,$id); }
    }

    public function broken(Block $block) : void{
        $pos = $block->getPosition();
        $world = $pos->getWorld();
        $x = $pos->getFloorX(); $y = $pos->getFloorY(); $z = $pos->getFloorZ();
        $this->changed($world,$x,$y,$z);
        if(!$block instanceof Leaves){ return; }
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world,$x,$y,$z,$block) : void{
            if(!$world->isLoaded() || !$world->isChunkLoaded($x >> 4,$z >> 4)){ return; }
            $current = $world->getBlockAt($x,$y,$z);
            if(!$current instanceof Leaves || $current->isNoDecay() || $current->getLeavesType() !== $block->getLeavesType()){
                $this->store->forget($world->getFolderName(),$x,$y,$z);
            }
        }), 1);
    }

    public function chunkLoaded(World $world, int $chunkX, int $chunkZ) : void{
        $this->cache = [];
        foreach($this->store->pendingNear($world->getFolderName(),$chunkX,$chunkZ) as $id){ $this->enqueue($world,$id); }
    }

    public function resume(World $world) : void{
        $this->cache = [];
        foreach($this->store->pendingIn($world->getFolderName()) as $id){ $this->enqueue($world,$id); }
    }

    /** Limit rearming work per pass to avoid placing the entire canopy in one tick. */
    public function process() : void{
        $tick = $this->plugin->getServer()->getTick();
        foreach($this->cache as $key => [$until]){
            if($until < $tick){ unset($this->cache[$key]); }
        }
        $count = 0;
        foreach($this->queue as $key => [$world,$id]){
            if(++$count > 2){ break; }
            unset($this->queue[$key]);
            if(!$world->isLoaded()){ continue; }
            unset($this->cache[$key]);
            $support = $this->support($world,$id);
            if($support === true){ $this->store->pending($id,false); continue; }
            if($support === null){ continue; }
            $allLoaded = true;
            foreach($this->store->leaves($id) as [$x,$y,$z,$kind]){
                if(!$world->isChunkLoaded($x >> 4,$z >> 4)){ $allLoaded = false; continue; }
                $block = $world->getBlockAt($x,$y,$z);
                if($block instanceof Leaves && !$block->isNoDecay() && $block->getLeavesType()->name === $kind && !$block->isCheckDecay()){
                    $world->setBlockAt($x,$y,$z,$block->setCheckDecay(true),false);
                }
            }
            if(count($this->released) >= 4096){ $this->released = []; }
            $this->released[$key] = true;
            $this->store->pending($id,!$allLoaded);
        }
    }
}
