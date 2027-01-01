<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureSeeds;
use VanillaTrees\LegacyForestRule;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');
require_once \VanillaTrees\ClassLoader::file('LegacyForestRule');

while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    $biome = $q['biome'];
    [$r,$count] = LegacyForestRule::begin($q['world_seed'],$q['cx'],$q['cz'],$biome);
    if($count === 0){ echo "null\n"; continue; }
    [$x,$z,$species] = LegacyForestRule::next($r,$q['cx'],$q['cz'],$biome);
    echo json_encode(['position'=>[$x,$z],'species'=>$species,'count'=>$count]), "\n";
}
