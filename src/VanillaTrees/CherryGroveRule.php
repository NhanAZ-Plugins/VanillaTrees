<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Horizontal candidates for the after-surface cherry grove rule. */
final class CherryGroveRule{
    public const IDENTIFIER = TreeScatterRules::CHERRY;

    /** @return list<array{int,int}> World X/Z positions, in rule order. */
    public static function positions(int|string $worldSeed, int $chunkX, int $chunkZ) : array{
        return TreeScatterRules::positions(self::IDENTIFIER, $worldSeed, $chunkX, $chunkZ);
    }

    public static function featureSeed(int|string $worldSeed, int $chunkX, int $chunkZ) : int{
        return FeatureSeeds::rule($worldSeed, $chunkX, $chunkZ, self::IDENTIFIER);
    }

    /**
     * Plan in rule order. Resolve returns null outside the biome or the surface Y.
     * Valid checks the pre-placement world. Commit updates that world and handles
     * any beehive feature using the supplied stream before the next attempt.
     */
    public static function plan(int|string $worldSeed, int $chunkX, int $chunkZ,
        callable $resolve, callable $valid, callable $commit) : void{
        $r = new FeatureRandom(self::featureSeed($worldSeed, $chunkX, $chunkZ));
        foreach(self::positions($worldSeed, $chunkX, $chunkZ) as [$x,$z]){
            $y = $resolve($x, $z);
            if($y === null){ continue; }
            $hive = $r->between(0, 19) === 19;
            $offset = $r->position();
            $height = 7 + $r->between(0, 1);
            if(!$valid($x, $y, $z, $height)){ continue; }
            $shape = CherryFeatureGenerator::generateWithHeight($r, $height);
            $commit($x, $y, $z, $shape, $hive, $r, $offset);
        }
    }
}
