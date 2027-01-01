<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/** BDS-observed templates for features with decorations and fallen logs. */
final class FeatureShapeGenerator{
    private array $templates = [];
    private array $superBirchHeights = [];

    public function __construct(string ...$models){
        foreach($models as $compressed){
            $json = gzdecode($compressed);
            if($json === false){ throw new RuntimeException('Invalid feature model compression'); }
            $model = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if(($model['schema'] ?? null) !== 1){ throw new RuntimeException('Unsupported feature model'); }
            $this->templates += $model['templates'];
            $this->superBirchHeights += $model['superBirchHeights'] ?? [];
        }
    }

    /** Canopy layers and corner probabilities inferred from standing BDS features. */
    private function simpleStanding(string $key, Randomizer $random) : array{
        if($key === 'super_birch'){
            $total = array_sum($this->superBirchHeights);
            if($total === 0){ throw new RuntimeException('Missing super birch height distribution'); }
            $draw = $random->getInt(1, $total);
            $height = 1;
            foreach($this->superBirchHeights as $candidate => $count){
                $draw -= $count;
                if($draw <= 0){ $height = (int) $candidate; break; }
            }
            $layers = [[$height-3,2],[$height-2,2],[$height-1,1],[$height,1]];
        }else{
            $height = 1;
            $layers = [[0,2],[1,1],[2,0]];
        }
        $cells = [];
        for($y = 0; $y < $height; ++$y){ $cells["0:$y:0"] = [0,$y,0,'l','y']; }
        foreach($layers as [$y,$radius]){
            for($x = -$radius; $x <= $radius; ++$x){
                for($z = -$radius; $z <= $radius; ++$z){
                    $cell = "$x:$y:$z";
                    if(isset($cells[$cell])){ continue; }
                    if($radius === 0){
                        if($random->getInt(0, 1) === 0){ continue; }
                    }elseif(abs($x) === $radius && abs($z) === $radius){
                        if(($key === 'super_birch' && $y === $height) || $random->getInt(0, 1) === 0){ continue; }
                    }
                    $cells[$cell] = [$x,$y,$z,$key === 'jungle_bush' ? 'O' : 'f','_'];
                }
            }
        }
        return array_values($cells);
    }

    private static function vector(int $x, int $z, int $turn) : array{
        if(($turn & 4) !== 0){ $x = -$x; }
        for($i = 0; $i < ($turn & 3); ++$i){ [$x, $z] = [-$z, $x]; }
        return [$x, $z];
    }

    private static function vineBits(int $bits, int $turn) : int{
        $directions = [1 => [0,1], 2 => [-1,0], 4 => [0,-1], 8 => [1,0]];
        $result = 0;
        foreach($directions as $bit => [$x,$z]){
            if(($bits & $bit) === 0){ continue; }
            [$x,$z] = self::vector($x,$z,$turn);
            foreach($directions as $next => [$dx,$dz]){ if($x === $dx && $z === $dz){ $result |= $next; } }
        }
        return $result;
    }

    /** @return list<array{int,int,int,string,string}> */
    public function generate(string $key, int $seed) : array{
        $random = new Randomizer(new Mt19937($seed));
        if($key === 'super_birch' || $key === 'jungle_bush'){ return $this->simpleStanding($key, $random); }
        $pool = $this->templates[$key] ?? throw new RuntimeException("Unknown feature $key");
        if(!$pool){ throw new RuntimeException("Empty feature $key"); }
        $shape = $pool[$random->getInt(0, count($pool) - 1)];
        $turn = $random->getInt(0, 7);
        $width = $key === 'dark_oak_vines' ? 2 : 1;
        $out = [];
        foreach($shape as [$x,$y,$z,$kind,$axis]){
            // Rotate about the centre of the original sapling footprint.
            if(($turn & 4) !== 0){ $x = $width - 1 - $x; }
            for($i = 0; $i < ($turn & 3); ++$i){ [$x,$z] = [$width - 1 - $z,$x]; }
            if($kind === 'l' && ($turn & 1) !== 0 && $axis !== 'y'){ $axis = $axis === 'x' ? 'z' : 'x'; }
            if($kind === 'v'){ $axis = (string) self::vineBits((int) $axis, $turn); }
            if($kind === 'S'){
                $faces = ['south'=>[0,1], 'west'=>[-1,0], 'north'=>[0,-1], 'east'=>[1,0]];
                [$face,$growth] = array_pad(explode(':', $axis, 2), 2, '0');
                [$dx,$dz] = $faces[$face] ?? $faces['south'];
                [$dx,$dz] = self::vector($dx,$dz,$turn);
                foreach($faces as $name => [$fx,$fz]){ if($dx === $fx && $dz === $fz){ $axis = "$name:$growth"; break; } }
            }
            $out[] = [$x,$y,$z,$kind,$axis];
        }
        return $out;
    }
}
