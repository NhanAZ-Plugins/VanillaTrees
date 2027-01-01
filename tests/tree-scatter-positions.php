<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\TreeScatterRules;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');
require_once \VanillaTrees\ClassLoader::file('TreeScatterRules');

while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(TreeScatterRules::positions($row['rule'], $row['world_seed'],
        $row['chunk_x'], $row['chunk_z']), JSON_THROW_ON_ERROR), "\n";
}
