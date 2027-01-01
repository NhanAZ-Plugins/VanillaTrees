<?php
declare(strict_types=1);

use VanillaTrees\FeatureRandom;
use VanillaTrees\MangroveFeatureGenerator;
use VanillaTrees\SaplingFeatureSelector;

$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){ require_once "$root/src/VanillaTrees/".substr($class,13).'.php'; }
});
$count=(int)($argv[1] ?? 512);
if($count < 1 || $count > 8192){ throw new InvalidArgumentException('Invalid sample count'); }
$cases=['none'=>null,'side_dirt'=>[1,2,0,'soil'],'center_dirt'=>[0,2,0,'soil'],
    'side_grass'=>[1,2,0,'soil'],'outer_dirt'=>[2,5,0,'soil'],'side_clay'=>[1,2,0,'clay'],
    'side_water'=>[1,2,0,'water'],'side_snow'=>[1,2,0,'free'],
    'side_leaves'=>[1,2,0,'free'],'side_log'=>[1,2,0,'blocked']];
$results=[];
foreach(['oak','birch','acacia','azalea','mangrove'] as $species) foreach($cases as $name=>$obstacle){
    $random=new FeatureRandom(0x71e953);
    $terrain=static function(int $x,int $y,int $z) use($obstacle,$species) : string{
        if($obstacle !== null && [$x,$y,$z] === array_slice($obstacle,0,3)){
            return match($obstacle[3]){
                'clay' => in_array($species,['azalea','mangrove'],true) ? 'soil' : 'blocked',
                'water' => in_array($species,['azalea','mangrove'],true) ? 'free' : 'blocked',
                default => $obstacle[3]
            };
        }
        return $y < 0 ? 'soil' : 'air';
    };
    $through=static function(int $x,int $y,int $z) use($terrain) : bool{
        if($y < 0){ return false; }
        return in_array($terrain($x,$y,$z),['air','soil','free'],true);
    };
    $grown=0; $logs=0;
    for($i=0;$i<$count;++$i){
        $ready=false;
        for($meal=0;$meal<10;++$meal){
            if($random->between(1,100)>45){ continue; }
            if(!in_array($species,['azalea','mangrove'],true) && !$ready){ $ready=true;continue; }
            $seed=$random->next();
            if($species === 'mangrove'){
                $r=new FeatureRandom($seed);
                $shape=MangroveFeatureGenerator::generateWithRandom($r,$r->between(0,99)<85,$terrain) ?? [];
            }else{
                $shape=SaplingFeatureSelector::generate($species,1,$seed,0,$through);
            }
            $n=0;
            foreach($shape as $cell){ if($cell[3] === 'l'){ ++$n; } }
            if($n > 0){ ++$grown;$logs+=$n;break; }
        }
    }
    $results["$species:$name"]=['total'=>$count,'grown'=>$grown,'mean_logs'=>$grown ? $logs/$grown : null];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
