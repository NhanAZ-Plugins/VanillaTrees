<?php

declare(strict_types=1);

if($argc !== 4){
    fwrite(STDERR, "Usage: php compare-all.php <BDS server.log> <Helix samples.jsonl.gz> <output directory>\n");
    exit(2);
}
[, $log, $samples, $output] = $argv;
$native = [];
$inRun = false;
$complete = false;
$failure = null;
$file = fopen($log, 'rb');
while(($line = fgets($file)) !== false){
    if(!preg_match('/TREESVERIFY (BEGIN|TREE|ERROR|TIMEOUT|DONE) (.*)/', $line, $match)){ continue; }
    $data = json_decode($match[2], true, 512, JSON_THROW_ON_ERROR);
    if($match[1] === 'BEGIN' && ($data['version'] ?? null) === 2){
        $native = []; $inRun = true; $complete = false; $failure = null;
    }elseif($inRun && $match[1] === 'TREE'){
        $native[] = $data;
    }elseif($inRun && in_array($match[1], ['ERROR', 'TIMEOUT'], true)){
        $failure = $line; $inRun = false;
    }elseif($inRun && $match[1] === 'DONE'){
        $inRun = false; $complete = true;
    }
}
fclose($file);
if($failure !== null){ throw new RuntimeException("BDS run failed: $failure"); }
if(!$complete || !$native){ throw new RuntimeException('A complete version 2 BDS run is required'); }

function keyFor(array $variant) : string{ return implode('/', $variant); }
function transforms(array $shape, int $width) : array{
    $result = [];
    for($mirror = 0; $mirror < 2; ++$mirror){
        for($turn = 0; $turn < 4; ++$turn){
            $set = [];
            foreach($shape as [$x, $y, $z, $kind]){
                if($mirror){ $x = $width - 1 - $x; }
                for($i = 0; $i < $turn; ++$i){ [$x, $z] = [$width - 1 - $z, $x]; }
                $set["$x,$y,$z,$kind"] = true;
            }
            $result[] = $set;
        }
    }
    return $result;
}
function plain(array $shape) : array{
    $set = [];
    foreach($shape as [$x, $y, $z, $kind]){ $set["$x,$y,$z,$kind"] = true; }
    return $set;
}
function counts(array $shape) : array{
    $counts = ['log'=>0, 'leaf'=>0, 'root'=>0];
    foreach($shape as [$_x, $_y, $_z, $kind]){ ++$counts[$kind]; }
    return $counts;
}
$helix = [];
$helixStats = [];
$file = gzopen($samples, 'rb');
while(($line = gzgets($file)) !== false){
    $sample = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $key = keyFor($sample['variant']);
    $shape = plain($sample['shape']);
    $logs = array_filter($shape, static fn($key) => str_ends_with($key, ',log'), ARRAY_FILTER_USE_KEY);
    $helix[$key][] = ['shape'=>$shape, 'logs'=>$logs, 'feature'=>$sample['feature']];
    $counts = counts($sample['shape']);
    $helixStats[$key] ??= ['samples'=>0, 'log'=>0, 'leaf'=>0, 'root'=>0];
    ++$helixStats[$key]['samples'];
    foreach($counts as $kind => $count){ $helixStats[$key][$kind] += $count; }
}
gzclose($file);
if(!is_dir($output)){ mkdir($output, 0755, true); }
$archive = gzopen("$output/trees-bds.jsonl.gz", 'wb9');
$summary = [];
foreach($native as $tree){
    gzwrite($archive, json_encode($tree, JSON_THROW_ON_ERROR) . "\n");
    $key = keyFor($tree['variant']);
    $group = "$key/" . $tree['mode'];
    $candidates = $helix[$key] ?? throw new RuntimeException("Missing Helix samples for $key");
    $forms = transforms($tree['shape'], (int) $tree['variant'][1]);
    $best = $bestLog = 0.0;
    $featureScores = [];
    foreach($forms as $form){
        $formLogs = array_filter($form, static fn($key) => str_ends_with($key, ',log'), ARRAY_FILTER_USE_KEY);
        foreach($candidates as $candidate){
            $intersection = count(array_intersect_key($form, $candidate['shape']));
            $union = count($form) + count($candidate['shape']) - $intersection;
            if($union > 0){
                $score = $intersection / $union;
                $best = max($best, $score);
                $featureScores[$candidate['feature']] = max($featureScores[$candidate['feature']] ?? 0, $score);
            }
            $logIntersection = count(array_intersect_key($formLogs, $candidate['logs']));
            $logUnion = count($formLogs) + count($candidate['logs']) - $logIntersection;
            if($logUnion > 0){ $bestLog = max($bestLog, $logIntersection / $logUnion); }
        }
    }
    $counts = counts($tree['shape']);
    $summary[$group] ??= ['samples'=>0, 'exact'=>0, 'exactLogs'=>0, 'overlapSum'=>0.0,
        'logOverlapSum'=>0.0, 'logs'=>0, 'leaves'=>0, 'roots'=>0, 'nearestFeatures'=>[], 'variantKey'=>$key];
    ++$summary[$group]['samples'];
    if($best == 1.0){ ++$summary[$group]['exact']; }
    if($bestLog == 1.0){ ++$summary[$group]['exactLogs']; }
    $summary[$group]['overlapSum'] += $best;
    $summary[$group]['logOverlapSum'] += $bestLog;
    $winners = array_keys(array_filter($featureScores, static fn($score) => $score == $best));
    $winner = count($winners) === 1 ? $winners[0] : 'ambiguous';
    $summary[$group]['nearestFeatures'][$winner] = ($summary[$group]['nearestFeatures'][$winner] ?? 0) + 1;
    $summary[$group]['logs'] += $counts['log'];
    $summary[$group]['leaves'] += $counts['leaf'];
    $summary[$group]['roots'] += $counts['root'];
}
gzclose($archive);
foreach($summary as &$row){
    $n = $row['samples'];
    $row['meanNearestJaccard'] = round($row['overlapSum'] / $n, 4);
    $row['meanNearestLogJaccard'] = round($row['logOverlapSum'] / $n, 4);
    $row['meanLogs'] = round($row['logs'] / $n, 2);
    $row['meanLeaves'] = round($row['leaves'] / $n, 2);
    $row['meanRoots'] = round($row['roots'] / $n, 2);
    $h = $helixStats[$row['variantKey']];
    $row['helixSamples'] = $h['samples'];
    $row['helixMeanLogs'] = round($h['log'] / $h['samples'], 2);
    $row['helixMeanLeaves'] = round($h['leaf'] / $h['samples'], 2);
    $row['helixMeanRoots'] = round($h['root'] / $h['samples'], 2);
    unset($row['overlapSum'], $row['logOverlapSum'], $row['logs'], $row['leaves'], $row['roots'], $row['variantKey']);
}
unset($row);
ksort($summary);
file_put_contents("$output/trees-comparison.json", json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
