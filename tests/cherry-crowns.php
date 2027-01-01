<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\TreeShapeGenerator;

require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
require_once \VanillaTrees\ClassLoader::file('TreeShapeGenerator');
$root = dirname(__DIR__);
$generator = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$tipsSeen = [];
for($seed = 0; $seed < 256; ++$seed){
    $shape = $generator->generate('cherry', 1, $seed);
    if($shape !== $generator->generate('cherry', 1, $seed)){ throw new RuntimeException('Non-deterministic shape'); }
    $wood = $leaves = [];
    foreach($shape as [$x, $y, $z, $kind]){
        if($kind === 'l'){ $wood["$x:$y:$z"] = [$x, $y, $z]; }
        elseif($kind === 'f'){ $leaves["$x:$y:$z"] = true; }
    }
    $tips = [];
    foreach($wood as [$x, $y, $z]){
        if($y < 2){ continue; }
        $tip = true;
        for($dx = -1; $dx <= 1; ++$dx){
            for($dz = -1; $dz <= 1; ++$dz){
                $nx = $x + $dx; $nz = $z + $dz;
                if(isset($wood["$nx:" . ($y + 1) . ":$nz"]) ||
                    (isset($wood["$nx:$y:$nz"]) && $nx * $nx + $nz * $nz > $x * $x + $z * $z)){
                    $tip = false;
                }
            }
        }
        if($tip){ $tips[] = [$x, $y, $z]; }
    }
    $tipsSeen[count($tips)] = true;
    if(count($tips) < 1 || count($tips) > 3){ throw new RuntimeException("Invalid tip count at seed $seed"); }
    foreach($tips as [$cx, $cy, $cz]){
        foreach([-1 => 2, 0 => 3, 1 => 3, 2 => 2, 3 => 1] as $dy => $radius){
            for($dx = -$radius; $dx <= $radius; ++$dx){
                for($dz = -$radius; $dz <= $radius; ++$dz){
                    // Corners and the outer edge of the bottom wide layer can have holes.
                    if((abs($dx) === $radius && abs($dz) === $radius) ||
                        ($radius === 3 && abs($dx) + abs($dz) === 5) ||
                        ($dy === 0 && max(abs($dx), abs($dz)) === 3)){ continue; }
                    $key = ($cx + $dx) . ':' . ($cy + $dy) . ':' . ($cz + $dz);
                    if(!isset($wood[$key]) && !isset($leaves[$key])){
                        throw new RuntimeException("Missing core leaf $key at seed $seed");
                    }
                }
            }
        }
    }
}
if(count($tipsSeen) !== 3){ throw new RuntimeException('Missing cherry branch configuration'); }
echo "Cherry crown checks passed for 256 seeds\n";
