<?php
declare(strict_types=1);

use VanillaTrees\FeatureRandom;
use VanillaTrees\MegaTreeFeatureGenerator;

foreach(['FeatureRandom','MegaTreeFeatureGenerator'] as $class){
    require __DIR__ . "/../../../src/VanillaTrees/$class.php";
}
$count=(int)($argv[1]??512);
for($i=0;$i<$count;++$i){
    $seed=unpack('N',substr(hash('sha256',"spruce-alternatives:$i",true),0,4))[1];
    foreach([false,true] as $pine){
        $shape=MegaTreeFeatureGenerator::generate('spruce',$seed,0,100,$pine);
        echo json_encode(['pine'=>$pine,'shape'=>$shape],JSON_THROW_ON_ERROR),"\n";
    }
}
