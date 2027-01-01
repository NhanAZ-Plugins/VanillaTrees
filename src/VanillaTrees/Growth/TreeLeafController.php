<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Leaves;
use pocketmine\block\Wood;
use pocketmine\event\block\LeavesDecayEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\World;

/** Extends leaf support through connected canopies using bounded work on the server thread. */
final class TreeLeafController{
    private const SIDES = [[0,-1,0],[0,1,0],[0,0,-1],[0,0,1],[-1,0,0],[1,0,0]];
    private const MAX_JOBS = 512;
    private const MAX_CACHE = 32768;
    private const CACHE_TICKS = 200;
    private const MAX_STEPS = 256;
    private const BUDGET_NS = 1000000;

    /** @var array<string,array{World,int,int,int,int}> World, position and first eligible tick. */
    private array $jobs = [];
    /** @var array<string,array<string,array{World,int,int,int}>> Jobs waiting for a chunk. */
    private array $parked = [];
    private int $parkedCount = 0;
    /** @var array<string,array{bool,int}> */
    private array $cache = [];
    /** @var array{World,int,int,int}|null */
    private ?array $active = null;
    private ?LeafSupportSearch $search = null;
    /** @var list<array{int,int,int}> */
    private array $leaves = [];
    private int $leafCursor = 0;
    private ?bool $result = null;

    public function __construct(private PluginBase $plugin, private bool $enabled = true){
        if($enabled){ $plugin->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->process(...)), 1); }
    }

    private function key(World $world, int $x, int $y, int $z) : string{
        return $world->getFolderName() . ':' . LeafSupportSearch::key($x,$y,$z);
    }

    private function tick() : int{ return $this->plugin->getServer()->getTick(); }

    private function cached(string $key) : ?bool{
        if(!isset($this->cache[$key])){ return null; }
        [$result,$until] = $this->cache[$key];
        if($until < $this->tick()){ unset($this->cache[$key]); return null; }
        return $result;
    }

    private function remember(string $key, bool $result) : void{
        if(count($this->cache) >= self::MAX_CACHE){ $this->cache = []; }
        $this->cache[$key] = [$result,$this->tick() + self::CACHE_TICKS];
    }

    private function enqueue(World $world, int $x, int $y, int $z) : bool{
        $key = $this->key($world,$x,$y,$z);
        if(isset($this->jobs[$key]) || ($this->active !== null &&
            $this->key(...$this->active) === $key)){ return true; }
        if(count($this->jobs) >= self::MAX_JOBS){ return false; }
        $this->jobs[$key] = [$world,$x,$y,$z,$this->tick()+1];
        return true;
    }

    private function probe(World $world, int $x, int $y, int $z) : string{
        if(!$world->isInWorld($x,$y,$z)){ return 'other'; }
        if(!$world->isChunkLoaded($x >> 4,$z >> 4)){ return 'unloaded'; }
        $block = $world->getBlockAt($x,$y,$z);
        return $block instanceof Wood ? 'wood' : ($block instanceof Leaves ? 'leaf' : 'other');
    }

    public function onDecay(LeavesDecayEvent $event) : void{
        if(!$this->enabled || $event->isCancelled()){ return; }
        $block = $event->getBlock();
        if(!$block instanceof Leaves || $block->isNoDecay()){ return; }
        $pos = $block->getPosition();
        $world = $pos->getWorld();
        $x = $pos->getFloorX(); $y = $pos->getFloorY(); $z = $pos->getFloorZ();
        $cached = $this->cached($this->key($world,$x,$y,$z));
        if($cached === false){ return; }
        if($cached === true || $this->enqueue($world,$x,$y,$z)){
            // The server clears checkDecay on cancellation. Unsupported leaves are rearmed in process().
            $event->cancel();
        }
        // When the queue is full, leave the server's normal decay decision in place.
    }

    /** Invalidate results before a relevant edit. Recheck neighbours after a removal. */
    public function changed(World $world, int $x, int $y, int $z, bool $removed = true) : void{
        if(!$this->enabled){ return; }
        $this->cache = [];
        if($this->active !== null && $this->active[0] === $world &&
            $this->search !== null && $this->search->contains($x,$y,$z)){
            [$activeWorld,$ax,$ay,$az] = $this->active;
            $this->resetActive();
            $this->enqueue($activeWorld,$ax,$ay,$az);
        }
        if($removed){
            foreach(self::SIDES as [$dx,$dy,$dz]){
                $this->enqueue($world,$x+$dx,$y+$dy,$z+$dz);
            }
        }
    }

    private function resetActive() : void{
        $this->active = null;
        $this->search = null;
        $this->leaves = [];
        $this->leafCursor = 0;
        $this->result = null;
    }

    private function park(World $world, int $x, int $y, int $z, int $cx, int $cz) : bool{
        $chunk = $world->getFolderName() . ":$cx:$cz";
        $key = $this->key($world,$x,$y,$z);
        if(isset($this->parked[$chunk][$key])){ return true; }
        if($this->parkedCount >= self::MAX_JOBS){ return false; }
        $this->parked[$chunk][$key] = [$world,$x,$y,$z];
        ++$this->parkedCount;
        return true;
    }

    public function chunkLoaded(World $world, int $cx, int $cz) : void{
        $chunk = $world->getFolderName() . ":$cx:$cz";
        if(!isset($this->parked[$chunk])){ return; }
        foreach($this->parked[$chunk] as [$w,$x,$y,$z]){
            --$this->parkedCount;
            if(!$this->enqueue($w,$x,$y,$z)){ $this->rearm($w,$x,$y,$z); }
        }
        unset($this->parked[$chunk]);
    }

    public function worldUnloaded(World $world) : void{
        foreach($this->jobs as $key => [$w,$x,$y,$z]){
            if($w !== $world){ continue; }
            $this->rearm($w,$x,$y,$z);
            unset($this->jobs[$key]);
        }
        foreach($this->parked as $chunk => $jobs){
            foreach($jobs as $key => [$w,$x,$y,$z]){
                if($w !== $world){ continue; }
                $this->rearm($w,$x,$y,$z);
                unset($this->parked[$chunk][$key]);
                --$this->parkedCount;
            }
            if($this->parked[$chunk] === []){ unset($this->parked[$chunk]); }
        }
        if($this->active !== null && $this->active[0] === $world){
            $this->rearm(...$this->active);
            $this->resetActive();
        }
        $this->cache = [];
    }

    private function rearm(World $world, int $x, int $y, int $z) : void{
        if(!$world->isLoaded() || !$world->isInWorld($x,$y,$z) || !$world->isChunkLoaded($x >> 4,$z >> 4)){ return; }
        $block = $world->getBlockAt($x,$y,$z);
        if($block instanceof Leaves && !$block->isNoDecay() && !$block->isCheckDecay()){
            $world->setBlockAt($x,$y,$z,$block->setCheckDecay(true),false);
        }
    }

    public function process() : void{
        if($this->jobs === [] && $this->active === null){ return; }
        $deadline = hrtime(true) + self::BUDGET_NS;
        for($step = 0; $step < self::MAX_STEPS && hrtime(true) < $deadline; ++$step){
            if($this->active === null){
                if($this->jobs === []){ return; }
                $key = array_key_first($this->jobs);
                [$world,$x,$y,$z,$ready] = $this->jobs[$key];
                if($ready > $this->tick()){ return; }
                unset($this->jobs[$key]);
                if(!$world->isLoaded()){ continue; }
                $cached = $this->cached($key);
                if($cached !== null){
                    if(!$cached){ $this->rearm($world,$x,$y,$z); }
                    continue;
                }
                $this->active = [$world,$x,$y,$z];
                $this->search = new LeafSupportSearch($x,$y,$z);
            }
            [$world,$x,$y,$z] = $this->active;
            if(!$world->isLoaded()){ $this->resetActive(); continue; }
            if($this->result === null){
                $search = $this->search;
                if($search === null){ throw new \LogicException('Missing leaf search'); }
                $status = $search->step(fn(int $bx,int $by,int $bz) => $this->probe($world,$bx,$by,$bz));
                if($status === 'running'){ continue; }
                if($status === 'limit'){
                    // An exceptionally large canopy falls back to the server's normal check.
                    $this->remember($this->key($world,$x,$y,$z),false);
                    $this->rearm($world,$x,$y,$z);
                    $this->resetActive();
                    continue;
                }
                if($status === 'unloaded'){
                    [$cx,$cz] = $search->missingChunk() ?? throw new \LogicException('Missing chunk coordinates');
                    if(!$this->park($world,$x,$y,$z,$cx,$cz)){ $this->rearm($world,$x,$y,$z); }
                    $this->resetActive();
                    continue;
                }
                $this->result = $status === 'supported';
                $this->leaves = $search->leaves();
                if($this->leaves === []){
                    $this->resetActive();
                    continue;
                }
            }
            if(!isset($this->leaves[$this->leafCursor])){
                $this->resetActive();
                continue;
            }
            [$bx,$by,$bz] = $this->leaves[$this->leafCursor++];
            $this->remember($this->key($world,$bx,$by,$bz),$this->result);
            if(!$this->result){ $this->rearm($world,$bx,$by,$bz); }
        }
    }

    /** Restore random ticks for deferred decay checks during a normal shutdown. */
    public function close() : void{
        foreach($this->jobs as [$world,$x,$y,$z]){ $this->rearm($world,$x,$y,$z); }
        if($this->active !== null){ $this->rearm(...$this->active); }
        foreach($this->parked as $jobs){
            foreach($jobs as [$world,$x,$y,$z]){ $this->rearm($world,$x,$y,$z); }
        }
        $this->jobs = $this->parked = $this->cache = [];
        $this->parkedCount = 0;
        $this->resetActive();
    }
}
