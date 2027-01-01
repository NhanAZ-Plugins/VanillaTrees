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
$forms = [];
for($seed = 0; $seed < 256; ++$seed){
    $shape = $generator->generate('mangrove', 1, $seed);
    if($shape !== $generator->generate('mangrove', 1, $seed)){ throw new RuntimeException('Non-deterministic mangrove'); }
    if(!$shape){ continue; } // A failed root placement leaves the tree ungenerated.
    $cells = $wood = $roots = $propagules = [];
    foreach($shape as [$x, $y, $z, $kind, $axis]){
        $key = "$x:$y:$z";
        if(isset($cells[$key]) || $y < 0){ throw new RuntimeException("Invalid cell at $seed"); }
        $cells[$key] = $kind;
        if($kind === 'l'){ $wood[] = [$x, $y, $z]; }
        if($kind === 'r'){ $roots[] = [$x, $y, $z]; }
        if($kind === 's'){ $propagules[] = [$x, $y, $z]; }
    }
    $lift = min(array_column($wood, 1));
    if(!in_array($lift, [1, 2, 3, 5, 6, 7], true)){ throw new RuntimeException("Invalid lift at $seed"); }
    $forms[$lift >= 5 ? 'tall' : 'regular'] = true;
    $rays = [];
    foreach($roots as [$x, $y, $z]){
        if($x !== 0 && $z !== 0){ throw new RuntimeException("Non-radial root at $seed"); }
        if($x !== 0 || $z !== 0){ $rays[($x <=> 0) . ':' . ($z <=> 0)] = true; }
    }
    if(count($rays) !== 4){ throw new RuntimeException("Missing root direction at $seed"); }
    foreach($propagules as [$x, $y, $z]){
        if(($cells["$x:" . ($y + 1) . ":$z"] ?? null) !== 'f' || isset($cells["$x:" . ($y - 1) . ":$z"])){
            throw new RuntimeException("Invalid hanging propagule at $seed");
        }
    }
}
if(count($forms) !== 2){ throw new RuntimeException('Missing mangrove form'); }
echo "Mangrove structure checks passed for 256 seeds\n";
