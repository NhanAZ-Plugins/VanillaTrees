<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockTypeIds;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Seeded chorus placement. Planted flowers use the server's random-tick behavior. */
final class ChorusGrower{
    private const SIDES = [[1,0],[-1,0],[0,1],[0,-1]];

    /** @return list<array{int,int,int,string,int}> */
    public function shape(int $seed) : array{
        $random = new Randomizer(new Mt19937($seed));
        $key = static fn(int $x, int $y, int $z) => "$x:$y:$z";
        $cells = [$key(0,0,0) => [0,0,0,'flower',0]];
        $queue = [[0,0,0,0]];
        $clear = static function(int $x, int $y, int $z, ?array $except = null) use (&$cells, $key) : bool{
            foreach(self::SIDES as [$dx,$dz]){
                $nx = $x + $dx; $nz = $z + $dz;
                if($except !== null && $nx === $except[0] && $nz === $except[1]){ continue; }
                if(isset($cells[$key($nx,$y,$nz)])){ return false; }
            }
            return true;
        };
        for($i = 0; $i < count($queue); ++$i){
            [$x,$y,$z,$age] = $queue[$i];
            $origin = $key($x,$y,$z);
            if($age >= 5){ continue; }
            $stem = 0; $onEndStone = false;
            for($dy = 1; $dy <= 5; ++$dy){
                $below = $cells[$key($x,$y-$dy,$z)] ?? null;
                if($below === null || $below[3] !== 'plant'){
                    $onEndStone = $x === 0 && $z === 0 && $y - $dy === -1;
                    break;
                }
                ++$stem;
            }
            $chance = $stem <= 1 ? 1.0 : ($onEndStone ? max(0.0, (5 - $stem) / 5) : max(0.0, (4 - $stem) / 4));
            $up = $key($x,$y+1,$z);
            if($y < 31 && !isset($cells[$up]) && !isset($cells[$key($x,$y+2,$z)]) && $clear($x,$y+1,$z) &&
                $random->getInt(1,10000) <= (int) ($chance * 10000)){
                $cells[$origin] = [$x,$y,$z,'plant',0];
                $cells[$up] = [$x,$y+1,$z,'flower',$age];
                $queue[] = [$x,$y+1,$z,$age];
                continue;
            }
            $grown = false;
            if($age < 4){
                // The main unbranched column can attempt one to four branches.
                $attempts = $x === 0 && $z === 0 ? $random->getInt(1,4) : $random->getInt(0,3);
                $uniqueDirections = $random->getInt(1,100) <= 35;
                $directions = [0,1,2,3]; $visited = [];
                if($uniqueDirections){
                    for($j = 3; $j > 0; --$j){
                        $k = $random->getInt(0,$j);
                        [$directions[$j],$directions[$k]] = [$directions[$k],$directions[$j]];
                    }
                }
                for($n = 0; $n < $attempts; ++$n){
                    $side = $uniqueDirections ? $directions[$n] : $random->getInt(0,3);
                    if(isset($visited[$side])){ continue; } $visited[$side] = true;
                    [$dx,$dz] = self::SIDES[$side]; $nx = $x + $dx; $nz = $z + $dz;
                    $target = $key($nx,$y,$nz);
                    if(abs($nx) > 8 || abs($nz) > 8 || isset($cells[$target]) ||
                        isset($cells[$key($nx,$y-1,$nz)]) || !$clear($nx,$y,$nz,[$x,$z])){ continue; }
                    $cells[$target] = [$nx,$y,$nz,'flower',$age+1];
                    $queue[] = [$nx,$y,$nz,$age+1]; $grown = true;
                }
            }
            $cells[$origin] = [$x,$y,$z,$grown ? 'plant' : 'flower', $grown ? 0 : 5];
        }
        return array_values($cells);
    }

    public function generate(World $world, int $x, int $y, int $z, int $seed) : ?BlockTransaction{
        if(!$world->isInWorld($x,$y-1,$z) || !$world->isChunkLoaded($x >> 4,$z >> 4) ||
            $world->getBlockAt($x,$y-1,$z)->getTypeId() !== BlockTypeIds::END_STONE){ return null; }
        $shape = $this->shape($seed); $occupied = [];
        foreach($shape as [$dx,$dy,$dz,$kind,$age]){
            $bx=$x+$dx; $by=$y+$dy; $bz=$z+$dz;
            if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4) ||
                $world->getBlockAt($bx,$by,$bz)->getTypeId() !== BlockTypeIds::AIR){ return null; }
            $occupied["$dx:$dy:$dz"] = $kind;
        }
        $tx = new BlockTransaction($world);
        foreach($shape as [$dx,$dy,$dz,$kind,$age]){
            if($kind === 'flower'){ $block = VanillaBlocks::CHORUS_FLOWER()->setAge($age); }
            else{
                $block = VanillaBlocks::CHORUS_PLANT();
                foreach(Facing::ALL as $face){
                    [$ox,$oy,$oz] = Facing::OFFSET[$face];
                    $connected = isset($occupied[($dx+$ox).':'.($dy+$oy).':'.($dz+$oz)]) ||
                        ($face === Facing::DOWN && $dx === 0 && $dy === 0 && $dz === 0);
                    $block->setConnectedAt($face, $connected);
                }
            }
            $tx->addBlockAt($x+$dx,$y+$dy,$z+$dz,$block);
        }
        return $tx;
    }
}
