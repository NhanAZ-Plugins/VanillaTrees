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
$heights = [];
for($seed = 0; $seed < 1024; ++$seed){
    $wood = [];
    foreach($generator->generate('cherry', 1, $seed) as [$x, $y, $z, $kind, $axis]){
        if($kind === 'l'){ $wood["$x:$y:$z"] = [$x, $y, $z, $axis]; }
    }
    if(!isset($wood['0:0:0'])){ throw new RuntimeException("Missing base at $seed"); }
    $xPlane = $zPlane = true;
    $height = 0;
    foreach($wood as [$x, $y, $z, $axis]){
        $xPlane = $xPlane && $x === 0;
        $zPlane = $zPlane && $z === 0;
        $height = max($height, $y + 1);
        $step = match($axis){ 'x' => [1, 0, 0], 'y' => [0, 1, 0], 'z' => [0, 0, 1],
            default => throw new RuntimeException("Invalid log axis at $seed") };
        [$dx, $dy, $dz] = $step;
        $forward = ($x + $dx) . ':' . ($y + $dy) . ':' . ($z + $dz);
        $back = ($x - $dx) . ':' . ($y - $dy) . ':' . ($z - $dz);
        if(!isset($wood[$forward]) && !isset($wood[$back])){
            throw new RuntimeException("Isolated log axis at $seed");
        }
    }
    if(!$xPlane && !$zPlane || $height < 6 || $height > 8){
        throw new RuntimeException("Invalid trunk geometry at $seed");
    }
    $heights[$height] = true;
    $visited = ['0:0:0' => true];
    $queue = [[0, 0, 0]];
    while($queue){
        [$x, $y, $z] = array_pop($queue);
        foreach([[1,0,0],[-1,0,0],[0,1,0],[0,-1,0],[0,0,1],[0,0,-1]] as [$dx, $dy, $dz]){
            $key = ($x + $dx) . ':' . ($y + $dy) . ':' . ($z + $dz);
            if(isset($wood[$key]) && !isset($visited[$key])){
                $visited[$key] = true;
                $queue[] = [$x + $dx, $y + $dy, $z + $dz];
            }
        }
    }
    if(count($visited) !== count($wood)){ throw new RuntimeException("Disconnected trunk at $seed"); }
}
if(count($heights) !== 3){ throw new RuntimeException('Missing trunk height'); }
echo "Cherry trunk checks passed for 1024 seeds\n";
