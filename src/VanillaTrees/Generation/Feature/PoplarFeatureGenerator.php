<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Poplar trunk, side branches, shelf mushrooms and irregular canopy. */
final class PoplarFeatureGenerator{
    private const DIRECTIONS = [[0,-1],[0,1],[-1,0],[1,0]];
    private const FACES = ['north','south','west','east'];

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function shelf(array &$cells, int $x, int $y, int $z, FeatureRandom $r) : void{
        if($r->between(0,3) !== 0){ return; }
        $face = $r->between(0,3); [$dx,$dz] = self::DIRECTIONS[$face];
        $tx = $x+$dx; $tz = $z+$dz;
        if(isset($cells["$tx:$y:$tz"])){ return; }
        foreach([[0,0,-1],[1,0,0],[0,0,1],[-1,0,0],[$dx,1,$dz],[$dx,-1,$dz],
            [$dx,0,$dz-1],[$dx,0,$dz+1],[$dx-1,0,$dz],[$dx+1,0,$dz]] as [$a,$b,$c]){
            if(($cells[($x+$a).':'.($y+$b).':'.($z+$c)][3] ?? null) === 'S'){ return; }
        }
        $growth = $r->between(0,1);
        $cells["$tx:$y:$tz"] = [$tx,$y,$tz,'S',self::FACES[$face].":$growth"];
    }

    private static function skew(int $x, int $z, bool $flip, bool $top) : int{
        $long = $flip ? (($x > 0 && $z > 0) || ($x < 0 && $z < 0)) :
            (($x > 0 && $z < 0) || ($x < 0 && $z > 0));
        return $long ? 1 : ($top ? -1 : 0);
    }

    /**
     * @param array<string,array{int,int,int,string,string}> $cells
     */
    private static function layer(array &$cells, FeatureRandom $r, int $y, int $height, int $radius,
        int $offset, bool $flip, string $color) : void{
        $top = $offset === $height-1 || $offset === $height-2;
        $y += $offset;
        for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
            if($top && (abs($x) === $radius || abs($z) === $radius)){ continue; }
            $limit = $radius + self::skew($x,$z,$flip,$top) - 1;
            if($r->unit() > 0.15){ ++$limit; }
            if(abs($x)+abs($z) > $limit){ continue; }
            $key = "$x:$y:$z";
            if(!isset($cells[$key]) || $cells[$key][3] === 'S'){ $cells[$key] = [$x,$y,$z,$color,'_']; }
        }
    }

    /**
     * Color is c, o or y for red, orange or yellow.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $offset = 0, string $color = 'c') : array{
        return self::generateWithRandom(new FeatureRandom($seed,$offset),$color);
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r, string $color = 'c') : array{
        if(!in_array($color,['c','o','y'],true)){ throw new \InvalidArgumentException('Invalid poplar color'); }
        $height = $r->between(7,10);
        return self::generateWithHeight($r,$height,$color);
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithHeight(FeatureRandom $r, int $height, string $color) : array{
        if($height < 7 || $height > 10 || !in_array($color,['c','o','y'],true)){
            throw new \InvalidArgumentException('Invalid poplar feature');
        }
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            $cells["0:$y:0"] = [0,$y,0,'l','y'];
            self::shelf($cells,0,$y,0,$r);
        }
        $dirs = [[0,-1],[1,0],[0,1],[-1,0]];
        if(($r->next() & 1) === 0){ [$dirs[0],$dirs[1]] = [$dirs[1],$dirs[0]]; }
        $i = $r->between(0,2);
        if($i !== 2){ [$dirs[2],$dirs[$i]] = [$dirs[$i],$dirs[2]]; }
        $i = $r->between(0,3);
        if($i !== 3){ [$dirs[3],$dirs[$i]] = [$dirs[$i],$dirs[3]]; }
        $branches = $r->between(1,4); $trunk = $height-4; $by = $trunk-1;
        for($i = 0; $i < $branches; ++$i){
            [$dx,$dz] = $dirs[$i]; $axis = $dx !== 0 ? 'x' : 'z'; $key = "$dx:$by:$dz";
            if(!isset($cells[$key]) || $cells[$key][3] === 'S'){ $cells[$key] = [$dx,$by,$dz,'l',$axis]; }
        }
        $pick = $r->between(0,11);
        $radius = $pick < 5 ? 4 : ($pick < 10 ? 5 : ($pick === 10 ? 6 : 7));
        $canopyHeight = $r->between(5,6); $flip = (($r->next() >> 27) & 1) !== 0;
        foreach([[$radius-2,$canopyHeight-1],[$radius-1,$canopyHeight-2],[$radius-1,$canopyHeight-3]] as [$rad,$off]){
            self::layer($cells,$r,$trunk,$canopyHeight,$rad,$off,$flip,$color);
        }
        for($off = $canopyHeight-4; $off >= 1; --$off){
            self::layer($cells,$r,$trunk,$canopyHeight,$radius,$off,$flip,$color);
        }
        for($x = -$radius; $x <= $radius; ++$x) for($z = -$radius; $z <= $radius; ++$z){
            if(!(($x === 0 && $radius-abs($z) >= 4) || ($z === 0 && $radius-abs($x) >= 4)) ||
                abs($x)+abs($z) > $radius+self::skew($x,$z,$flip,false)-2){ continue; }
            $y = $trunk+$canopyHeight-4; $key = "$x:$y:$z";
            if(!isset($cells[$key]) || $cells[$key][3] !== 'l'){
                $cells[$key] = [$x,$y,$z,'l',$z === 0 ? 'x' : 'z'];
            }
        }
        self::layer($cells,$r,$trunk,$canopyHeight,$radius-1,0,$flip,$color);
        self::layer($cells,$r,$trunk,$canopyHeight,min($radius-2,2),-1,$flip,$color);
        return array_values($cells);
    }
}
