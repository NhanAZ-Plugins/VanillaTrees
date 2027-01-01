<?php
declare(strict_types=1);

use VanillaTrees\FeatureRandom;
use VanillaTrees\SaplingFeatureSelector;

$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){
        require_once "$root/src/VanillaTrees/".substr($class,13).'.php';
    }
});
$count=(int)($argv[1] ?? 1024);
if($count < 1 || $count > 100000){ throw new InvalidArgumentException('Invalid sample count'); }
$cases=['none'=>null,'center2'=>[0,2,0],'inside2'=>[1,2,1],
    'east1'=>[2,1,0],'east2'=>[2,2,0],'west2'=>[-1,2,0],
    'south2'=>[0,2,2],'north2'=>[0,2,-1],'diagonal2'=>[2,2,2],
    'east4'=>[2,4,0],'east6'=>[2,6,0],'east8'=>[2,8,0],
    'two4'=>[3,4,0],'center6'=>[0,6,0],'center9'=>[0,9,0]];
$results=[];
foreach(['dark_oak','pale_oak'] as $species) foreach($cases as $name=>$stone){
    $random=new FeatureRandom(0x319764);
    $grown=0;
    for($i=0;$i<$count;++$i){
        $ready=false;
        $through=static fn(int $x,int $y,int $z) : bool =>
            $y>=0 && ($stone===null || [$x,$y,$z]!==$stone);
        for($n=0;$n<10+($i%16===0 ? 0 : 1);++$n){
            if($random->between(1,100)>45){ continue; }
            if(!$ready){ $ready=true; continue; }
            if(SaplingFeatureSelector::generate($species,2,$random->next(),0,$through)){
                ++$grown; break;
            }
        }
    }
    $results["$species:$name"]=['total'=>$count,'grown'=>$grown];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
