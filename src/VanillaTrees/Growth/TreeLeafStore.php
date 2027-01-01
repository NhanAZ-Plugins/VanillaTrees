<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Leaves;
use pocketmine\block\Wood;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use RuntimeException;
use SQLite3;
use SQLite3Stmt;

/** Persists the blocks belonging to trees placed by this plugin. */
final class TreeLeafStore{
    private SQLite3 $db;

    public function __construct(string $path){
        $this->db = new SQLite3($path);
        $this->db->enableExceptions(true);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->db->exec('CREATE TABLE IF NOT EXISTS trees (
            id INTEGER PRIMARY KEY AUTOINCREMENT, world TEXT NOT NULL, pending INTEGER NOT NULL DEFAULT 0
        )');
        $this->db->exec('CREATE TABLE IF NOT EXISTS leaves (
            world TEXT NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, z INTEGER NOT NULL,
            tree_id INTEGER NOT NULL REFERENCES trees(id) ON DELETE CASCADE, kind TEXT NOT NULL,
            PRIMARY KEY(world,x,y,z)
        )');
        $this->db->exec('CREATE TABLE IF NOT EXISTS woods (
            world TEXT NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, z INTEGER NOT NULL,
            tree_id INTEGER NOT NULL REFERENCES trees(id) ON DELETE CASCADE,
            PRIMARY KEY(world,x,y,z)
        )');
        $this->db->exec('CREATE INDEX IF NOT EXISTS leaves_tree ON leaves(tree_id)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS woods_tree ON woods(tree_id)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS trees_pending ON trees(world,pending)');
    }

    /** @param array<string,int|string> $params */
    private function statement(string $sql, array $params = []) : SQLite3Stmt{
        $stmt = $this->db->prepare($sql);
        if($stmt === false){ throw new RuntimeException('Cannot prepare tree storage query'); }
        foreach($params as $key => $value){
            $stmt->bindValue(':' . $key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
        }
        return $stmt;
    }

    /** @param array<string,int|string> $params */
    private function run(string $sql, array $params = []) : void{
        $stmt = $this->statement($sql, $params);
        try{
            $result = $stmt->execute();
            if($result === false){ throw new RuntimeException('Cannot write tree storage'); }
            $result->finalize();
        }finally{ $stmt->close(); }
    }

    /**
     * @param array<string,int|string> $params
     * @return list<array<string,int|string>>
     */
    private function rows(string $sql, array $params = []) : array{
        $stmt = $this->statement($sql, $params);
        try{
            $result = $stmt->execute();
            if($result === false){ throw new RuntimeException('Cannot read tree storage'); }
            $rows = [];
            while(($raw = $result->fetchArray(SQLITE3_ASSOC)) !== false){
                $row = [];
                foreach($raw as $key=>$value){
                    if(!is_int($value) && !is_string($value)){
                        throw new RuntimeException('Invalid tree storage row');
                    }
                    $row[$key] = $value;
                }
                $rows[] = $row;
            }
            $result->finalize();
            return $rows;
        }finally{ $stmt->close(); }
    }

    /** Record the final blocks only after the placement succeeds. */
    public function record(World $world, BlockTransaction $transaction) : void{
        $leaves = $woods = [];
        foreach($transaction->getBlocks() as [$x,$y,$z,$block]){
            if(!$block instanceof Leaves && !$block instanceof Wood){ continue; }
            if(!$world->isInWorld($x,$y,$z) || !$world->isChunkLoaded($x >> 4,$z >> 4)){ continue; }
            $actual = $world->getBlockAt($x,$y,$z);
            if($block instanceof Leaves && $actual instanceof Leaves && !$actual->isNoDecay() &&
                $actual->getLeavesType() === $block->getLeavesType()){
                $leaves[] = [$x,$y,$z,$actual->getLeavesType()->name];
            }elseif($block instanceof Wood && $actual instanceof Wood){
                $woods[] = [$x,$y,$z];
            }
        }
        if(!$leaves || !$woods){ return; }
        $name = $world->getFolderName();
        $this->db->exec('BEGIN IMMEDIATE');
        try{
            $this->run('INSERT INTO trees(world) VALUES(:world)', ['world'=>$name]);
            $id = $this->db->lastInsertRowID();
            $leafStmt = $this->statement('INSERT OR IGNORE INTO leaves(world,x,y,z,tree_id,kind)
                VALUES(:world,:x,:y,:z,:id,:kind)');
            $woodStmt = $this->statement('INSERT OR IGNORE INTO woods(world,x,y,z,tree_id)
                VALUES(:world,:x,:y,:z,:id)');
            try{
                foreach($leaves as [$x,$y,$z,$kind]){
                    foreach(['world'=>$name,'x'=>$x,'y'=>$y,'z'=>$z,'id'=>$id,'kind'=>$kind] as $key=>$value){
                        $leafStmt->bindValue(':' . $key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
                    }
                    $result = $leafStmt->execute();
                    if($result === false){ throw new RuntimeException('Cannot store tree leaf'); }
                    $result->finalize();
                    $leafStmt->reset();
                }
                foreach($woods as [$x,$y,$z]){
                    foreach(['world'=>$name,'x'=>$x,'y'=>$y,'z'=>$z,'id'=>$id] as $key=>$value){
                        $woodStmt->bindValue(':' . $key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
                    }
                    $result = $woodStmt->execute();
                    if($result === false){ throw new RuntimeException('Cannot store tree wood'); }
                    $result->finalize();
                    $woodStmt->reset();
                }
            }finally{ $leafStmt->close(); $woodStmt->close(); }
            // Overlapping placements may have no unowned leaves.
            $this->run('DELETE FROM trees WHERE id=:id AND NOT EXISTS
                (SELECT 1 FROM leaves WHERE tree_id=:id)', ['id'=>$id]);
            $this->db->exec('COMMIT');
        }catch(\Throwable $e){
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /** @return list<array{int,int,int,string}> */
    public function leaves(int $id) : array{
        $out = [];
        foreach($this->rows('SELECT x,y,z,kind FROM leaves WHERE tree_id=:id', ['id'=>$id]) as $row){
            $out[] = [(int)$row['x'],(int)$row['y'],(int)$row['z'],(string)$row['kind']];
        }
        return $out;
    }

    /** @return list<array{int,int,int}> */
    public function woods(int $id) : array{
        $out = [];
        foreach($this->rows('SELECT x,y,z FROM woods WHERE tree_id=:id', ['id'=>$id]) as $row){
            $out[] = [(int)$row['x'],(int)$row['y'],(int)$row['z']];
        }
        return $out;
    }

    public function treeAt(string $world, int $x, int $y, int $z, string $kind) : ?int{
        $rows = $this->rows('SELECT tree_id FROM leaves WHERE world=:world AND x=:x AND y=:y AND z=:z AND kind=:kind',
            compact('world','x','y','z','kind'));
        return $rows ? (int)$rows[0]['tree_id'] : null;
    }

    /** @return list<int> */
    public function affected(string $world, int $x, int $y, int $z) : array{
        $ids = [];
        foreach([[0,0,0],[0,-1,0],[0,1,0],[0,0,-1],[0,0,1],[-1,0,0],[1,0,0]] as [$dx,$dy,$dz]){
            $params = ['world'=>$world,'x'=>$x+$dx,'y'=>$y+$dy,'z'=>$z+$dz];
            foreach($this->rows('SELECT tree_id FROM leaves WHERE world=:world AND x=:x AND y=:y AND z=:z
                UNION SELECT tree_id FROM woods WHERE world=:world AND x=:x AND y=:y AND z=:z', $params) as $row){
                $ids[(int)$row['tree_id']] = true;
            }
        }
        return array_keys($ids);
    }

    /** @return list<array{int,int,int,int}> */
    public function leafOwnersInBounds(string $world, int $minX, int $maxX, int $minZ, int $maxZ) : array{
        $out = [];
        foreach($this->rows('SELECT x,y,z,tree_id FROM leaves WHERE world=:world
            AND x BETWEEN :minX AND :maxX AND z BETWEEN :minZ AND :maxZ',
            compact('world','minX','maxX','minZ','maxZ')) as $row){
            $out[] = [(int)$row['x'],(int)$row['y'],(int)$row['z'],(int)$row['tree_id']];
        }
        return $out;
    }

    public function hasLeavesNear(string $world, int $x, int $z) : bool{
        return $this->rows('SELECT tree_id FROM leaves WHERE world=:world
            AND x BETWEEN :minX AND :maxX AND z BETWEEN :minZ AND :maxZ LIMIT 1',
            ['world'=>$world,'minX'=>$x-64,'maxX'=>$x+64,'minZ'=>$z-64,'maxZ'=>$z+64]) !== [];
    }

    public function pending(int $id, bool $pending) : void{
        $this->run('UPDATE trees SET pending=:pending WHERE id=:id', ['id'=>$id,'pending'=>(int)$pending]);
    }

    /** @return list<int> */
    public function pendingIn(string $world) : array{
        $ids = [];
        foreach($this->rows('SELECT id FROM trees WHERE world=:world AND pending=1', compact('world')) as $row){
            $ids[] = (int)$row['id'];
        }
        return $ids;
    }

    /** @return list<int> */
    public function pendingNear(string $world, int $chunkX, int $chunkZ) : array{
        $params = ['world'=>$world,'minX'=>$chunkX*16-1,'maxX'=>$chunkX*16+16,
            'minZ'=>$chunkZ*16-1,'maxZ'=>$chunkZ*16+16];
        $ids = [];
        foreach($this->rows('SELECT trees.id FROM trees JOIN (
                SELECT tree_id FROM leaves WHERE world=:world AND x BETWEEN :minX AND :maxX AND z BETWEEN :minZ AND :maxZ
                UNION SELECT tree_id FROM woods WHERE world=:world AND x BETWEEN :minX AND :maxX AND z BETWEEN :minZ AND :maxZ
            ) AS nearby ON nearby.tree_id=trees.id WHERE trees.world=:world AND trees.pending=1', $params) as $row){
            $ids[] = (int)$row['id'];
        }
        return $ids;
    }

    public function forget(string $world, int $x, int $y, int $z) : void{
        $params = compact('world','x','y','z');
        $rows = $this->rows('SELECT tree_id FROM leaves WHERE world=:world AND x=:x AND y=:y AND z=:z', $params);
        if(!$rows){ return; }
        $id = (int)$rows[0]['tree_id'];
        $this->run('DELETE FROM leaves WHERE world=:world AND x=:x AND y=:y AND z=:z', $params);
        $this->run('DELETE FROM trees WHERE id=:id AND NOT EXISTS
            (SELECT 1 FROM leaves WHERE leaves.tree_id=trees.id)', ['id'=>$id]);
    }

    public function close() : void{ $this->db->close(); }
}
