<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Experimental pale garden placement stream. Terrain and decoration are supplied by the caller. */
final class PaleOakGroveRule{
    /**
     * Resolve returns a surface Y or null for an ineligible candidate.
     * Valid checks the pre-placement world. Commit must update the world and consume
     * decoration draws on the supplied stream before the next candidate.
     */
    public static function plan(int|string $worldSeed, int $chunkX, int $chunkZ,
        callable $resolve, callable $valid, callable $commit) : void{
        $rule = TreeScatterRules::PALE_OAK;
        $r = new FeatureRandom(FeatureSeeds::rule($worldSeed, $chunkX, $chunkZ, $rule));
        foreach(TreeScatterRules::positions($rule, $worldSeed, $chunkX, $chunkZ) as [$x,$z]){
            $y = $resolve($x, $z);
            if($y === null){ continue; }
            $heart = $r->between(0, 9) === 9;
            $offset = $r->position();
            $height = 6 + $r->between(0, 2) + $r->between(0, 1);
            if(!$valid($x, $y, $z, $height)){ continue; }
            $shape = RoofedFeatureGenerator::generateWithHeight($r, $height);
            $commit($x, $y, $z, $shape, $heart, $r, $offset);
        }
    }
}
