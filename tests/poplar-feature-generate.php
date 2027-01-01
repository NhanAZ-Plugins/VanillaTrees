<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/PoplarFeatureGenerator.php';
while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    echo json_encode(\VanillaTrees\PoplarFeatureGenerator::generate($q['seed'],0,$q['color']),JSON_THROW_ON_ERROR), "\n";
}
