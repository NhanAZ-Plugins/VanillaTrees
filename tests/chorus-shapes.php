<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('ChorusGrower');
$grower = new \VanillaTrees\ChorusGrower();
for($seed=0;$seed<512;++$seed){
    $shape=$grower->shape($seed);
    if($shape !== $grower->shape($seed)){ throw new RuntimeException('Unstable chorus shape'); }
    echo json_encode($shape, JSON_THROW_ON_ERROR), "\n";
}
