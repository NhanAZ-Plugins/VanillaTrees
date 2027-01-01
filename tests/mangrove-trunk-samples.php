<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\MangroveFeatureGenerator;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('MangroveFeatureGenerator');
$count=(int) ($argv[1] ?? 3000);
if($count<1){ throw new InvalidArgumentException('Positive sample count required'); }
for($seed=0;$seed<$count;++$seed){
    $r=new FeatureRandom($seed);
    $shape=MangroveFeatureGenerator::generateWithRandom($r,$r->between(0,99)<85);
    if($shape===null){ echo "null\n"; continue; }
    $wood=array_values(array_filter($shape,static fn(array $c) : bool => $c[3]==='l'));
    $height=0; $lift=PHP_INT_MAX;
    foreach($wood as [$x,$y,$z]){
        $lift=min($lift,$y);
        if($x===0 && $z===0){ ++$height; }
    }
    echo json_encode([$lift,$height,count($wood)-$height],JSON_THROW_ON_ERROR),"\n";
}
