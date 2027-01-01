<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/Growth/LeafSupportSearch.php';

use VanillaTrees\LeafSupportSearch;

function checkLeafTest(bool $condition, string $message) : void{
    if(!$condition){ throw new RuntimeException($message); }
}

/** @param \Closure(int,int,int):string $probe */
function runLeafSearch(LeafSupportSearch $search, \Closure $probe) : string{
    for($i=0; $i<100000; ++$i){
        $calls = 0;
        $status = $search->step(static function(int $x,int $y,int $z) use ($probe,&$calls) : string{
            ++$calls;
            return $probe($x,$y,$z);
        });
        checkLeafTest($calls <= 1, 'Each step performs at most one probe');
        if($status !== 'running'){ return $status; }
    }
    throw new RuntimeException('Search did not terminate');
}

$line = static function(int $x,int $y,int $z) : string{
    if($y !== 0 || $z !== 0 || $x < 0 || $x > 12){ return 'other'; }
    return $x === 12 ? 'wood' : 'leaf';
};
checkLeafTest(runLeafSearch(new LeafSupportSearch(0,0,0),$line) === 'supported', 'Long connected canopy');
checkLeafTest(runLeafSearch(new LeafSupportSearch(0,0,0,5),$line) === 'limit', 'Bounded search');
$unloaded = static fn(int $x,int $y,int $z) : string =>
    $x === 1 && $y === 0 && $z === 0 ? 'unloaded' : ($x === 0 && $y === 0 && $z === 0 ? 'leaf' : 'other');
$search = new LeafSupportSearch(0,0,0);
checkLeafTest(runLeafSearch($search,$unloaded) === 'unloaded', 'Unloaded chunks are unknown');
checkLeafTest($search->missingChunk() === [0,0], 'Missing chunk is identified');
$isolated = static fn(int $x,int $y,int $z) : string => $x === 0 && $y === 0 && $z === 0 ? 'leaf' : 'other';
checkLeafTest(runLeafSearch(new LeafSupportSearch(0,0,0),$isolated) === 'unsupported', 'Isolated leaf');
$diagonal = static fn(int $x,int $y,int $z) : string =>
    $x === 1 && $y === 1 && $z === 0 ? 'wood' : $isolated($x,$y,$z);
checkLeafTest(runLeafSearch(new LeafSupportSearch(0,0,0),$diagonal) === 'unsupported', 'Diagonal wood is not connected');
$search = new LeafSupportSearch(0,0,0);
checkLeafTest(runLeafSearch($search,$line) === 'supported' && count($search->leaves()) > 0, 'Visited leaves are retained');
echo "Leaf support checks passed\n";
