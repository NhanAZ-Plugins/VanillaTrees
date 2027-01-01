<?php
declare(strict_types=1);

use VanillaTrees\{FeatureRandom,FeatureShapeGenerator,NativeTreeGenerator,TreeShapeGenerator,
    SimpleTreeFeatureGenerator,FancyOakFeatureGenerator};

$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){
        require_once "$root/src/VanillaTrees/".substr($class,13).'.php';
    }
});
$trees=new TreeShapeGenerator(file_get_contents("$root/resources/native-tree-model.json.gz"),
    file_get_contents("$root/resources/native-coherent-model.json.gz"));
$features=new FeatureShapeGenerator(file_get_contents("$root/resources/native-feature-model.json.gz"));
$generator=new NativeTreeGenerator($trees,$features,static function(string $message) : void{});
$count=(int)($argv[1]??4096);
if($count<1){ throw new InvalidArgumentException('Count must be positive'); }
$results=[];
foreach(['oak','spruce','jungle'] as $species){
    $stats=['fancy'=>0,'vined'=>0,'ordinary'=>0];
    for($seed=0;$seed<$count;++$seed){
        $r=new FeatureRandom($seed); $route='ordinary';
        if($species==='oak' && $r->between(0,9)===0){
            $route='fancy'; $expected=FancyOakFeatureGenerator::generateWithRandom($r);
        }elseif($species==='jungle'){
            $route='vined'; $expected=SimpleTreeFeatureGenerator::generateWithRandom('jungle',$r,true);
        }else{
            $vines=$r->between(0,11)===0;
            if($vines){ $route='vined'; }
            $expected=SimpleTreeFeatureGenerator::generateWithRandom($species,$r,false,$vines);
        }
        if($generator->generateShape($species,1,$seed,100)!==$expected){
            throw new RuntimeException("Unexpected $species route for seed $seed");
        }
        ++$stats[$route];
    }
    $results[$species]=$stats;
}
echo json_encode(['scope'=>'Standing world feature routing. This is not BDS seed parity.',
    'seeds_per_species'=>$count,'results'=>$results],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
