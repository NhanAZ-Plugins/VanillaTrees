<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Straight tree features on unobstructed ground. */
final class SimpleTreeFeatureGenerator{
    private const HEIGHTS = ['oak'=>[4,7], 'birch'=>[5,8], 'jungle'=>[4,11]];
    private const VINES = [[-1,0,'8'],[1,0,'2'],[0,-1,'1'],[0,1,'4']];

    /**
     * @return list<array{int,int,int,string,string}>
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(string $species, int $seed, int $skip = 0, bool $vines = false) : array{
        return self::generateWithRandom($species, new FeatureRandom($seed, $skip), $vines);
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function vines(array &$cells, int $x, int $y, int $z, FeatureRandom $r, bool $canopy) : void{
        foreach(self::VINES as [$dx,$dz,$face]){
            if($canopy ? $r->between(0,3) !== 0 : !$r->percent(33.33)){ continue; }
            $px = $x+$dx; $pz = $z+$dz;
            for($py = $y; $py >= $y-($canopy ? 4 : 0); --$py){
                $key = "$px:$py:$pz";
                // The flat reference surface is at y=-1.
                if($py < 0 || isset($cells[$key])){ break; }
                $cells[$key] = [$px,$py,$pz,'v',$face];
            }
        }
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function trunkVines(array &$cells, int $y) : void{
        foreach(self::VINES as [$x,$z,$face]){
            if(!isset($cells["$x:$y:$z"])){ $cells["$x:$y:$z"] = [$x,$y,$z,'v',$face]; }
        }
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(string $species, FeatureRandom $r, bool $vines = false, bool $trunkVines = false,
        ?callable $clearance = null) : array{
        if($vines && $species !== 'jungle'){ throw new \InvalidArgumentException('Unsupported vine feature'); }
        if($species === 'spruce'){ return self::spruce($r,$trunkVines,$clearance); }
        $superBirch = $species === 'super_birch';
        if($superBirch){ $species = 'birch'; }
        [$min,$max] = self::HEIGHTS[$species] ?? throw new \InvalidArgumentException('Unsupported simple tree');
        // The upper bound of the trunk range is exclusive.
        $height = $r->between($min, $max - 1);
        if($superBirch){ $height += $r->between(0,6); }
        if($clearance !== null && !$clearance($height)){ return []; }
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            $cells["0:$y:0"] = [0,$y,0,'l','y'];
            if($vines){ self::vines($cells, 0, $y, 0, $r, false); }
            if($trunkVines){ self::trunkVines($cells,$y); }
        }
        for($dy = -3; $dy <= 0; ++$dy){
            $radius = 1 - (int) ($dy * 0.5);
            $y = $height + $dy;
            for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                if(abs($x) === $radius && abs($z) === $radius &&
                    ($dy === 0 || $r->between(0, 1) === 0)){ continue; }
                $key = "$x:$y:$z";
                if(!isset($cells[$key]) || $cells[$key][3] === 'v'){ $cells[$key] = [$x,$y,$z,'f','_']; }
            }
        }
        if($vines){
            for($dy = -3; $dy <= 0; ++$dy){
                $radius = 1 - (int) ($dy * 0.5); $y = $height+$dy;
                for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                    if(($cells["$x:$y:$z"][3] ?? null) === 'f'){ self::vines($cells, $x, $y, $z, $r, true); }
                }
            }
        }
        return array_values($cells);
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    private static function spruce(FeatureRandom $r, bool $trunkVines = false, ?callable $clearance = null) : array{
        $baseHeight = $r->between(6, 9);
        if($clearance !== null && !$clearance($baseHeight)){ return []; }
        $height = $baseHeight + $r->between(-2, 0);
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            $cells["0:$y:0"] = [0,$y,0,'l','y'];
            if($trunkVines){ self::trunkVines($cells,$y); }
        }
        $lower = $r->between(1, 2);
        $upper = $r->between(0, 2);
        $maxRadius = $r->between(2, 3);
        $radius = $r->between(0, 1);
        $limit = 1;
        $reset = 0;
        for($y = $height + $upper; $y >= $lower; --$y){
            for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                if($radius !== 0 && abs($x) === $radius && abs($z) === $radius){ continue; }
                $key = "$x:$y:$z";
                if(!isset($cells[$key]) || $cells[$key][3] === 'v'){ $cells[$key] = [$x,$y,$z,'f','_']; }
            }
            if($radius >= $limit){
                $radius = $reset; $reset = 1; $limit = min($limit + 1, $maxRadius);
            }else{ ++$radius; }
        }
        return array_values($cells);
    }
}
