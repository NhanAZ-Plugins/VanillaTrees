<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Candidate Bedrock population and rule seed calculation, checked against BDS positions. */
final class FeatureSeeds{
    private const MASK = 0xffffffff;

    private static function multiply(int $a, int $b) : int{
        $a &= self::MASK; $b &= self::MASK;
        return (($a & 0xffff) * $b + ((($a >> 16) * ($b & 0xffff)) << 16)) & self::MASK;
    }

    public static function population(int|string $worldSeed, int $chunkX, int $chunkZ) : int{
        $seed = ((int) $worldSeed) & self::MASK;
        $r = new FeatureRandom($seed);
        $a = ($r->next() >> 1) | 1;
        $b = ($r->next() >> 1) | 1;
        return ((self::multiply($a, $chunkX) + self::multiply($b, $chunkZ)) ^ $seed) & self::MASK;
    }

    public static function rule(int|string $worldSeed, int $chunkX, int $chunkZ, string $identifier) : int{
        $hash = 0x84222325;
        for($i = 0, $length = strlen($identifier); $i < $length; ++$i){
            $hash = (($hash * 0x1b3) & self::MASK) ^ ord($identifier[$i]);
        }
        $pop = self::population($worldSeed, $chunkX, $chunkZ);
        return ($pop ^ (($pop >> 2) + (($pop << 6) & self::MASK) + $hash + 0x9e3779b9)) & self::MASK;
    }
}
