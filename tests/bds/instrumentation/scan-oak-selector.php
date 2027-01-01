<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\SimpleTreeFeatureGenerator as Simple;
use VanillaTrees\FancyOakFeatureGenerator as Fancy;
use VanillaTrees\SaplingFeatureSelector;

foreach(['FeatureRandom','FeatureSeeds','SimpleTreeFeatureGenerator','FancyOakFeatureGenerator',
    'TreeFeatureClearance','SaplingFeatureSelector'] as $class){ require_once \VanillaTrees\ClassLoader::file($class); }
if($argc!==2){ throw new InvalidArgumentException('Expected selector capture'); }
$data=json_decode(gzdecode(file_get_contents($argv[1])),true,512,JSON_THROW_ON_ERROR);
$map=static function(array $shape) : array{
    $m=[];
    foreach($shape as [$x,$y,$z,$k]){
        if(abs($x)<=7 && abs($z)<=7 && $y>=0 && $y<=20 && in_array($k,['l','f'],true)){
            $m["$x:$y:$z:$k"]=true;
        }
    }
    return $m;
};
$scores=[];
foreach(range(4,12) as $offset) foreach(['simple','fancy','selector'] as $mode){
    $sum=0; $exact=0;
    foreach($data['chunks'] as $chunk){
        $seed=FeatureSeeds::rule($data['world_seed'],$chunk['cx'],$chunk['cz'],'vtseed:oak_rule');
        $r=new FeatureRandom($seed,$offset);
        $shape=match($mode){
            'simple'=>Simple::generateWithRandom('oak',$r),
            'fancy'=>Fancy::generateWithRandom($r),
            'selector'=>SaplingFeatureSelector::generateWithRandom('oak',1,$r)
        };
        $a=$map($chunk['trees']['oak']); $b=$map($shape); $same=count(array_intersect_key($a,$b));
        $score=$same/max(1,count($a)+count($b)-$same); $sum+=$score; $exact+=(int)($score==1);
    }
    $scores["$mode:$offset"]=['mean'=>round($sum/count($data['chunks']),5),'exact'=>$exact];
}
uasort($scores,static fn(array $a,array $b) : int => $b['mean']<=>$a['mean']);
echo json_encode($scores,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
