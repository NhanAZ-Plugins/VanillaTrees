<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('GiantFungalGrower');

foreach(['red_mushroom','brown_mushroom'] as $kind){
    foreach([5,6,7,9,11,13] as $height){
        $shape = \VanillaTrees\GiantFungalGrower::mushroomShape($kind, $height);
        $seen = [];
        foreach($shape as [$x,$y,$z]){
            if(isset($seen["$x:$y:$z"])){ throw new RuntimeException('Duplicate mushroom block'); }
            $seen["$x:$y:$z"] = true;
        }
        echo json_encode(['kind'=>$kind,'height'=>$height,'blocks'=>$shape], JSON_THROW_ON_ERROR), "\n";
    }
}
