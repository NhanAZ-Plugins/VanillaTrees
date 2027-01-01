<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();

use VanillaTrees\FeatureRandom;
use VanillaTrees\SimpleTreeFeatureGenerator;
use VanillaTrees\RoofedFeatureGenerator;
require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('SimpleTreeFeatureGenerator');
require_once \VanillaTrees\ClassLoader::file('RoofedFeatureGenerator');
while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $r = new FeatureRandom($row['seed']);
    $shape = $row['species'] === 'dark_oak'
        ? RoofedFeatureGenerator::generateWithRandom($r,false,true)
        : SimpleTreeFeatureGenerator::generateWithRandom($row['species'],$r,false,true);
    echo json_encode($shape,JSON_THROW_ON_ERROR), "\n";
}
