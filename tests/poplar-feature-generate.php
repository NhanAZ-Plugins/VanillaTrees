<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('PoplarFeatureGenerator');
while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    echo json_encode(\VanillaTrees\PoplarFeatureGenerator::generate($q['seed'],0,$q['color']),JSON_THROW_ON_ERROR), "\n";
}
