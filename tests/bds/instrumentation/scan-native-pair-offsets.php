<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MegaTreeFeatureGenerator;
use VanillaTrees\AcaciaFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','MegaTreeFeatureGenerator','AcaciaFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc!==2){ throw new InvalidArgumentException('Expected capture path'); }
$data=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$wood=static function(array $shape) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$k,$a]){ if($k==='l'){ $out["$x:$y:$z:$a"]=true; } }
    return $out;
};
foreach($data['specs'] as $spec){
    $name=$spec['name'];
    if(!in_array($name,['jungle2','acacia'],true)){ continue; }
    $scores=[];
    for($offset=0;$offset<512;++$offset){
        $sum=0; $exact=0;
        foreach(array_slice($data['chunks'],0,8) as $c){
            $seed=FeatureSeeds::rule($data['world_seed'],$c['cx'],$c['cz'],"vtseed:{$name}_rule");
            $y=$spec['base']+$spec['stride']*(($c['cx']&1)*2+($c['cz']&1));
            $r=new FeatureRandom($seed,$offset);
            $shape=$name==='jungle2'?MegaTreeFeatureGenerator::generateWithRandom('jungle',$r,$y):AcaciaFeatureGenerator::generateWithRandom($r);
            $a=$wood($c['trees'][$name]); $b=$wood($shape);
            $intersection=count(array_intersect_key($a,$b)); $union=count($a+$b);
            $sum+=$union?$intersection/$union:0; $exact+=(int)($a===$b);
        }
        $scores[$offset]=[$sum/8,$exact];
    }
    uasort($scores,static fn(array $a,array $b) : int => $b[0]<=>$a[0]);
    echo "$name ",json_encode(array_slice($scores,0,8,true)),"\n";
}
