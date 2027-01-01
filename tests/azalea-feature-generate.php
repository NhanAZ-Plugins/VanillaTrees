<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/AzaleaFeatureGenerator.php';
while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    echo json_encode(\VanillaTrees\AzaleaFeatureGenerator::generate($q['seed']),JSON_THROW_ON_ERROR), "\n";
}
