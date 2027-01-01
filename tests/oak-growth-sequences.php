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
$count=(int)($argv[1] ?? 4096);
if($count < 1 || $count > 100000){ throw new InvalidArgumentException('Invalid sample count'); }
$cases=['none'=>null,'east1'=>[1,2,0],'east2'=>[2,2,0],'center2'=>[0,2,0]];
$results=[];
foreach($cases as $name=>$stone){
    $grown=$horizontal=0;
    $attempts=[];
    $random=new FeatureRandom(0x17425);
    for($i=0;$i<$count;++$i){
        $ready=false;
        $limit=10+($i%16===0 ? 0 : 1);
        for($n=1;$n<=$limit;++$n){
            if($random->between(1,100)>45){ continue; }
            if(!$ready){ $ready=true; continue; }
            $through=static fn(int $x,int $y,int $z) : bool =>
                $y>=0 && ($stone===null || [$x,$y,$z]!==$stone);
            // NativeTreeGenerator first checks the central column.
            if($stone!==null && $stone[0]===0 && $stone[2]===0 && $stone[1]>=1 && $stone[1]<=4){ continue; }
            $shape=SaplingFeatureSelector::generate('oak',1,$random->next(),0,$through);
            if(!$shape){ continue; }
            ++$grown;
            foreach($shape as [$x,$y,$z,$kind,$axis]){
                if($kind==='l' && in_array($axis,['x','z'],true)){ ++$horizontal; break; }
            }
            $attempts[$n]=($attempts[$n] ?? 0)+1;
            break;
        }
    }
    $results[$name]=['total'=>$count,'grown'=>$grown,'horizontal'=>$horizontal,'growth_at_attempt'=>$attempts];
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
