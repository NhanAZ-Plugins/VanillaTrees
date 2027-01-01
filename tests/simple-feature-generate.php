<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\SimpleTreeFeatureGenerator;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('SimpleTreeFeatureGenerator');
require_once \VanillaTrees\ClassLoader::file('AcaciaFeatureGenerator');
require_once \VanillaTrees\ClassLoader::file('PineTreeFeatureGenerator');

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $shape = match($r['species']){
        'acacia' => VanillaTrees\AcaciaFeatureGenerator::generate($r['seed'], $r['offset'] ?? 0),
        'pine' => VanillaTrees\PineTreeFeatureGenerator::generate($r['seed'], $r['offset'] ?? 0),
        default => SimpleTreeFeatureGenerator::generate($r['species'], $r['seed'], $r['offset'] ?? 0, $r['vines'] ?? false)
    };
    echo json_encode($shape, JSON_THROW_ON_ERROR), "\n";
}
