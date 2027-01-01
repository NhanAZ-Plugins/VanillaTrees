<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Searches through face-adjacent leaves without imposing the server's five-step limit. */
final class LeafSupportSearch{
    private const SIDES = [[0,-1,0],[0,1,0],[0,0,-1],[0,0,1],[-1,0,0],[1,0,0]];

    /**
     * The probe returns wood, leaf, other or unloaded. An incomplete search returns null.
     * @param list<array{int,int,int}> $leaves
     * @param \Closure(int,int,int):string $probe
     */
    public static function search(array $leaves, \Closure $probe, int $limit = 32768) : ?bool{
        $queue = [];
        $seen = [];
        $unknown = false;
        foreach($leaves as [$x,$y,$z]){
            $key = "$x:$y:$z";
            if(isset($seen[$key])){ continue; }
            if(count($seen) >= $limit){ return null; }
            $seen[$key] = true;
            $kind = $probe($x,$y,$z);
            if($kind === 'wood'){ return true; }
            if($kind === 'unloaded'){ $unknown = true; }
            if($kind === 'leaf'){ $queue[] = [$x,$y,$z]; }
        }
        for($i = 0; $i < count($queue); ++$i){
            [$x,$y,$z] = $queue[$i];
            foreach(self::SIDES as [$dx,$dy,$dz]){
                $nx = $x+$dx; $ny = $y+$dy; $nz = $z+$dz;
                $key = "$nx:$ny:$nz";
                if(isset($seen[$key])){ continue; }
                if(count($seen) >= $limit){ return null; }
                $seen[$key] = true;
                $kind = $probe($nx,$ny,$nz);
                if($kind === 'wood'){ return true; }
                if($kind === 'unloaded'){ $unknown = true; }
                if($kind === 'leaf'){ $queue[] = [$nx,$ny,$nz]; }
            }
        }
        return $unknown ? null : false;
    }
}
