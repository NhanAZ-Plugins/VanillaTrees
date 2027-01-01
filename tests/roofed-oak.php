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
$faces = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
$vineTrees = 0;
foreach(['dark_oak', 'pale_oak'] as $species){
    for($seed = 0; $seed < 4096; ++$seed){
        $shape = $generator->generate($species, 2, $seed);
        if($shape !== $generator->generate($species, 2, $seed)){ throw new RuntimeException('Non-deterministic shape'); }
        $cells = [];
        foreach($shape as [$x, $y, $z, $kind, $axis]){
            $key = "$x:$y:$z";
            if(isset($cells[$key])){ throw new RuntimeException("Duplicate block $key"); }
            $cells[$key] = [$kind, $axis];
        }
        $height = 0;
        while(isset($cells["0:$height:0"], $cells["0:$height:1"],
            $cells["1:$height:0"], $cells["1:$height:1"]) &&
            $cells["0:$height:0"][0] === 'l' && $cells["0:$height:1"][0] === 'l' &&
            $cells["1:$height:0"][0] === 'l' && $cells["1:$height:1"][0] === 'l'){ ++$height; }
        if($height < 6 || $height > 9){ throw new RuntimeException('Invalid trunk height'); }
        $hasVines = false;
        foreach($shape as [$x, $y, $z, $kind, $axis]){
            if($kind !== 'v'){ continue; }
            $hasVines = true;
            [$dx, $dz] = $faces[(int) $axis] ?? throw new RuntimeException('Invalid vine direction');
            if(($cells[($x + $dx) . ":$y:" . ($z + $dz)][0] ?? null) !== 'l'){
                throw new RuntimeException('Unsupported vine');
            }
        }
        if($species === 'pale_oak' && $hasVines){ throw new RuntimeException('Unexpected pale oak vine'); }
        if($species === 'dark_oak' && $hasVines){ ++$vineTrees; }
        for($x = -2; $x <= 5; ++$x) for($z = -2; $z <= 5; ++$z){
            $dx = max(0, 1 - $x, $x - 2); $dz = max(0, 1 - $z, $z - 2);
            $ys = [];
            if($dx <= 2 && $dz <= 2){ $ys[] = $height - 2; }
            if(!(abs($x - 1) >= 3 && abs($z - 1) >= 3)){ $ys[] = $height - 1; }
            if($dx + $dz <= 2){ $ys[] = $height; }
            foreach($ys as $y){
                if(!isset($cells["$x:$y:$z"])){ throw new RuntimeException('Incomplete main crown'); }
            }
        }
    }
}
if($vineTrees < 550 || $vineTrees > 820){ throw new RuntimeException('Unexpected vine feature frequency'); }
echo "Roofed oak checks passed for 8192 seeds ($vineTrees dark oaks with vines)\n";
