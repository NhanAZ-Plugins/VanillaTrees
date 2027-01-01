<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Candidate legacy tree selectors for forest, taiga and jungle surface passes. */
final class LegacyForestRule{
    private const DENSITY = ['forest'=>10,'flower_forest'=>6,'birch_forest'=>10,'birch_forest_mutated'=>10,
        'taiga'=>10,'jungle'=>50,'jungle_edge'=>2];

    /** @return array{FeatureRandom,int} */
    public static function begin(string|int $worldSeed, int $chunkX, int $chunkZ, string $biome) : array{
        $base = self::DENSITY[$biome] ?? throw new \InvalidArgumentException('Unsupported legacy biome');
        $rule = 'minecraft:' . $biome . '_surface_trees_feature';
        $r = new FeatureRandom(FeatureSeeds::rule($worldSeed,$chunkX,$chunkZ,$rule));
        $count = $r->between(0,9) !== 0 ? $base + max($r->between(0,9),7)-7 : (int) ($base*$r->unit());
        return [$r,$count];
    }

    /**
     * Draw the feature choice, then Z and X.
     * @return array{int,int,string}
     */
    public static function next(FeatureRandom $r, int $chunkX, int $chunkZ, string $biome) : array{
        $feature = match($biome){
            'birch_forest' => 'birch',
            'birch_forest_mutated' => $r->between(0,4) === 0 ? 'birch' :
                (($r->next() & 0x8000000) !== 0 ? 'super_birch' : 'birch'),
            'forest', 'flower_forest' => $r->between(0,4) === 0 ? 'birch' :
                ($r->between(0,9) === 0 ? 'fancy_oak' : 'oak'),
            'taiga' => $r->between(0,2) === 0 ? 'pine' : 'spruce',
            'jungle', 'jungle_edge' => $r->between(0,9) === 0 ? 'fancy_oak' :
                ($r->between(0,1) === 0 ? 'jungle_bush' :
                    ($biome === 'jungle' && $r->between(0,2) === 0 ? 'mega_jungle' : 'jungle')),
            default => throw new \InvalidArgumentException('Unsupported legacy biome')
        };
        $z = $chunkZ*16 + 1 + $r->between(0,13);
        $x = $chunkX*16 + 1 + $r->between(0,13);
        return [$x,$z,$feature];
    }

    /** Place advances the stream through the chosen feature, including failures. */
    public static function plan(int|string $worldSeed, int $chunkX, int $chunkZ, string $biome,
        callable $surface, callable $place, callable $after) : void{
        [$r,$count] = self::begin($worldSeed,$chunkX,$chunkZ,$biome);
        for($i = 0; $i < $count; ++$i){
            [$x,$z,$feature] = self::next($r,$chunkX,$chunkZ,$biome);
            $y = $surface($x,$z);
            if($y !== null){ $place($feature,$x,$y,$z,$r); }
            $after($x,$y,$z,$r);
        }
    }
}
