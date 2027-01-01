<?php

declare(strict_types=1);

use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\TreeScatterRules;

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/FeatureSeeds.php';
require_once __DIR__ . '/../src/VanillaTrees/TreeScatterRules.php';

while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(TreeScatterRules::positions($row['rule'], $row['world_seed'],
        $row['chunk_x'], $row['chunk_z']), JSON_THROW_ON_ERROR), "\n";
}
