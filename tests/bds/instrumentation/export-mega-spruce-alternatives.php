<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\MegaTreeFeatureGenerator;

foreach(['FeatureRandom','MegaTreeFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
$count=(int)($argv[1]??512);
for($i=0;$i<$count;++$i){
    $seed=unpack('N',substr(hash('sha256',"spruce-alternatives:$i",true),0,4))[1];
    foreach([false,true] as $pine){
        $shape=MegaTreeFeatureGenerator::generate('spruce',$seed,0,100,$pine);
        echo json_encode(['pine'=>$pine,'shape'=>$shape],JSON_THROW_ON_ERROR),"\n";
    }
}
