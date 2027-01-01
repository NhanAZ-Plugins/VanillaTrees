<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('CherryFeatureGenerator');

use VanillaTrees\CherryFeatureGenerator;

while(($line = fgets(STDIN)) !== false){
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    echo json_encode(CherryFeatureGenerator::generate($input['seed'], $input['skip'] ?? 0), JSON_THROW_ON_ERROR), "\n";
}
