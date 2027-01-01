<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/Growth/LeafSupportSearch.php';
require_once __DIR__ . '/../src/VanillaTrees/Growth/TreeLeafStore.php';

use VanillaTrees\LeafSupportSearch;
use VanillaTrees\TreeLeafStore;

function checkLeafTest(bool $condition, string $message) : void{
    if(!$condition){ throw new RuntimeException($message); }
}

$line = static function(int $x, int $y, int $z) : string{
    if($y !== 0 || $z !== 0 || $x < 0 || $x > 12){ return 'other'; }
    return $x === 12 ? 'wood' : 'leaf';
};
checkLeafTest(LeafSupportSearch::search([[0,0,0]], $line) === true, 'Long leaf path must reach wood');
checkLeafTest(LeafSupportSearch::search([[0,0,0]], $line, 5) === null, 'Budget exhaustion must be unknown');
$unloaded = static fn(int $x, int $y, int $z) : string => $x === 1 && $y === 0 && $z === 0 ? 'unloaded' : ($x === 0 && $y === 0 && $z === 0 ? 'leaf' : 'other');
checkLeafTest(LeafSupportSearch::search([[0,0,0]], $unloaded) === null, 'Unloaded chunk must be unknown');
checkLeafTest(LeafSupportSearch::search([[0,0,0]], static fn(int $x,int $y,int $z) : string => $x === 0 && $y === 0 && $z === 0 ? 'leaf' : 'other') === false, 'Detached canopy must be unsupported');
checkLeafTest(LeafSupportSearch::search([[0,0,0],[11,0,0]], $line) === true, 'All owned leaves are search sources');

$path = tempnam(sys_get_temp_dir(), 'vt-leaf-test-');
if($path === false){ throw new RuntimeException('Cannot create temporary database'); }
try{
    $store = new TreeLeafStore($path);
    $fixture = new SQLite3($path);
    $fixture->enableExceptions(true);
    $fixture->exec("INSERT INTO trees(id,world,pending) VALUES(1,'world',1),(2,'other',0)");
    $fixture->exec("INSERT INTO leaves(world,x,y,z,tree_id,kind) VALUES('world',0,10,0,1,'OAK'),('world',1,10,0,1,'OAK'),('other',0,10,0,2,'OAK')");
    $fixture->exec("INSERT INTO woods(world,x,y,z,tree_id) VALUES('world',0,9,0,1)");
    $fixture->close();
    checkLeafTest($store->treeAt('world',0,10,0,'OAK') === 1, 'Owned leaf lookup');
    checkLeafTest($store->treeAt('world',0,10,0,'BIRCH') === null, 'Leaf kind must match');
    checkLeafTest($store->affected('world',0,9,0) === [1], 'Wood change finds tree');
    checkLeafTest($store->pendingNear('world',0,0) === [1], 'Pending tree found by chunk');
    $store->close();
    $store = new TreeLeafStore($path);
    checkLeafTest($store->woods(1) === [[0,9,0]], 'Wood persisted across restart');
    $store->forget('world',0,10,0);
    checkLeafTest($store->treeAt('world',1,10,0,'OAK') === 1, 'Other leaf retained');
    $store->forget('world',1,10,0);
    checkLeafTest($store->woods(1) === [], 'Tree deletion cascades to wood');
    checkLeafTest($store->treeAt('other',0,10,0,'OAK') === 2, 'Worlds remain isolated');
    $store->close();
}finally{
    foreach([$path, $path . '-wal', $path . '-shm'] as $file){ if(is_file($file)){ unlink($file); } }
}
echo "Leaf support checks passed\n";
