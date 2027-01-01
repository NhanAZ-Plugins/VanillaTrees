<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Flat, unobstructed roofed oak feature driven by an explicit feature stream. */
final class RoofedFeatureGenerator{
    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function wood(array &$cells, int $x, int $y, int $z) : void{
        $cells["$x:$y:$z"] = [$x,$y,$z,'l','y'];
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function leaf(array &$cells, int $x, int $y, int $z) : void{
        $key = "$x:$y:$z";
        if(!isset($cells[$key])){ $cells[$key] = [$x,$y,$z,'f','_']; }
    }

    /**
     * @return list<array{int,int,int,string,string}>
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $skip = 0, bool $vines = false) : array{
        return self::generateWithRandom(new FeatureRandom($seed, $skip),false,$vines);
    }

    /**
     * The caller accounts for feature selection before entering this stream.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r, bool $woodOnly = false, bool $vines = false,
        ?callable $clearance = null) : array{
        $height = 6 + $r->between(0, 2) + $r->between(0, 1);
        if($clearance !== null && !$clearance($height)){ return []; }
        return self::generateWithHeight($r, $height, $woodOnly,$vines);
    }

    /**
     * Continue after the two height draws and the caller's placement check.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height, bool $woodOnly = false, bool $vines = false) : array{
        if($height < 6 || $height > 9){ throw new \InvalidArgumentException('Invalid roofed oak height'); }
        $r->between(0, 3); // Direction is drawn even when diagonal growth is disabled.
        $r->between(0, 3); // Lean height.
        $r->between(0, 2); // Lean steps.
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                self::wood($cells,$x,$y,$z);
                if(!$vines){ continue; }
                $sides = [];
                if($x === 0){ $sides[] = [-1,0,'8']; }
                if($x === 1){ $sides[] = [1,0,'2']; }
                if($z === 0){ $sides[] = [0,-1,'1']; }
                if($z === 1){ $sides[] = [0,1,'4']; }
                foreach($sides as [$dx,$dz,$face]){
                    if($r->between(0,6) >= 6){ continue; }
                    $px = $x+$dx; $pz = $z+$dz; $key = "$px:$y:$pz";
                    if(!isset($cells[$key])){ $cells[$key] = [$px,$y,$pz,'v',$face]; }
                }
            }
        }
        $cap = (($r->next() >> 27) & 1) !== 0;
        $branches = [];
        for($x = -1; $x <= 2; ++$x) for($z = -1; $z <= 2; ++$z){
            if($x >= 0 && $x < 2 && $z >= 0 && $z < 2){ continue; }
            if($r->between(0, 2) !== 0){ continue; }
            $length = $r->between(2, 4);
            for($d = 0; $d < $length; ++$d){ self::wood($cells,$x,$height - 2 - $d,$z); }
            $branches[] = [$x + 1,$height - 2,$z + 1];
        }
        if($woodOnly){ return array_values($cells); }
        $base = $height - 1;
        for($dx = -2; $dx <= 0; ++$dx) for($dz = -2; $dz <= 0; ++$dz){
            foreach([1 + $dx,2 - $dx] as $x) foreach([1 + $dz,2 - $dz] as $z){
                self::leaf($cells,$x,$base - 1,$z);
                if(($dz > -1 || $dx > -2) && ($dx !== -1 || $dz !== -2)){
                    self::leaf($cells,$x,$base + 1,$z);
                }
            }
        }
        if($cap){
            for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                self::leaf($cells,1 + $x,$base + 2,1 + $z);
            }
        }
        for($y = $base; $y < $base + 1; ++$y){
            for($x = -3; $x < 5; ++$x) for($z = -3; $z < 5; ++$z){
                if(abs($x) >= 3 && abs($z) >= 3){ continue; }
                if(($x === -3 || $x === 4) && ($z === -3 || $z === 4)){ continue; }
                self::leaf($cells,1 + $x,$y,1 + $z);
            }
        }
        foreach($branches as [$cx,$cy,$cz]){
            for($dx = -2; $dx <= 2; ++$dx) for($dz = -2; $dz <= 2; ++$dz){
                if(abs($dx) === 2 && abs($dz) === 2){ continue; }
                self::leaf($cells,$cx + $dx,$cy,$cz + $dz);
                if(abs($dx) <= 1 && abs($dz) <= 1){ self::leaf($cells,$cx + $dx,$cy + 1,$cz + $dz); }
            }
        }
        return array_values($cells);
    }
}
