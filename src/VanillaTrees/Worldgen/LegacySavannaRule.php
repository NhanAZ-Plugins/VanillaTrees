<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Candidate Bedrock legacy savanna tree order. The caller owns terrain and decoration. */
final class LegacySavannaRule{
    /** @return array{FeatureRandom,int} */
    public static function begin(int|string $worldSeed, int $chunkX, int $chunkZ, bool $mutated = false) : array{
        $rule = 'minecraft:savanna' . ($mutated ? '_mutated' : '') . '_surface_trees_feature';
        $r = new FeatureRandom(FeatureSeeds::rule($worldSeed,$chunkX,$chunkZ,$rule));
        $base = $mutated ? 2 : 1;
        $count = $r->between(0,9) !== 0 ? $base + max($r->between(0,9),7) - 7 : (int) ($base*$r->unit());
        return [$r,$count];
    }

    /**
     * Draw one candidate before placing its feature.
     * @return array{int,int,string}
     */
    public static function next(FeatureRandom $r, int $chunkX, int $chunkZ) : array{
        $species = $r->between(0,4) > 0 ? 'acacia' : 'oak';
        $z = $chunkZ*16 + 1 + $r->between(0,13);
        $x = $chunkX*16 + 1 + $r->between(0,13);
        return [$x,$z,$species];
    }

    /**
     * Place must advance the supplied stream through the selected feature, including failed
     * attempts. After must process the grass feature before the next tree is drawn.
     */
    public static function plan(int|string $worldSeed, int $chunkX, int $chunkZ, bool $mutated,
        callable $surface, callable $place, callable $after) : void{
        [$r,$count] = self::begin($worldSeed,$chunkX,$chunkZ,$mutated);
        for($i = 0; $i < $count; ++$i){
            [$x,$z,$species] = self::next($r,$chunkX,$chunkZ);
            $y = $surface($x,$z);
            if($y !== null){ $place($species,$x,$y,$z,$r); }
            $after($x,$y,$z,$r);
        }
    }
}
