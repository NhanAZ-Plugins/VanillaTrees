<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Adds the pale-garden decorations used only by world-generated pale oaks. */
final class PaleOakDecorations{
    /**
     * @param list<array{int,int,int,string,string}> $shape
     * @return list<array{int,int,int,string,string}>
     */
    public static function apply(array $shape, int $seed) : array{
        $random = new Randomizer(new Mt19937(TreeShapeGenerator::seedAt($seed, 0, 0, 0, 'pale-decorations')));
        $cells = [];
        foreach($shape as $cell){ [$x,$y,$z] = $cell; $cells["$x:$y:$z"] = $cell; }
        if($random->getInt(1, 10) === 1){
            $candidates = [];
            for($x = 0; $x <= 2; ++$x){
                for($z = 0; $z <= 2; ++$z){
                    for($y = 1; $y <= 9; ++$y){
                        $key = "$x:$y:$z";
                        if(($cells[$key][3] ?? null) === 'l' && $cells[$key][4] === 'y' &&
                            ($cells["$x:" . ($y - 1) . ":$z"][3] ?? null) === 'l' &&
                            ($cells["$x:" . ($y + 1) . ":$z"][3] ?? null) === 'l'){
                            $candidates[] = [$key,$x,$y,$z];
                        }
                    }
                }
            }
            if($candidates){
                [$key,$x,$y,$z] = $candidates[$random->getInt(0, count($candidates) - 1)];
                $cells[$key] = [$x,$y,$z,'H','y'];
            }
        }
        for($attempt = 0; $attempt < 20; ++$attempt){
            $x = $random->getInt(-4, 4); $z = $random->getInt(-4, 4);
            for($y = 0; $y <= 12; ++$y){
                if(!isset($cells["$x:$y:$z"])){ continue; }
                $kind = $cells["$x:$y:$z"][3];
                if($kind !== 'l' && $kind !== 'f'){ break; }
                $length = 1;
                // The feature's height weights halve at each successive block.
                while($length < 8 && $random->getInt(0, 1) === 1){ ++$length; }
                $positions = [];
                for($dy = 1; $dy <= $length; ++$dy){
                    $by = $y - $dy;
                    if($by < 0 || isset($cells["$x:$by:$z"])){ break; }
                    $positions[] = $by;
                }
                foreach($positions as $i => $by){
                    $cells["$x:$by:$z"] = [$x,$by,$z,'P', $i === count($positions) - 1 ? '1' : '0'];
                }
                break;
            }
        }
        return array_values($cells);
    }
}
