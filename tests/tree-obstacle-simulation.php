<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\SaplingFeatureSelector;

foreach(['FeatureRandom','TreeFeatureClearance','SaplingFeatureSelector','AcaciaFeatureGenerator','CherryFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
$cases=['flat'=>null,'center'=>[0,3,0],'near'=>[1,3,0],
    'branch3'=>[3,5,0],'branch4'=>[4,6,0],'outer'=>[3,8,0]];
$results=[];
foreach(['acacia','cherry'] as $species) foreach($cases as $name=>$stone){
    $through=static fn(int $x,int $y,int $z) : bool => $stone===null || [$x,$y,$z]!==$stone;
    $success=$logs=$clipped=0;$count=4096;
    for($i=0;$i<$count;++$i){
        $seed=unpack('N',substr(hash('sha256',"obstacle-v1:$species:$name:$i",true),0,4))[1];
        $shape=SaplingFeatureSelector::generate($species,1,$seed,100,$through);
        $wood=0;$hit=false;
        foreach($shape as [$x,$y,$z,$kind]){
            if($kind!=='l'){ continue; }
            if($stone!==null && [$x,$y,$z]===$stone){ $hit=true; continue; }
            ++$wood;
        }
        if($wood){ ++$success;$logs+=$wood;$clipped+=(int)$hit; }
    }
    $results["$species:$name"]=['n'=>$count,'grown'=>$success,'mean_logs'=>$success?$logs/$success:0,
        'clipped_wood'=>$clipped];
}
echo json_encode($results,JSON_THROW_ON_ERROR),"\n";
