<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/CherryFeatureGenerator.php';

use VanillaTrees\CherryFeatureGenerator;

while(($line = fgets(STDIN)) !== false){
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    echo json_encode(CherryFeatureGenerator::generate($input['seed'], $input['skip'] ?? 0), JSON_THROW_ON_ERROR), "\n";
}
