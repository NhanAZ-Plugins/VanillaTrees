<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Single-trunk pine feature used by the taiga selector. */
final class PineTreeFeatureGenerator{
    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $offset = 0) : array{
        return self::generateWithRandom(new FeatureRandom($seed,$offset));
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r) : array{
        $height = $r->between(7,11);
        return self::generateWithHeight($r,$height);
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height) : array{
        $cells = [];
        for($y = 0; $y < $height; ++$y){ $cells["0:$y:0"] = [0,$y,0,'l','y']; }
        $layers = $r->between(3,4);
        $maxRadius = 1 + $r->between(0,$layers);
        $radius = 0;
        for($dy = 1; $dy >= 1-$layers; --$dy){
            $y = $height+$dy;
            for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                if($radius > 0 && abs($x) === $radius && abs($z) === $radius){ continue; }
                $key = "$x:$y:$z";
                if(!isset($cells[$key])){ $cells[$key] = [$x,$y,$z,'f','_']; }
            }
            $next = min($radius+1,$maxRadius);
            if($dy === 2-$layers && $radius > 0){ $next = $radius-1; }
            $radius = $next;
        }
        return array_values($cells);
    }
}
