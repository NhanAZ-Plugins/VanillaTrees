<?php
declare(strict_types=1);
use VanillaTrees\FeatureRandom;
use VanillaTrees\TreeFeatureClearance;

$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){ require_once "$root/src/VanillaTrees/".substr($class,13).'.php'; }
});
$count=(int)($argv[1] ?? 4096);
if($count<1 || $count>100000){ throw new InvalidArgumentException('Invalid sample count'); }
$cases=['none'=>null,'east2y5'=>[2,5,0],'east2y8'=>[2,8,0],'center8'=>[0,8,0]];
$results=[];
foreach(['spruce','birch','jungle'] as $species) foreach($cases as $name=>$stone){
    $random=new FeatureRandom(0x6b91e1);
    $through=static fn(int $x,int $y,int $z) : bool => $y>=0 && ($stone===null || [$x,$y,$z]!==$stone);
    $grown=0; $at=[];
    for($i=0;$i<$count;++$i){
        $ready=false;
        // The BDS simulated player could use one meal every three calls.
        for($n=1;$n<=8;++$n){
            if($random->between(1,100)>45){ continue; }
            if(!$ready){ $ready=true; continue; }
            $r=new FeatureRandom($random->next());
            if($species!=='birch'){ $r->between(0,11); }
            $height=$species==='spruce' ? $r->between(6,9) :
                ($species==='birch' ? $r->between(5,7) : $r->between(4,10));
            if(!TreeFeatureClearance::allows($height,false,$through)){ continue; }
            ++$grown; $at[$n]=($at[$n] ?? 0)+1; break;
        }
    }
    $results["$species:$name"]=['total'=>$count,'grown'=>$grown,'growth_at_usable_meal'=>$at];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
