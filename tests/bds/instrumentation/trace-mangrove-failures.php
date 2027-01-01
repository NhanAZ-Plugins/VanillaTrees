<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MangroveFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds'] as $class){ require_once \VanillaTrees\ClassLoader::file($class); }
if($argc!==2){ throw new InvalidArgumentException('Expected capture path'); }
// Instrument a local copy in memory. The production generator remains unchanged.
$source=file_get_contents(\VanillaTrees\ClassLoader::file('MangroveFeatureGenerator'));
$source=substr($source,strpos($source,'declare(strict_types=1)'));
$lines=explode("\n",$source);
foreach($lines as $i=>&$line){
    $line=str_replace(['return false;','return null;'],"throw new \\RuntimeException('failure line ".($i+1)."');",$line);
}
unset($line);
eval(implode("\n",$lines));
$data=json_decode(gzdecode(file_get_contents($argv[1])),true,512,JSON_THROW_ON_ERROR);
foreach($data['specs'] as $spec){
    $name=$spec['name']; if(!str_contains($name,'mangrove')){ continue; }
    foreach($data['chunks'] as $chunk){
        $seed=FeatureSeeds::rule($data['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$name}_rule");
        $actual=(bool)array_filter($chunk['trees'][$name],static fn(array $b) : bool => $b[3]==='l');
        try{ MangroveFeatureGenerator::generateWithRandom(new FeatureRandom($seed,1083),$name==='tall_mangrove'); $reason='generated'; }
        catch(RuntimeException $e){ $reason=$e->getMessage(); }
        if(!$actual || $reason!=='generated'){
            echo json_encode(['chunk'=>[$chunk['cx'],$chunk['cz']],'bds'=>$actual,'reason'=>$reason]),"\n";
        }
    }
}
