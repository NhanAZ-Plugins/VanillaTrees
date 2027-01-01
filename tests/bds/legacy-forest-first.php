<?php

declare(strict_types=1);

use VanillaTrees\FeatureSeeds;
use VanillaTrees\LegacyForestRule;

require_once __DIR__ . '/../../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../../src/VanillaTrees/FeatureSeeds.php';
require_once __DIR__ . '/../../src/VanillaTrees/LegacyForestRule.php';

while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    $biome = $q['biome'];
    [$r,$count] = LegacyForestRule::begin($q['world_seed'],$q['cx'],$q['cz'],$biome);
    if($count === 0){ echo "null\n"; continue; }
    [$x,$z,$species] = LegacyForestRule::next($r,$q['cx'],$q['cz'],$biome);
    echo json_encode(['position'=>[$x,$z],'species'=>$species,'count'=>$count]), "\n";
}
