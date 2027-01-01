<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CherryFeatureGenerator;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('CherryFeatureGenerator');
while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(CherryFeatureGenerator::generate($r['seed'], $r['offset'] ?? 0), JSON_THROW_ON_ERROR), "\n";
}
