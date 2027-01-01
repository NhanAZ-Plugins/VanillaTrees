<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\TreeScatterRules;

foreach(['FeatureRandom','FeatureSeeds','TreeScatterRules'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
$capture = json_decode(file_get_contents(__DIR__ . '/../runs/2026-12-31-feature-streams/vanilla-rule-markers.json'),
    true, 512, JSON_THROW_ON_ERROR);
$rules = ['290'=>TreeScatterRules::CHERRY,'300'=>TreeScatterRules::PALE_OAK,'310'=>TreeScatterRules::MANGROVE];
$normalize = static function(array $positions) : array{
    $positions = array_unique(array_map(static fn(array $p) : string => implode(':',$p),$positions));
    sort($positions, SORT_STRING);
    return $positions;
};
$checked = 0;
foreach($capture['chunks'] as $chunk){
    foreach($rules as $height => $rule){
        $expected = TreeScatterRules::positions($rule,$capture['world_seed'],$chunk['cx'],$chunk['cz']);
        $actual = $chunk['positions'][$height];
        if($normalize($expected) !== $normalize($actual)){
            throw new RuntimeException("BDS $rule mismatch at {$chunk['cx']},{$chunk['cz']}");
        }
        ++$checked;
    }
}
echo "Matched $checked BDS vanilla-rule chunk marker sets.\n";
