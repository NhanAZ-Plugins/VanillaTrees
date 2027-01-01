<?php

declare(strict_types=1);

use VanillaTrees\SimpleTreeFeatureGenerator;

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/SimpleTreeFeatureGenerator.php';
require_once __DIR__ . '/../src/VanillaTrees/AcaciaFeatureGenerator.php';
require_once __DIR__ . '/../src/VanillaTrees/PineTreeFeatureGenerator.php';

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $shape = match($r['species']){
        'acacia' => VanillaTrees\AcaciaFeatureGenerator::generate($r['seed'], $r['offset'] ?? 0),
        'pine' => VanillaTrees\PineTreeFeatureGenerator::generate($r['seed'], $r['offset'] ?? 0),
        default => SimpleTreeFeatureGenerator::generate($r['species'], $r['seed'], $r['offset'] ?? 0, $r['vines'] ?? false)
    };
    echo json_encode($shape, JSON_THROW_ON_ERROR), "\n";
}
