<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureSeeds;
use VanillaTrees\AzaleaFeatureGenerator;
use VanillaTrees\CherryFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','AzaleaFeatureGenerator','CherryFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc !== 3){ throw new InvalidArgumentException('Expected capture and report paths'); }
$capture=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$map=static function(array $shape) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$k,$a]){
        if(!in_array($k,['l','f','a','b'],true)){ continue; }
        $out["$x:$y:$z"]=in_array($k,['f','a','b'],true)?'f:_':"$k:$a";
    }
    return $out;
};
$report=[];
foreach(['azalea','cherry'] as $species){
    $missing=$extra=$changed=[]; $examples=[]; $exact=0;
    foreach($capture['chunks'] as $chunk){
        $seed=FeatureSeeds::rule($capture['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$species}_rule");
        $shape=$species==='azalea'?AzaleaFeatureGenerator::generate($seed,1):CherryFeatureGenerator::generate($seed,1);
        $a=$map($chunk['trees'][$species]); $b=$map($shape);
        $m=array_diff_key($a,$b); $e=array_diff_key($b,$a); $c=array_diff_assoc(array_intersect_key($a,$b),$b);
        if(!$m && !$e && !$c){ ++$exact; }
        foreach($m as $p=>$k){ $missing[$k]=($missing[$k]??0)+1; }
        foreach($e as $p=>$k){ $extra[$k]=($extra[$k]??0)+1; }
        foreach($c as $p=>$k){ $key="$k -> {$b[$p]}"; $changed[$key]=($changed[$key]??0)+1; }
        if(($m||$e||$c) && count($examples)<12){
            $examples[]=['chunk'=>[$chunk['cx'],$chunk['cz']],'missing'=>$m,'extra'=>$e,'changed'=>$c];
        }
    }
    $report[$species]=compact('exact','missing','extra','changed','examples');
}
file_put_contents($argv[2],json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $species=>$row){ unset($row['examples']); echo "$species ",json_encode($row),"\n"; }
