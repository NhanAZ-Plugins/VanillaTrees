<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Azalea's leaning oak trunk and weighted, scattered foliage on open ground. */
final class AzaleaFeatureGenerator{
    private const DIRECTIONS = [[0,1],[-1,0],[0,-1],[1,0]];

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
        $height = 4 + $r->between(0,1);
        return self::generateWithHeight($r,$height);
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height) : array{
        if($height < 4 || $height > 5){ throw new \InvalidArgumentException('Invalid azalea height'); }
        [$dx,$dz] = self::DIRECTIONS[$r->between(0,3)];
        $x = $z = 0; $steps = 3; $cells = $trunk = [];
        for($k = 0; $k <= $height; ++$k){
            if($k >= $height-2 && $steps > 0){ $x += $dx; $z += $dz; --$steps; }
            $y = min($k,$height-1);
            $cells["$x:$y:$z"] = [$x,$y,$z,'l','y'];
            if($k >= 3){ $trunk[] = [$x,$y,$z]; }
        }
        // Fixed-size canopy ranges still consume one draw each.
        $r->between(0,0); $r->between(0,0);
        foreach($trunk as [$cx,$cy,$cz]) for($i = 0; $i < 50; ++$i){
            $kind = $r->between(0,3) < 3 ? 'a' : 'b';
            $a = $r->between(0,2); $b = $r->between(0,2);
            $e = $r->between(0,1); $f = $r->between(0,1);
            $g = $r->between(0,2); $k = $r->between(0,2);
            $px = $cx+$b+$a-2; $py = $cy+$f+$e-1; $pz = $cz+$k+$g-2;
            $key = "$px:$py:$pz";
            if(($cells[$key][3] ?? null) !== 'l'){ $cells[$key] = [$px,$py,$pz,$kind,'_']; }
        }
        // The trunk draws a second direction before checking its absent branch chance.
        $r->between(0,3);
        return array_values($cells);
    }
}
