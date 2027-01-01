<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Horizontal candidates for the supported after-surface tree rules. */
final class TreeScatterRules{
    public const CHERRY = 'minecraft:cherry_grove_after_surface_cherry_tree_feature_rules';
    public const MANGROVE = 'minecraft:mangrove_swamp_mangrove_tree_feature';
    public const MANGROVE_BEENEST = 'minecraft:mangrove_swamp_mangrove_tree_with_beenest_feature';
    public const TALL_MANGROVE_BEENEST = 'minecraft:mangrove_swamp_tall_mangrove_tree_with_beenest_feature';
    public const PALE_OAK = 'minecraft:pale_garden_pale_oak_tree_feature_rules';

    private const ITERATIONS = [self::CHERRY=>5, self::MANGROVE=>25, self::MANGROVE_BEENEST=>2,
        self::TALL_MANGROVE_BEENEST=>2, self::PALE_OAK=>16];

    /** @return list<array{int,int}> World X/Z positions, including repeated attempts. */
    public static function positions(string $rule, int|string $worldSeed, int $chunkX, int $chunkZ) : array{
        $count = self::ITERATIONS[$rule] ?? throw new \InvalidArgumentException("Unknown tree rule $rule");
        $r = new FeatureRandom(FeatureSeeds::rule($worldSeed, $chunkX, $chunkZ, $rule));
        $positions = [];
        for($i = 0; $i < $count; ++$i){
            $x = $chunkX * 16 + $r->uniformExtent(0, 16);
            $z = $chunkZ * 16 + $r->uniformExtent(0, 16);
            $positions[] = [$x,$z];
        }
        return $positions;
    }
}
