<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Cherry feature driven by one explicit random stream. The seed is a feature seed. */
final class CherryFeatureGenerator{
    private const DIRECTIONS = [[0,1],[-1,0],[0,-1],[1,0]];

    /**
     * @return list<array{int,int,int,string,string}>
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $skip = 0) : array{
        return self::generateWithRandom(new FeatureRandom($seed, $skip));
    }

    /**
     * Advance the supplied feature stream through one cherry tree.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r) : array{
        $height = 7 + $r->between(0, 1);
        return self::generateWithHeight($r, $height);
    }

    /**
     * Continue after the height draw, once the placement check has passed.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height) : array{
        if($height !== 7 && $height !== 8){ throw new \InvalidArgumentException('Invalid cherry height'); }
        $form = intdiv($r->between(0, 29), 10);
        $first = $height - 1 + $r->between(-4, -3);
        $second = $height - 5;
        if($first <= $second){ ++$second; }
        $direction = $r->between(0, 3);
        [$dx,$dz] = self::DIRECTIONS[$direction];
        $length = $form === 2 ? $height : (($form === 1 ? max($first, $second) : $first) + 1);
        $cells = $tops = [];
        for($y = 0; $y < $length; ++$y){ self::log($cells, 0, $y, 0, 'y'); }
        if($form === 2){ $tops[] = [0, $length, 0]; }
        $tops[] = self::branch($cells, $r, $height, $first, $first < $length - 1, $dx, $dz);
        if($form !== 0){
            $tops[] = self::branch($cells, $r, $height, $second, $second < $length - 1, -$dx, -$dz);
        }
        foreach($tops as [$x,$y,$z]){ self::crown($cells, $r, $x, $y, $z); }
        return array_values($cells);
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function log(array &$cells, int $x, int $y, int $z, string $axis) : void{
        $key = "$x:$y:$z";
        if(!isset($cells[$key])){ $cells[$key] = [$x,$y,$z,'l',$axis]; }
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     * @return array{int,int,int}
     */
    private static function branch(array &$cells, FeatureRandom $r, int $height, int $start,
        bool $extends, int $dx, int $dz) : array{
        $end = $height - 1 + $r->between(-1, 0);
        $extends = $extends || $end < $start;
        $reach = $r->between(2, 4) + (int) $extends;
        $axis = $dx === 0 ? 'z' : 'x';
        $x = $dx; $z = $dz; $y = $start;
        if($extends){ self::log($cells, $x, $y, $z, $axis); $x += $dx; $z += $dz; }
        self::log($cells, $x, $y, $z, $axis);
        $targetX = $reach * $dx; $targetZ = $reach * $dz;
        $vertical = $end > $y ? 1 : -1;
        while($x !== $targetX || $y !== $end || $z !== $targetZ){
            $distance = abs($targetX-$x) + abs($end-$y) + abs($targetZ-$z);
            $fraction = FeatureRandom::float32(abs($end-$y) / $distance);
            if($fraction <= $r->unit()){ $x += $dx; $z += $dz; $a = $axis; }
            else{ $y += $vertical; $a = 'y'; }
            self::log($cells, $x, $y, $z, $a);
        }
        return [$targetX, $end + 1, $targetZ];
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function leaf(array &$cells, int $x, int $y, int $z) : bool{
        $key = "$x:$y:$z";
        if(isset($cells[$key])){ return false; }
        $cells[$key] = [$x,$y,$z,'f','_'];
        return true;
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function row(array &$cells, FeatureRandom $r, int $x, int $y, int $z, int $dy, int $radius) : void{
        for($dx = -$radius; $dx <= $radius; ++$dx) for($dz = -$radius; $dz <= $radius; ++$dz){
            $ax = abs($dx); $az = abs($dz);
            if($dy === -1 && ($ax === $radius || $az === $radius) && $r->percent(25)){ continue; }
            $corner = $ax === $radius && $az === $radius;
            if($radius < 3 ? ($corner && $r->percent(50)) :
                ($corner || ($ax + $az > 2 * $radius - 2 && $r->percent(50)))){ continue; }
            self::leaf($cells, $x+$dx, $y+$dy, $z+$dz);
        }
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function hanging(array &$cells, FeatureRandom $r, int $x, int $y, int $z, int $dy, int $radius) : void{
        self::row($cells, $r, $x, $y, $z, $dy, $radius);
        foreach(self::DIRECTIONS as $i => [$dx,$dz]){
            [$px,$pz] = self::DIRECTIONS[($i + 3) % 4];
            for($k = -$radius; $k < $radius; ++$k){
                $bx = $x + $radius*$px + $k*$dx; $bz = $z + $radius*$pz + $k*$dz;
                if(($cells["$bx:" . ($y+$dy) . ":$bz"][3] ?? null) !== 'f' || !$r->percent(16.6666)){ continue; }
                if(!self::leaf($cells, $bx, $y+$dy-1, $bz)){ continue; }
                if($r->percent(33.3333)){ self::leaf($cells, $bx, $y+$dy-2, $bz); }
            }
        }
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function crown(array &$cells, FeatureRandom $r, int $x, int $y, int $z) : void{
        self::row($cells, $r, $x, $y, $z, 2, 1);
        self::row($cells, $r, $x, $y, $z, 1, 2);
        self::row($cells, $r, $x, $y, $z, 0, 3);
        self::hanging($cells, $r, $x, $y, $z, -1, 3);
        self::hanging($cells, $r, $x, $y, $z, -2, 2);
    }
}
