<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
require_once \VanillaTrees\ClassLoader::file('TreeShapeGenerator');

use VanillaTrees\TreeShapeGenerator;

$path = $argv[1] ?? __DIR__ . '/../resources/models/native-tree-model.json.gz';
$compressed = file_get_contents($path) ?: throw new RuntimeException('Cannot read model');
$joint = file_get_contents(__DIR__ . '/../resources/models/native-coherent-model.json.gz') ?: throw new RuntimeException('Cannot read joint model');
$generator = new TreeShapeGenerator($compressed, $joint);
$variants = [
    ['oak',1], ['spruce',1], ['spruce',2], ['birch',1], ['jungle',1], ['jungle',2],
    ['acacia',1], ['dark_oak',2], ['cherry',1], ['pale_oak',2], ['poplar',1],
    ['mangrove',1], ['azalea',1], ['flowering_azalea',1]
];
if(($argv[2] ?? '') === '--partial'){
    $keys = json_decode(gzdecode($compressed), true, 512, JSON_THROW_ON_ERROR)['variants'];
    $variants = array_values(array_filter($variants, fn(array $v) => isset($keys["$v[0]:$v[1]"])));
}
foreach($variants as [$species, $width]){
    for($seed = 0; $seed < 128; ++$seed){
        $shape = $generator->generate($species, $width, $seed);
        if($seed === 0 && $shape !== $generator->generate($species, $width, $seed)){
            throw new RuntimeException("Non-deterministic $species");
        }
        // Rooted dirt is added by NativeTreeGenerator when placing azalea.
        // Include that placement in this standalone representation.
        if(in_array($species, ['azalea', 'flowering_azalea'], true) && $shape){
            $shape[] = [0, -1, 0, 'd', '_'];
        }
        if(!$shape && $species === 'mangrove'){
            $stream = new \VanillaTrees\FeatureRandom($seed);
            $tall = $stream->between(0,99) < 85;
            if(\VanillaTrees\MangroveFeatureGenerator::generateWithRandom($stream, $tall) !== null){
                throw new RuntimeException("Unexpected failed mangrove at $seed");
            }
            echo json_encode(['variant'=>[$species,$width], 'seed'=>$seed, 'shape'=>[], 'failed'=>true], JSON_THROW_ON_ERROR), "\n";
            continue;
        }
        $seen = []; $logs = $leaves = $roots = 0;
        foreach($shape as [$x,$y,$z,$kind,$axis]){
            $key = "$x:$y:$z";
            if(isset($seen[$key]) || abs($x) >= 18 || abs($z) >= 18 || $y < -8 || $y > 50){
                throw new RuntimeException("Invalid voxel $species $key");
            }
            $seen[$key] = true;
            if($kind === 'l'){ ++$logs; }
            elseif(in_array($kind, ['f','a','b','c','o','y'], true)){ ++$leaves; }
            elseif(in_array($kind, ['r','m','d','h'], true)){ ++$roots; }
        }
        if($logs === 0 || $leaves === 0){ throw new RuntimeException("Empty tree $species"); }
        if(in_array($species, ['mangrove', 'azalea', 'flowering_azalea'], true) && $roots === 0){
            throw new RuntimeException("Missing roots for $species");
        }
        echo json_encode(['variant'=>[$species,$width], 'seed'=>$seed, 'shape'=>$shape], JSON_THROW_ON_ERROR), "\n";
    }
}
