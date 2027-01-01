<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Flat-ground savanna tree candidate. The caller owns terrain checks. */
final class AcaciaFeatureGenerator{
    private const DIRECTIONS = [[0,1],[-1,0],[0,-1],[1,0]];

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function crown(array &$cells, int $x, int $y, int $z, bool $main) : void{
        $radius = $main ? 3 : 2;
        for($dx = -$radius; $dx <= $radius; ++$dx) for($dz = -$radius; $dz <= $radius; ++$dz){
            if(abs($dx) === $radius && abs($dz) === $radius){ continue; }
            $px = $x+$dx; $pz = $z+$dz; $key = "$px:$y:$pz";
            if(!isset($cells[$key])){ $cells[$key] = [$px,$y,$pz,'f','_']; }
        }
        $upper = [[0,0]];
        for($dx = -1; $dx <= 1; ++$dx) for($dz = -1; $dz <= 1; ++$dz){ $upper[] = [$dx,$dz]; }
        if($main){ foreach(self::DIRECTIONS as [$dx,$dz]){ $upper[] = [2*$dx,2*$dz]; } }
        foreach($upper as [$dx,$dz]){
            $px = $x+$dx; $py = $y+1; $pz = $z+$dz; $key = "$px:$py:$pz";
            if(!isset($cells[$key])){ $cells[$key] = [$px,$py,$pz,'f','_']; }
        }
    }

    /**
     * @return list<array{int,int,int,string,string}>
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $skip = 0) : array{
        return self::generateWithRandom(new FeatureRandom($seed, $skip));
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r) : array{
        $height = 5 + $r->between(0,2) + $r->between(0,2);
        return self::generateWithHeight($r, $height);
    }

    /**
     * Continue after the height draws and clearance check.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height) : array{
        if($height < 5 || $height > 9){ throw new \InvalidArgumentException('Invalid acacia height'); }
        $direction = $r->between(0,3); [$dx,$dz] = self::DIRECTIONS[$direction];
        $start = $height - $r->between(1,4);
        $steps = $r->between(1,3);
        $x = $z = 0; $cells = [];
        for($y = 0; $y < $height; ++$y){
            if($y >= $start && $steps > 0){ $x += $dx; $z += $dz; --$steps; }
            $cells["$x:$y:$z"] = [$x,$y,$z,'l','y'];
        }
        self::crown($cells, $x, $height-1, $z, true);
        $fork = $r->between(0,3);
        if($fork !== $direction){
            $position = $r->between(1,2); $length = $r->between(1,3);
            [$fx,$fz] = self::DIRECTIONS[$fork];
            $bx = $bz = 0; $y = $start-$position; $tip = null;
            for($i = 0; $i < $length && $y < $height; ++$i, ++$y){
                if($y > 0){ $bx += $fx; $bz += $fz; }
                if($y < 0){ continue; }
                $key = "$bx:$y:$bz";
                // Foliage may be replaced by the branch, but existing logs remain.
                if(($cells[$key][3] ?? null) !== 'l'){
                    $cells[$key] = [$bx,$y,$bz,'l','y']; $tip = [$bx,$y,$bz];
                }
            }
            if($tip !== null){ self::crown($cells, $tip[0], $tip[1], $tip[2], false); }
        }
        return array_values($cells);
    }
}
