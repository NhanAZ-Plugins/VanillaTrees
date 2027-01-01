<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Randomizer;

/** Grows four root systems from the lifted mangrove trunk. */
final class MangroveRootGenerator{
    /**
     * Generate a radial root on the flat ground plane. Each step descends,
     * moves outward or forks near the limit of the root's reach.
     *
     * @return array<string, array{int,int,int}>|null
     */
    private static function radial(int $dx, int $dz, int $lift, Randomizer $random) : ?array{
        /** @var list<array{int,int,int}> $pending */
        $pending = [[1, $lift, 0]];
        $cells = [];
        $steps = 0;
        while($pending){
            [$distance, $y, $depth] = array_pop($pending);
            // The starting block is separate from the fifteen root steps.
            if($depth >= 15 || ++$steps > 16){ return null; }
            $x = $dx * $distance; $z = $dz * $distance;
            $cells["$x:$y:$z"] = [$x, $y, $z];
            $reach = $distance + $lift - $y;
            if($reach <= 5 || $reach > 8){
                $next = $reach <= 8 && $random->getInt(0, 4) < 2
                    ? [$distance + 1, $y] : [$distance, $y - 1];
                if($next[1] >= 0){ $pending[] = [$next[0], $next[1], $depth + 1]; }
            }elseif($y > 0){
                $pending[] = [$distance, $y - 1, $depth + 1];
                if($random->getInt(0, 4) === 0){ $pending[] = [$distance + 1, $y - 1, $depth + 1]; }
            }
        }
        return $cells;
    }

    /**
     * Attempt all four roots at the same height.
     * @return array<string,array{int,int,int}>|null
     */
    private static function rootsAt(int $lift, Randomizer $random) : ?array{
        $roots = ["0:" . ($lift - 1) . ":0" => [0, $lift - 1, 0]];
        foreach([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dz]){
            $ray = self::radial($dx, $dz, $lift, $random);
            if($ray === null){ return null; }
            $roots += $ray;
        }
        return $roots;
    }

    /**
     * Sample a successful root system, including the regular or tall form.
     * @return array{int,array<string,array{int,int,int}>}
     */
    public static function sample(Randomizer $random) : array{
        for($attempt = 0; $attempt < 128; ++$attempt){
            $tall = $random->getInt(0, 4) !== 0;
            $lift = $tall ? $random->getInt(5, 7) : $random->getInt(1, 3);
            $roots = self::rootsAt($lift, $random);
            if($roots !== null){ return [$lift, $roots]; }
        }
        throw new \RuntimeException('Unable to generate a mangrove root system');
    }

    /**
     * Add roots and moss without replacing trunk blocks.
     * @param array<string,array{int,int,int,string,string}> $cells
     * @param array<string,array{int,int,int}> $roots
     */
    public static function grow(array &$cells, array $roots, Randomizer $random) : void{
        foreach($cells as $key => $cell){
            if(in_array($cell[3], ['r', 'm', 'g'], true)){ unset($cells[$key]); }
        }
        foreach($roots as $key => [$x, $y, $z]){
            if(!isset($cells[$key]) || $cells[$key][3] !== 'l'){
                $cells[$key] = [$x, $y, $z, 'r', '_'];
            }
        }
        foreach($roots as [$x, $y, $z]){
            if(($x === 0 && $z === 0) || $random->getInt(0, 1) !== 0){ continue; }
            $above = "$x:" . ($y + 1) . ":$z";
            if(!isset($cells[$above])){
                $cells[$above] = [$x, $y + 1, $z, 'g', '_'];
            }
        }
    }
}
