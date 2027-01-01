<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\TreeShapeGenerator;

$root = dirname(__DIR__);
require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
require_once \VanillaTrees\ClassLoader::file('TreeShapeGenerator');
$generator = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));

function validAzaleaWood(array $cells) : bool{
    $wood = []; $roots = [];
    foreach($cells as [$x, $y, $z, $kind, $axis]){
        if($kind === 'l'){
            if($axis !== 'y'){ return false; }
            $wood[] = [$x, $y, $z];
        }elseif($kind === 'd'){ $roots[] = [$x, $y, $z]; }
    }
    if($roots !== [[0, -1, 0]] || !in_array(count($wood), [5, 6], true)){ return false; }
    $height = count($wood) - 1;
    $actual = [];
    foreach($wood as [$x, $y, $z]){ $actual["$x:$y:$z"] = true; }
    foreach([[1,0], [-1,0], [0,1], [0,-1]] as [$dx, $dz]){
        $expected = [];
        for($y = 0; $y < $height - 2; ++$y){ $expected["0:$y:0"] = true; }
        $y = $height - 2; $expected["$dx:$y:$dz"] = true; ++$y;
        $expected[(2*$dx) . ":$y:" . (2*$dz)] = true;
        $expected[(3*$dx) . ":$y:" . (3*$dz)] = true;
        if(count($actual) === count($expected) && array_diff_key($actual, $expected) === []){ return true; }
    }
    return false;
}

foreach(['azalea', 'flowering_azalea'] as $species){
    for($seed = 0; $seed < 1024; ++$seed){
        $shape = $generator->generate($species, 1, $seed);
        if(!validAzaleaWood($shape) || $shape !== $generator->generate($species, 1, $seed)){
            throw new RuntimeException("Invalid $species at seed $seed");
        }
    }
}
if($argc === 1){ echo "Azalea wood checks passed for both variants\n"; exit; }
if($argc !== 3){ throw new InvalidArgumentException('Provide BDS gzip and report paths'); }
$stream = gzopen($argv[1], 'rb');
if($stream === false){ throw new RuntimeException('Cannot open BDS archive'); }
$results = [];
while(($line = gzgets($stream)) !== false){
    $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR)['data'];
    $species = $event['variant'][0];
    if(!in_array($species, ['azalea', 'flowering_azalea'], true)){ continue; }
    $cells = [];
    foreach(explode('.', $event['shape']) as $token){
        if($token === '' || !in_array($token[-2], ['l','d'], true)){ continue; }
        $n = intval(substr($token, 0, -2), 36);
        $cells[] = [$n % 37 - 18, intdiv($n, 1369) - 8, intdiv($n, 37) % 37 - 18, $token[-2], $token[-1]];
    }
    $results[$species] ??= ['trees'=>0, 'matching_wood'=>0];
    ++$results[$species]['trees'];
    if(validAzaleaWood($cells)){ ++$results[$species]['matching_wood']; }
}
gzclose($stream);
if(!$results){ throw new RuntimeException('No azalea samples'); }
file_put_contents($argv[2], json_encode(['method'=>'Trunk and rooted dirt only, allowing cardinal turns.',
    'results'=>$results], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
echo "Wrote {$argv[2]}\n";
