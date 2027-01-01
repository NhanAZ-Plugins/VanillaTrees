<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('ChorusGrower');

use Random\Engine\Mt19937;
use Random\Randomizer;
use VanillaTrees\ChorusGrower;

$model = json_decode(gzdecode(file_get_contents(__DIR__ . '/../resources/models/native-fungal-model.json.gz')), true, 512, JSON_THROW_ON_ERROR);
foreach(['crimson_fungus', 'warped_fungus'] as $kind){
    for($seed = 0; $seed < 128; ++$seed){
        $random = new Randomizer(new Mt19937($seed));
        $pool = $model['templates'][$kind];
        echo json_encode(['kind'=>$kind, 'shape'=>$pool[$random->getInt(0, count($pool) - 1)]], JSON_THROW_ON_ERROR), "\n";
    }
}
$chorus = new ChorusGrower();
for($seed = 0; $seed < 512; ++$seed){
    $shape = [];
    foreach($chorus->shape($seed) as [$x,$y,$z,$kind,$age]){
        $shape[] = [$x,$y,$z,$kind === 'flower' ? 'chorus_flower' : 'chorus_plant', ['age'=>$age]];
    }
    echo json_encode(['kind'=>'chorus', 'shape'=>$shape], JSON_THROW_ON_ERROR), "\n";
}
