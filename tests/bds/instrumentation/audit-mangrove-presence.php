<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MangroveFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','MangroveFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc!==2){ throw new InvalidArgumentException('Expected capture path'); }
$raw=file_get_contents($argv[1]);
if(str_ends_with($argv[1],'.gz')){ $raw=gzdecode($raw); }
$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
$out=[];
foreach($data['specs'] as $spec){
    $name=$spec['name'];
    if(!in_array($name,['mangrove','tall_mangrove'],true)){ continue; }
    $counts=['both_grow'=>0,'both_fail'=>0,'bds_only'=>0,'plugin_only'=>0,'cases'=>[]];
    foreach($data['chunks'] as $chunk){
        $seed=FeatureSeeds::rule($data['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$name}_rule");
        $shape=MangroveFeatureGenerator::generateWithRandom(new FeatureRandom($seed,1083),$name==='tall_mangrove');
        $actual=(bool)array_filter($chunk['trees'][$name],static fn(array $b) : bool => $b[3]==='l');
        $predicted=$shape!==null && (bool)array_filter($shape,static fn(array $b) : bool => $b[3]==='l');
        $key=$actual ? ($predicted?'both_grow':'bds_only') : ($predicted?'plugin_only':'both_fail');
        ++$counts[$key];
        if($key!=='both_grow'){ $counts['cases'][]=['chunk'=>[$chunk['cx'],$chunk['cz']],'result'=>$key,'seed'=>$seed]; }
    }
    $out[$name]=$counts;
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
