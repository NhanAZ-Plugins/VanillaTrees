<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Clearance for the explicit Bedrock-style feature streams. */
final class TreeFeatureClearance{
    public static function height(string $species, int $width, int $seed, int $offset) : int{
        $r = new FeatureRandom($seed, $offset);
        if($width === 2){
            return match($species){
                'jungle' => 10 + $r->between(0,2) + $r->between(0,19),
                'spruce' => 13 + $r->between(0,2) + $r->between(0,14),
                'pale_oak' => 6 + $r->between(0,2) + $r->between(0,1),
                default => throw new \InvalidArgumentException('Unsupported feature width')
            };
        }
        return match($species){
            'oak' => $r->between(4,6), 'birch' => $r->between(5,7),
            'jungle' => $r->between(4,10), 'spruce' => $r->between(6,9),
            'cherry' => 7 + $r->between(0,1),
            'acacia' => 5 + $r->between(0,2) + $r->between(0,2),
            'pine' => $r->between(7,11),
            'azalea' => 4 + $r->between(0,1),
            'poplar' => $r->between(7,10),
            default => throw new \InvalidArgumentException('Unsupported feature species')
        };
    }

    /** The callback returns true for a block allowed in the feature's clearance volume. */
    public static function allows(int $height, bool $mega, callable $allowed) : bool{
        for($y = 0; $y <= $height + 1; ++$y){
            $radius = $mega ? ($y === 0 ? 1 : 2) :
                ($y === 0 ? 0 : ($y >= $height - 1 ? 2 : 1));
            for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
                if(!$allowed($x,$y,$z)){ return false; }
            }
        }
        return true;
    }
}
