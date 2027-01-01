<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Candidate 2x2 tree features on flat ground. Terrain and soil decoration are separate. */
final class MegaTreeFeatureGenerator{
    private const VINES = [[-1,0,'8'],[1,0,'2'],[0,-1,'1'],[0,1,'4']];

    private static function f32(float $n) : float{ return FeatureRandom::float32($n); }

    private static function sine(int $index) : float{
        return self::f32(sin(self::f32(($index & 65535) / self::f32(10430.378))));
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function layer(array &$cells, int $cx, int $y, int $cz, int $radius, int $width, bool $simple) : void{
        // Canopies may extend below the trunk origin on slopes. Placement checks
        // the actual world blocks, including soil, before writing each cell.
        for($dx = -$radius; $dx < $radius+$width; ++$dx) for($dz = -$radius; $dz < $radius+$width; ++$dz){
            $ax = $simple ? $dx : max(0, -$dx, $dx-$width+1);
            $az = $simple ? $dz : max(0, -$dz, $dz-$width+1);
            if($ax*$ax+$az*$az > $radius*$radius){ continue; }
            $x = $cx+$dx; $z = $cz+$dz; $key = "$x:$y:$z";
            if(!isset($cells[$key])){ $cells[$key] = [$x,$y,$z,'f','_']; }
        }
    }

    /** Flat offsets of podzol columns, in feature order. The first four are below the trunk.
     * @return list<array{int,int}>
     */
    public static function podzolColumns(int $seed, int $offset = 0) : array{
        $r = new FeatureRandom($seed, $offset);
        $r->next(); $r->next(); // Trunk height.
        $r->next(); // Mega spruce or pine canopy height.
        $columns = [[0,0],[0,1],[1,0],[1,1]];
        $ring = static function(int $cx, int $cz) use (&$columns) : void{
            for($dx = -2; $dx <= 2; ++$dx) for($dz = -2; $dz <= 2; ++$dz){
                if(abs($dx) === 2 && abs($dz) === 2){ continue; }
                $columns[] = [$cx+$dx, $cz+$dz];
            }
        };
        foreach([[-1,-1],[2,-1],[-1,2],[2,2]] as [$cx,$cz]){ $ring($cx,$cz); }
        for($i = 0; $i < 5; ++$i){
            $v = $r->between(0,63); $col = $v % 8;
            if(($v >> 3) === 7 || $v < 8 || $col === 0 || $col === 7){
                $ring($col-3, intdiv($v,8)-3);
            }
        }
        return $columns;
    }

    /**
     * @return list<array{int,int,int,string,string}>
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(string $species, int $seed, int $offset = 0, int $baseY = 0, bool $pine = false,
        ?callable $clearance = null) : array{
        return self::generateWithRandom($species, new FeatureRandom($seed, $offset), $baseY, $pine, $clearance);
    }

    /**
     * Generate directly from the caller's stream so subsequent features share its draws.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(string $species, FeatureRandom $r, int $baseY = 0, bool $pine = false,
        ?callable $clearance = null) : array{
        if(!in_array($species, ['jungle','spruce'], true)){ throw new \InvalidArgumentException('Unsupported mega tree'); }
        $height = ($species === 'jungle' ? 10 : 13) + $r->between(0,2) + $r->between(0, $species === 'jungle' ? 19 : 14);
        if($clearance !== null && !$clearance($height)){ return []; }
        $cells = [];
        if($species === 'jungle'){
            for($k = 2; $k >= 0; --$k){ self::layer($cells, 0, $height-$k, 0, $k+3, 2, false); }
            $by = $height-$r->between(2,5);
            while($by > intdiv($height,2)){
                $f = $r->unit();
                $angle = self::f32(self::f32(self::f32($f * self::f32(3.1415927))*2) * self::f32(10430.378));
                $cos = self::sine((int) self::f32($angle+16384)); $sin = self::sine((int) $angle);
                $bx = $bz = 1;
                for($i = 0; $i < 5; ++$i){
                    $bx = (int) self::f32(self::f32($cos*$i)+1.5);
                    $bz = (int) self::f32(self::f32($sin*$i)+1.5);
                    $y = $by-3+intdiv($i,2);
                    $cells["$bx:$y:$bz"] = [$bx,$y,$bz,'l','y'];
                }
                $layers = $r->between(2,3);
                for($k = $layers-1; $k >= 0; --$k){ self::layer($cells, $bx, $by-$k, $bz, $k+1, 1, true); }
                $by -= $r->between(2,5);
            }
        }else{
            $layers = $pine ? $r->between(3,7) : $r->between(13,17); $previous = 0;
            for($d = $layers; $d >= 0; --$d){
                $y = $height-$d;
                $radius = (int) floor(self::f32(self::f32($d/$layers)*3.5));
                $bonus = $d > 0 && $radius === $previous && (($y+$baseY) & 1) === 0 ? 1 : 0;
                $previous = $radius;
                self::layer($cells, 0, $y, 0, $radius+$bonus, 2, false);
            }
        }
        for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
            $cells["$x:0:$z"] = [$x,0,$z,'l','y'];
        }
        for($x = 0; $x < 2; ++$x) for($y = 1; $y < $height-1; ++$y) for($z = 0; $z < 2; ++$z){
            // Existing branch logs are not replaceable and consume no decoration draws.
            if(isset($cells["$x:$y:$z"]) && $cells["$x:$y:$z"][3] === 'l'){ continue; }
            $cells["$x:$y:$z"] = [$x,$y,$z,'l','y'];
            if($species !== 'jungle'){ continue; }
            foreach(self::VINES as [$dx,$dz,$face]){
                $onEdge = match($face){
                    '8' => $x === 0, '2' => $x === 1, '1' => $z === 0, '4' => $z === 1
                };
                if(!$onEdge){ continue; }
                if($r->between(0,2) !== 0){ continue; }
                $vx = $x+$dx; $vz = $z+$dz; $key = "$vx:$y:$vz";
                if(!isset($cells[$key])){ $cells[$key] = [$vx,$y,$vz,'v',$face]; }
            }
        }
        $y = $height-1; $cells["0:$y:0"] = [0,$y,0,'l','y'];
        return array_values($cells);
    }
}
