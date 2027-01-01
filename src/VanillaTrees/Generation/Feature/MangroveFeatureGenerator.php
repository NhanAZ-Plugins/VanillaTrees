<?php

declare(strict_types=1);

namespace VanillaTrees;

/**
 * Candidate mangrove feature. The optional terrain view describes blocks before
 * placement. A failed root system returns null.
 */
final class MangroveFeatureGenerator{
    private const ROOT_DIRS = [[0,-1],[1,0],[0,1],[-1,0]];
    private const BRANCH_DIRS = [[0,-1],[0,1],[-1,0],[1,0]];
    private const VINES = [[-1,0,'8'],[1,0,'2'],[0,-1,'1'],[0,1,'4']];

    private static function key(int $x, int $y, int $z) : string{ return "$x:$y:$z"; }

    /**
     * @param array{int,int,int} $p
     * @param array{int,int} $direction
     * @param list<array{int,int,int}> $path
     */
    private static function walk(FeatureRandom $r, array $p, array $direction, int $lift,
        array &$path, int $depth, callable $terrain) : bool{
        if($depth === 15 || count($path) > 15){ return false; }
        [$x,$y,$z] = $p; [$dx,$dz] = $direction;
        $distance = abs($x) + abs($y - $lift) + abs($z);
        $below = [$x,$y-1,$z];
        if($distance <= 5 || $distance > 8){
            $next = $below;
            if($distance <= 8 && $r->unit() >= 0.2 && ($r->next() & 0x8000000) !== 0){
                $next = [$x+$dx,$y,$z+$dz];
            }
            $candidates = [$next];
        }else{
            $candidates = [$below];
            if($r->unit() < 0.2){ $candidates[] = [$x+$dx,$y-1,$z+$dz]; }
        }
        foreach($candidates as $next){
            if(!in_array($terrain(...$next), ['air','free','mud','root'], true)){ continue; }
            $path[] = $next;
            if(!self::walk($r,$next,$direction,$lift,$path,$depth+1,$terrain)){ return false; }
        }
        return true;
    }

    /**
     * @return list<array{int,int,int,string,string}>|null
     * @return list<array{int,int,int,string,string}>|null
     */
    public static function generate(int $seed, bool $tall = false, int $skip = 0) : ?array{
        return self::generateWithRandom(new FeatureRandom($seed,$skip), $tall);
    }

    /**
     * The terrain callback returns air, free, mud, root, soil or blocked at relative coordinates.
     * Free includes replaceable plants and water. Soil can be traversed by the clearance check.
     * @return list<array{int,int,int,string,string}>|null
     */
    public static function generateWithRandom(FeatureRandom $r, bool $tall = false, ?callable $terrain = null) : ?array{
        $terrain ??= static fn(int $x, int $y, int $z) : string => $y < 0 ? 'blocked' : 'air';
        $height = ($tall ? 4 : 2) + $r->between(0,1) + $r->between(0,$tall ? 9 : 4);
        $lift = $tall ? $r->between(5,7) : $r->between(1,3);
        // The tree feature checks a wider volume near the top before attempting roots.
        $clearHeight = $lift + $height;
        for($y = 0; $y <= $clearHeight + 1; ++$y){
            $radius = $y === 0 ? 0 : ($y >= $clearHeight - 1 ? 2 : 1);
            for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                if(!in_array($terrain($x,$y,$z), ['air','free','mud','soil'], true)){ return null; }
            }
        }
        for($y = 0; $y < $lift; ++$y){
            if(!in_array($terrain(0,$y,0), ['air','free','mud','root'], true)){ return null; }
        }
        $roots = [[0,$lift-1,0]];
        foreach(self::ROOT_DIRS as [$dx,$dz]){
            $start = [$dx,$lift,$dz]; $path = [];
            if(!self::walk($r,$start,[$dx,$dz],$lift,$path,0,$terrain) || !$path || count($path) > 15){ return null; }
            foreach($path as $point){ $roots[] = $point; }
            $roots[] = $start;
        }
        $cells = [];
        foreach($roots as [$x,$y,$z]){
            $material = $terrain($x,$y,$z);
            if(!in_array($material, ['air','free','mud','root'], true)){ continue; }
            $cells[self::key($x,$y,$z)] = [$x,$y,$z,$material === 'mud' ? 'm' : 'r','_'];
            if($material === 'mud'){ continue; }
            if($r->between(0,1) === 0){
                $above = self::key($x,$y+1,$z);
                if(!isset($cells[$above]) && $terrain($x,$y+1,$z) === 'air'){
                    $cells[$above] = [$x,$y+1,$z,'g','_'];
                }
            }
        }
        $spots = [];
        for($i = 0; $i < $height; ++$i){
            $y = $lift + $i;
            $trunkFree = in_array($terrain(0,$y,0), ['air','free'], true);
            if($trunkFree){ $cells[self::key(0,$y,0)] = [0,$y,0,'l','y']; }
            if($trunkFree && $i < $height-1 && ($r->next() & 0x8000000) !== 0){
                [$dx,$dz] = self::BRANCH_DIRS[$r->between(0,3)];
                $delta = $r->between(0,1) - $r->between(0,1) - 1;
                $steps = $r->between(1,$tall ? 6 : 4);
                $j = max(0,$delta); $end = $j+$y; $bx = $bz = 0;
                for($n = 0; $n < $steps && $j < $height; ++$n,++$j){
                    if($j !== 0){
                        $bx += $dx; $bz += $dz; $end = $j+$y;
                        $key = self::key($bx,$end,$bz);
                        if((!isset($cells[$key]) || $cells[$key][3] === 'g') &&
                            in_array($terrain($bx,$end,$bz), ['air','free'], true)){
                            $cells[$key] = [$bx,$end,$bz,'l','y']; ++$end;
                        }
                        $spots[] = [$bx,$j+$y,$bz];
                    }
                }
                if($end-$y > 1){ $spots[] = [$bx,$end,$bz]; $spots[] = [$bx,$end-2,$bz]; }
            }
            if($i === $height-1){ $spots[] = [0,$y+1,0]; }
        }
        // Fixed canopy dimensions still consume one draw each.
        $r->between(2,2); $r->between(3,3);
        $leaves = [];
        foreach($spots as [$x,$y,$z]){
            for($i = 0; $i < 70; ++$i){
                $r->between(0,0); // Single weighted leaf choice.
                $px = $x+$r->between(0,2)-$r->between(0,2);
                $py = $y+$r->between(0,1)-$r->between(0,1);
                $pz = $z+$r->between(0,2)-$r->between(0,2);
                $key = self::key($px,$py,$pz);
                if((!isset($cells[$key]) || $cells[$key][3] === 'g') &&
                    in_array($terrain($px,$py,$pz), ['air','free'], true)){
                    $cells[$key] = [$px,$py,$pz,'f','_']; $leaves[] = [$px,$py,$pz];
                }
            }
        }
        for($i = 1, $n = count($leaves); $i < $n; ++$i){
            $j = $r->between(0,$i);
            [$leaves[$i],$leaves[$j]] = [$leaves[$j],$leaves[$i]];
        }
        foreach($leaves as [$x,$y,$z]){
            foreach(self::VINES as [$dx,$dz,$face]){
                if($r->between(0,3) !== 0){ continue; }
                $vx = $x+$dx; $vz = $z+$dz;
                for($dy = 0; $dy < 5; ++$dy){
                    $key = self::key($vx,$y-$dy,$vz);
                    if(isset($cells[$key]) || $terrain($vx,$y-$dy,$vz) !== 'air'){ break; }
                    $cells[$key] = [$vx,$y-$dy,$vz,'v',$face];
                }
            }
        }
        $taken = [];
        foreach($leaves as [$x,$y,$z]){
            $by = $y-1; $key = self::key($x,$by,$z);
            if(isset($taken[$key]) || $r->between(0,$tall ? 6 : 3) !== 0){ continue; }
            if($by < 1 || isset($cells[$key]) || isset($cells[self::key($x,$by-1,$z)]) ||
                $terrain($x,$by,$z) !== 'air' || $terrain($x,$by-1,$z) !== 'air'){ continue; }
            for($dx = -1; $dx <= 1; ++$dx) for($dy = -1; $dy <= 1; ++$dy) for($dz = -1; $dz <= 1; ++$dz){
                $taken[self::key($x+$dx,$by+$dy,$z+$dz)] = true;
            }
            $cells[$key] = [$x,$by,$z,'s','_'];
        }
        return array_values($cells);
    }
}
