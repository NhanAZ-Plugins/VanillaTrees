<?php
declare(strict_types=1);
use VanillaTrees\FeatureRandom;
use VanillaTrees\TreeFeatureClearance;

$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){
        require_once "$root/src/VanillaTrees/".substr($class,13).'.php';
    }
});
$count=(int)($argv[1] ?? 512);
if($count < 1 || $count > 100000){ throw new InvalidArgumentException('Invalid sample count'); }
$cases=['none'=>null,'inside2'=>[1,2,1],'base_west'=>[-1,0,0],'base_north'=>[0,0,-1],
    'base_east'=>[2,0,0],'base_south'=>[0,0,2],'base_diag'=>[-1,0,-1],
    'west2'=>[-2,2,0],'east2'=>[2,2,0],'east3'=>[3,2,0],
    'east2y14'=>[2,14,0],'center14'=>[0,14,0],'center25'=>[0,25,0]];
$results=[];
foreach(['spruce','jungle'] as $species) foreach($cases as $name=>$stone){
    $random=new FeatureRandom(0x4197ac);
    $grown=0;
    $through=static fn(int $x,int $y,int $z) : bool =>
        $y>=0 && ($stone===null || [$x,$y,$z]!==$stone);
    for($i=0;$i<$count;++$i){
        $ready=false;
        for($n=0;$n<10+($i%16===0 ? 0 : 1);++$n){
            if($random->between(1,100)>45){ continue; }
            if(!$ready){ $ready=true; continue; }
            $seed=$random->next();
            $height=TreeFeatureClearance::height($species,2,$seed,0);
            if(TreeFeatureClearance::allows($height,true,$through)){ ++$grown; break; }
        }
    }
    $results["$species:$name"]=['total'=>$count,'grown'=>$grown];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
