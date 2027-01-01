<?php

declare(strict_types=1);

use VanillaTrees\MangroveFeatureGenerator;

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/MangroveFeatureGenerator.php';

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(MangroveFeatureGenerator::generate($r['seed'], $r['tall'], $r['offset'] ?? 0),
        JSON_THROW_ON_ERROR), "\n";
}
