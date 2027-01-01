<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\MangroveFeatureGenerator;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('MangroveFeatureGenerator');

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(MangroveFeatureGenerator::generate($r['seed'], $r['tall'], $r['offset'] ?? 0),
        JSON_THROW_ON_ERROR), "\n";
}
