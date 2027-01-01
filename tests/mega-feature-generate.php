<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('MegaTreeFeatureGenerator');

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
