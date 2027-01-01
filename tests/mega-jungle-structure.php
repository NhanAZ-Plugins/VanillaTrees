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
for($seed = 0; $seed < 256; ++$seed){
    $wood = [];
    foreach($generator->generate('jungle', 2, $seed) as [$x, $y, $z, $kind, $axis]){
        if($kind !== 'l'){ continue; }
        if($axis !== 'y'){ throw new RuntimeException("Invalid log axis at $seed"); }
        $wood["$x:$y:$z"] = [$x, $y, $z];
    }
    $height = 0;
    while(isset($wood["0:$height:0"], $wood["0:$height:1"], $wood["1:$height:0"], $wood["1:$height:1"])){
        ++$height;
    }
    if($height < 9 || $height > 30){ throw new RuntimeException("Invalid core height at $seed"); }
    $top = 0;
    for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
        if(isset($wood["$x:$height:$z"])){ ++$top; }
    }
    if($top !== 1){ throw new RuntimeException("Invalid trunk top at $seed"); }
    $heights[$height] = true;
}
if(count($heights) < 15){ throw new RuntimeException('Insufficient height variation'); }
echo "Mega jungle structure checks passed for 256 seeds\n";
