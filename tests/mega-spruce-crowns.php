<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CoherentShapeGenerator;
use VanillaTrees\SpruceCrownProfiles;
use VanillaTrees\TreeShapeGenerator;

$root = dirname(__DIR__);
require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
require_once \VanillaTrees\ClassLoader::file('TreeShapeGenerator');
$generator = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$method = new ReflectionMethod(CoherentShapeGenerator::class, 'growMegaSpruceCrown');
for($seed = 0; $seed < 1024; ++$seed){
    foreach([0, 1] as $baseY){
        $shape = $generator->generate('spruce', 2, $seed, $baseY);
        if($shape !== $generator->generate('spruce', 2, $seed, $baseY)){ throw new RuntimeException('Non-deterministic shape'); }
        $cells = $wood = $leaves = []; $height = 0;
        foreach($shape as $cell){
            [$x, $y, $z, $kind] = $cell; $key = "$x:$y:$z";
            if(isset($cells[$key])){ throw new RuntimeException("Duplicate block $key"); }
            $cells[$key] = $cell;
            if($kind === 'l'){ $height = max($height, $y + 1); }
        }
        $tips = array_values(array_filter($cells, static fn(array $c) => $c[3] === 'l' && $c[1] === $height - 1));
        if(count($tips) !== 1){ throw new RuntimeException("Invalid trunk at seed $seed"); }
        [$tx, , $tz] = $tips[0];
        foreach($cells as [$x, $y, $z, $kind, $axis]){
            if($tx === 1){ $x = 1 - $x; } if($tz === 1){ $z = 1 - $z; }
            $key = "$x:$y:$z";
            if($kind === 'l'){ $wood[$key] = [$x, $y, $z, $kind, $axis]; }
            elseif($kind === 'f'){ $leaves[$key] = true; }
        }
        $matches = 0;
        foreach(SpruceCrownProfiles::MEGA as $group){
            $candidate = $wood;
            $method->invokeArgs(null, [&$candidate, $height, $group[($height + $baseY) & 1]]);
            $predicted = array_filter($candidate, static fn(array $c) => $c[3] === 'f');
            if(!array_diff_key($predicted, $leaves) && !array_diff_key($leaves, $predicted)){ ++$matches; }
        }
        if($matches < 1){ throw new RuntimeException("Wrong crown phase at seed $seed, Y=$baseY, height=$height"); }
    }
}
if($argc === 1){ echo "Mega-spruce checks passed for 1024 seeds\n"; exit; }
if($argc !== 3 && $argc !== 4){ throw new InvalidArgumentException('Provide BDS gzip, report and optional base Y'); }
$baseY = $argc === 4 ? (int) $argv[3] : 100;
$stream = gzopen($argv[1], 'rb');
if($stream === false){ throw new RuntimeException('Cannot open BDS archive'); }
$modes = [];
while(($line = gzgets($stream)) !== false){
    $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR)['data'];
    if($event['variant'] !== ['spruce', 2]){ continue; }
    $wood = $leaves = []; $height = 0;
    foreach(explode('.', $event['shape']) as $token){
        if($token === ''){ continue; }
        $n = intval(substr($token, 0, -2), 36);
        $x = $n % 37 - 18; $z = intdiv($n, 37) % 37 - 18; $y = intdiv($n, 1369) - 8;
        $key = "$x:$y:$z";
        if($token[-2] === 'l'){ $wood[$key] = [$x, $y, $z, 'l', 'y']; $height = max($height, $y + 1); }
        elseif($token[-2] === 'f'){ $leaves[$key] = true; }
    }
    $matches = 0; $phaseMatches = 0;
    foreach(SpruceCrownProfiles::MEGA as $profiles) foreach($profiles as $phase => $profile){
        $cells = $wood;
        $method->invokeArgs(null, [&$cells, $height, $profile]);
        $predicted = array_filter($cells, static fn(array $cell) => $cell[3] === 'f');
        if(array_diff_key($predicted, $leaves) === [] && array_diff_key($leaves, $predicted) === []){
            ++$matches;
            if($phase === (($height + $baseY) & 1)){ ++$phaseMatches; }
        }
    }
    $mode = $event['mode'];
    $modes[$mode] ??= ['trees'=>0, 'unique_exact_profiles'=>0, 'ambiguous_profiles'=>0, 'correct_phase'=>0];
    ++$modes[$mode]['trees'];
    if($matches === 1){ ++$modes[$mode]['unique_exact_profiles']; }
    if($matches > 1){ ++$modes[$mode]['ambiguous_profiles']; }
    if($phaseMatches > 0){ ++$modes[$mode]['correct_phase']; }
}
gzclose($stream);
if(!$modes){ throw new RuntimeException('No mega-spruce samples'); }
$report = ['method'=>'Conditional profile and absolute-Y phase check using BDS wood. This does not measure independent generation.',
    'base_y'=>$baseY,
    'modes'=>$modes];
file_put_contents($argv[2], json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
echo "Wrote {$argv[2]}\n";
