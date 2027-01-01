<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureShapeGenerator');

$root = dirname(__DIR__);
$generator = new \VanillaTrees\FeatureShapeGenerator(file_get_contents("$root/resources/models/native-world-feature-model.json.gz"));
foreach(['super_birch','swamp_oak','jungle_bush','tall_mangrove'] as $key){
    for($seed = 0; $seed < 512; ++$seed){
        echo json_encode(['key'=>$key, 'shape'=>$generator->generate($key, $seed)], JSON_THROW_ON_ERROR), "\n";
    }
}
