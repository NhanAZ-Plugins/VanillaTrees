<?php

declare(strict_types=1);

use VanillaTrees\RoofedFeatureGenerator;

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/RoofedFeatureGenerator.php';

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(RoofedFeatureGenerator::generate($r['seed'], $r['offset']), JSON_THROW_ON_ERROR), "\n";
}
