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
$capture = json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$normalize = static function(array $shape, bool $full) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$kind,$axis]){
        if(!in_array($kind,['l','f','a','b'],true)){ continue; }
        if(!$full && in_array($kind,['f','a','b'],true)){ $kind='f'; $axis='_'; }
        $out["$x:$y:$z:$kind:$axis"]=true;
    }
    return $out;
};
$report=[];
foreach(['azalea','cherry'] as $species){
    for($offset=0;$offset<=8;++$offset){
        $scores=['development'=>[],'holdout'=>[]];
        foreach($capture['chunks'] as $i=>$chunk){
            $target=$chunk['trees'][$species];
            if(!array_filter($target,static fn(array $b) : bool => $b[3]==='l')){ continue; }
            $seed=FeatureSeeds::rule($capture['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$species}_rule");
            $shape=$species==='azalea'?AzaleaFeatureGenerator::generate($seed,$offset):CherryFeatureGenerator::generate($seed,$offset);
            $row=[];
            foreach([false,true] as $full){
                $a=$normalize($target,$full); $b=$normalize($shape,$full);
                $intersection=count(array_intersect_key($a,$b));
                $row[$full?'full':'geometry']=$intersection/count($a+$b);
            }
            $scores[$i<32?'development':'holdout'][]=$row;
        }
        foreach($scores as $split=>$rows){
            if(!$rows){ continue; }
            $report[$species][$offset][$split]=['n'=>count($rows),
                'geometry'=>round(array_sum(array_column($rows,'geometry'))/count($rows),4),
                'full'=>round(array_sum(array_column($rows,'full'))/count($rows),4),
                'exact_geometry'=>count(array_filter($rows,static fn(array $r) : bool => $r['geometry']==1.0))];
        }
    }
}
$output=['scope'=>'Controlled native tree feature in BDS. Offsets 0–8 are exploratory. '
    . 'Coordinates and axes are compared directly, without rotations. Missing trees are excluded.', 'results'=>$report];
file_put_contents($argv[2],json_encode($output,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $species=>$offsets){
    foreach($offsets as $offset=>$splits){ echo "$species offset=$offset ",json_encode($splits),"\n"; }
}
