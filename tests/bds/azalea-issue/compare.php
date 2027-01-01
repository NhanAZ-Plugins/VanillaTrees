<?php

declare(strict_types=1);

// Compare the attached samples, or export them from the full test archives.
if($argc === 4 && $argv[1] === '--export'){
    foreach([[$argv[2], 'helix.jsonl', 'helix'], [$argv[3], 'bds.jsonl', 'bds']] as [$input, $output, $kind]){
        $source = gzopen($input, 'rb') ?: throw new RuntimeException("Cannot open $input");
        $target = fopen(__DIR__ . "/$output", 'wb') ?: throw new RuntimeException("Cannot create $output");
        while(($line = gzgets($source)) !== false){
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if(($row['variant'][0] ?? '') === 'azalea'){
                fwrite($target, json_encode($row, JSON_THROW_ON_ERROR) . "\n");
            }
        }
        gzclose($source);
        fclose($target);
    }
    exit(0);
}
if($argc !== 1){
    fwrite(STDERR, "Usage: php compare.php [--export helix.jsonl.gz bds.jsonl.gz]\n");
    exit(2);
}

function samples(string $path) : array{
    $rows = [];
    $file = fopen(__DIR__ . "/$path", 'rb') ?: throw new RuntimeException("Cannot open $path");
    while(($line = fgets($file)) !== false){
        $rows[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
    fclose($file);
    return $rows;
}

function shapeSet(array $shape, bool $logsOnly = false) : array{
    $set = [];
    foreach($shape as [$x, $y, $z, $kind]){
        if(!$logsOnly || $kind === 'log'){ $set["$x,$y,$z,$kind"] = true; }
    }
    return $set;
}

function score(array $a, array $b) : float{
    $intersection = count(array_intersect_key($a, $b));
    $union = count($a) + count($b) - $intersection;
    return $union ? $intersection / $union : 0.0;
}

$helix = samples('helix.jsonl');
$bds = samples('bds.jsonl');
if(!$helix || !$bds){ throw new RuntimeException('Empty sample set'); }
$sum = $logSum = 0.0;
$exact = $exactLogs = 0;
foreach($bds as $tree){
    $best = $bestLog = 0.0;
    for($mirror = 0; $mirror < 2; ++$mirror){
        for($turn = 0; $turn < 4; ++$turn){
            $form = [];
            foreach($tree['shape'] as [$x, $y, $z, $kind]){
                if($mirror){ $x = -$x; }
                for($i = 0; $i < $turn; ++$i){ [$x, $z] = [-$z, $x]; }
                $form[] = [$x, $y, $z, $kind];
            }
            $all = shapeSet($form);
            $logs = shapeSet($form, true);
            foreach($helix as $candidate){
                $best = max($best, score($all, shapeSet($candidate['shape'])));
                $bestLog = max($bestLog, score($logs, shapeSet($candidate['shape'], true)));
            }
        }
    }
    $sum += $best;
    $logSum += $bestLog;
    if($best === 1.0){ ++$exact; }
    if($bestLog === 1.0){ ++$exactLogs; }
    printf("BDS sample %d: nearest %.4f, logs %.4f\n", array_search($tree, $bds, true) + 1, $best, $bestLog);
}
printf("BDS %d, Helix %d, mean %.4f, log mean %.4f, exact %d, exact logs %d\n",
    count($bds), count($helix), $sum / count($bds), $logSum / count($bds), $exact, $exactLogs);
