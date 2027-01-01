<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Incremental search through face-connected leaves. Each step performs at most one probe. */
final class LeafSupportSearch{
    private const SIDES = [[0,-1,0],[0,1,0],[0,0,-1],[0,0,1],[-1,0,0],[1,0,0]];

    /** @var list<array{int,int,int}> */
    private array $queue = [];
    /** @var array<string,true> */
    private array $seen = [];
    /** @var list<array{int,int,int}> */
    private array $leaves = [];
    /** @var array{int,int}|null */
    private ?array $missingChunk = null;
    private int $cursor = 0;
    private string $status = 'running';

    public function __construct(int $x, int $y, int $z, private int $limit = 32768){
        $this->add($x,$y,$z);
    }

    public static function key(int $x, int $y, int $z) : string{ return "$x:$y:$z"; }

    private function add(int $x, int $y, int $z) : void{
        $key = self::key($x,$y,$z);
        if(isset($this->seen[$key])){ return; }
        if(count($this->seen) >= $this->limit){ $this->status = 'limit'; return; }
        $this->seen[$key] = true;
        $this->queue[] = [$x,$y,$z];
    }

    /** @param \Closure(int,int,int):string $probe */
    public function step(\Closure $probe) : string{
        if($this->status !== 'running'){ return $this->status; }
        if(!isset($this->queue[$this->cursor])){
            return $this->status = $this->missingChunk === null ? 'unsupported' : 'unloaded';
        }
        [$x,$y,$z] = $this->queue[$this->cursor++];
        $kind = $probe($x,$y,$z);
        if($kind === 'wood'){ return $this->status = 'supported'; }
        if($kind === 'unloaded'){ $this->missingChunk ??= [$x >> 4,$z >> 4]; }
        if($kind === 'leaf'){
            $this->leaves[] = [$x,$y,$z];
            foreach(self::SIDES as [$dx,$dy,$dz]){ $this->add($x+$dx,$y+$dy,$z+$dz); }
        }
        return $this->status;
    }

    public function contains(int $x, int $y, int $z) : bool{ return isset($this->seen[self::key($x,$y,$z)]); }
    /** @return list<array{int,int,int}> */
    public function leaves() : array{ return $this->leaves; }
    /** @return array{int,int}|null */
    public function missingChunk() : ?array{ return $this->missingChunk; }
}
