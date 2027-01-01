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
$rootCount = $leafCount = $mossCount = $vineCount = $failed = 0;
$networks = [];
for($seed = 0; $seed < 1024; ++$seed){
    $shape = $generator->generate('mangrove', 1, $seed);
    if($shape !== $generator->generate('mangrove', 1, $seed)){ throw new RuntimeException('Non-deterministic shape'); }
    if(!$shape){
        $stream = new \VanillaTrees\FeatureRandom($seed);
        $tall = $stream->between(0,99) < 85;
        if(\VanillaTrees\MangroveFeatureGenerator::generateWithRandom($stream,$tall) !== null){
            throw new RuntimeException('Unexpected failed root system');
        }
        ++$failed; continue;
    }
    $cells = [];
    foreach($shape as [$x, $y, $z, $kind, $axis]){
        $key = "$x:$y:$z";
        if(isset($cells[$key])){ throw new RuntimeException("Duplicate block at $key"); }
        $cells[$key] = [$kind, $axis];
    }
    $roots = [];
    foreach($shape as [$x, $y, $z, $kind, $axis]){
        if($kind === 'v'){
            ++$vineCount;
            $directions = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
            $direction = $directions[(int) $axis] ?? null;
            if($direction === null){ throw new RuntimeException('Invalid vine direction'); }
            [$dx, $dz] = $direction;
            $support = $cells[($x + $dx) . ":$y:" . ($z + $dz)] ?? null;
            $above = $cells["$x:" . ($y + 1) . ":$z"] ?? null;
            if(($support[0] ?? null) !== 'f' && $above !== ['v', $axis]){
                throw new RuntimeException('Unsupported vine');
            }
        }
        if($kind === 'f'){ ++$leafCount; }
        if($kind === 'g'){
            ++$mossCount;
            if(($cells["$x:" . ($y - 1) . ":$z"][0] ?? null) !== 'r'){
                throw new RuntimeException('Unsupported moss');
            }
        }
        if($kind === 'r'){
            if($x !== 0 && $z !== 0 || $y < 0 || abs($x) + abs($z) > 8){
                throw new RuntimeException("Invalid root position $x:$y:$z for seed $seed");
            }
            ++$rootCount;
            $roots[] = "$x:$y:$z";
        }
    }
    sort($roots);
    $networks[implode(',', $roots)] = true;
}
if($rootCount === 0 || $leafCount === 0 || $mossCount === 0 || $vineCount === 0 ||
    count($networks) < 800 || $failed > 200){
    throw new RuntimeException('Missing mangrove structures');
}
echo "Mangrove checks passed for 1024 seeds ($failed failed roots, $rootCount roots, $leafCount leaves, $mossCount moss blocks, $vineCount vines)\n";
