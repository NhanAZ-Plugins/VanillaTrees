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
$directions = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
$vineCount = 0;
for($seed = 0; $seed < 256; ++$seed){
    $shape = $generator->generate('jungle', 2, $seed);
    if($shape !== $generator->generate('jungle', 2, $seed)){ throw new RuntimeException('Non-deterministic shape'); }
    $cells = [];
    foreach($shape as [$x, $y, $z, $kind, $axis]){
        $key = "$x:$y:$z";
        if(isset($cells[$key])){ throw new RuntimeException("Duplicate block at $key"); }
        $cells[$key] = [$kind, $axis];
    }
    $height = 0;
    while(($cells["0:$height:0"][0] ?? null) === 'l' && ($cells["0:$height:1"][0] ?? null) === 'l' &&
        ($cells["1:$height:0"][0] ?? null) === 'l' && ($cells["1:$height:1"][0] ?? null) === 'l'){ ++$height; }
    if($height < 4){ throw new RuntimeException("Missing trunk at seed $seed"); }
    foreach([-1 => 5, 0 => 4, 1 => 3] as $dy => $radius){
        for($x=-$radius;$x<=$radius+1;++$x) for($z=-$radius;$z<=$radius+1;++$z){
            $dx=max(0,-$x,$x-1); $dz=max(0,-$z,$z-1); $y=$height+$dy;
            if($dx*$dx+$dz*$dz <= $radius*$radius && !in_array($cells["$x:$y:$z"][0] ?? null, ['l','f'], true)){
                throw new RuntimeException("Missing main crown block at $x:$y:$z for seed $seed");
            }
        }
    }
    foreach($shape as [$x, $y, $z, $kind, $axis]){
        if($kind !== 'v'){ continue; }
        ++$vineCount;
        [$dx,$dz] = $directions[(int) $axis] ?? throw new RuntimeException('Invalid vine direction');
        if($y < 1 || ($cells[($x+$dx) . ":$y:" . ($z+$dz)][0] ?? null) !== 'l'){
            throw new RuntimeException("Unsupported trunk vine at seed $seed");
        }
    }
}
if($vineCount === 0){ throw new RuntimeException('Missing trunk vines'); }
echo "Mega jungle checks passed for 256 seeds ($vineCount vines)\n";
