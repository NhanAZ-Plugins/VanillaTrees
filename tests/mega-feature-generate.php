<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/MegaTreeFeatureGenerator.php';

while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    if($row['columns_only'] ?? false){
        echo json_encode(\VanillaTrees\MegaTreeFeatureGenerator::podzolColumns($row['seed'],
            $row['offset'] ?? 0), JSON_THROW_ON_ERROR), "\n";
        continue;
    }
    echo json_encode(\VanillaTrees\MegaTreeFeatureGenerator::generate($row['species'], $row['seed'],
        $row['offset'] ?? 0, $row['base_y'] ?? 0, $row['pine'] ?? false), JSON_THROW_ON_ERROR), "\n";
}
