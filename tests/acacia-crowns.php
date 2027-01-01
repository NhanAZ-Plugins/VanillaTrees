<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CoherentShapeGenerator;
use VanillaTrees\TreeShapeGenerator;

require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
require_once \VanillaTrees\ClassLoader::file('TreeShapeGenerator');
$root = dirname(__DIR__);
$generator = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$method = new ReflectionMethod(CoherentShapeGenerator::class, 'growAcaciaCrown');
for($seed = 0; $seed < 4096; ++$seed){
    $shape = $generator->generate('acacia', 1, $seed);
    if($shape !== $generator->generate('acacia', 1, $seed)){ throw new RuntimeException('Non-deterministic shape'); }
    $cells = $leaves = [];
    foreach($shape as $cell){
        [$x, $y, $z, $kind] = $cell;
        $key = "$x:$y:$z";
        if(isset($cells[$key])){ throw new RuntimeException("Duplicate block at $key"); }
        $cells[$key] = $cell;
        if($kind === 'f'){ $leaves[$key] = true; }
    }
    if(!$method->invokeArgs(null, [&$cells])){ throw new RuntimeException("Invalid wood path at seed $seed"); }
    $predicted = array_filter($cells, static fn(array $cell) => $cell[3] === 'f');
    if(array_diff_key($predicted, $leaves) || array_diff_key($leaves, $predicted)){
        throw new RuntimeException("Inconsistent crown at seed $seed");
    }
}
if($argc === 1){ echo "Acacia checks passed for 4096 seeds\n"; exit; }
if($argc !== 3){ throw new InvalidArgumentException('Provide BDS gzip and report paths'); }
$stream = gzopen($argv[1], 'rb');
if($stream === false){ throw new RuntimeException('Cannot open BDS archive'); }
$modes = [];
while(($line = gzgets($stream)) !== false){
    $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR)['data'];
    if($event['variant'] !== ['acacia', 1]){ continue; }
    $wood = $leaves = [];
    foreach(explode('.', $event['shape']) as $token){
        if($token === ''){ continue; }
        $n = intval(substr($token, 0, -2), 36);
        $x = $n % 37 - 18; $z = intdiv($n, 37) % 37 - 18; $y = intdiv($n, 1369) - 8;
        $key = "$x:$y:$z"; $kind = $token[-2];
        if($kind === 'l'){ $wood[$key] = [$x, $y, $z, 'l', $token[-1]]; }
        elseif($kind === 'f'){ $leaves[$key] = true; }
    }
    if(!$method->invokeArgs(null, [&$wood])){ throw new RuntimeException('Unable to infer acacia crown'); }
    $predicted = array_filter($wood, static fn(array $cell) => $cell[3] === 'f');
    $mode = $event['mode'];
    $modes[$mode] ??= ['trees'=>0, 'exact_crowns'=>0, 'false_leaves'=>0, 'missing_leaves'=>0];
    ++$modes[$mode]['trees'];
    $modes[$mode]['exact_crowns'] += array_diff_key($predicted, $leaves) === [] && array_diff_key($leaves, $predicted) === [] ? 1 : 0;
    $modes[$mode]['false_leaves'] += count(array_diff_key($predicted, $leaves));
    $modes[$mode]['missing_leaves'] += count(array_diff_key($leaves, $predicted));
}
gzclose($stream);
if(!$modes){ throw new RuntimeException('No acacia samples'); }
$report = ['method'=>'Conditional crown reconstruction from BDS wood using the actual PHP rule. ' .
    'This diagnostic excludes wood-generation errors and does not measure independent tree parity.', 'modes'=>$modes];
file_put_contents($argv[2], json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
echo "Wrote {$argv[2]}\n";
