<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Fancy oak on open ground, with an optional terrain test for branch paths. */
final class FancyOakFeatureGenerator{
    private static ?string $sines = null;

    private static function f(float $n) : float{ return FeatureRandom::float32($n); }

    private static function sine(int $index) : float{
        self::$sines ??= file_get_contents(__DIR__ . '/../../../../resources/tables/helix-sine-table.bin') ?: throw new \RuntimeException('Missing sine table');
        return FeatureRandom::readFloat(self::$sines, ($index & 65535)*4);
    }

    private static function line(int $x, int $y, int $z, int $ex, int $ey, int $ez, callable $through) : bool{
        $steps = max(abs($ex-$x),abs($ey-$y),abs($ez-$z));
        if($steps === 0){ return true; }
        $dx = self::f(($ex-$x)/$steps); $dy = self::f(($ey-$y)/$steps); $dz = self::f(($ez-$z)/$steps);
        for($i = 0; $i <= $steps; ++$i){
            if(!$through($x+(int) self::f(self::f($i*$dx)+0.5),
                $y+(int) self::f(self::f($i*$dy)+0.5), $z+(int) self::f(self::f($i*$dz)+0.5))){ return false; }
        }
        return true;
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(int $seed, int $offset = 0) : array{
        return self::generateWithRandom(new FeatureRandom($seed,$offset));
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(FeatureRandom $r, ?callable $through = null) : array{
        $through ??= static fn(int $x, int $y, int $z) : bool => $y >= 0;
        $height = 5 + $r->between(0,11);
        for($i = 0; $i < $height; ++$i){
            if(!$through(0,$i,0)){
                if($i <= 5){ return []; }
                $height = $i; break;
            }
        }
        $fh = (float) $height; $trunk = min($height-1,(int) self::f(self::f(0.618)*$fh));
        $d = self::f($fh/13); $clusters = max(1,(int) self::f(self::f($d*$d)+self::f(1.382)));
        $nodes = [[0,$height-4,0,$trunk]]; $half = self::f(0.5*$fh);
        for($layer = $height-4; $layer >= 0; --$layer){
            if(self::f(self::f(0.3)*$fh) > $layer){ continue; }
            $adj = self::f($half-$layer);
            $dist = $adj == 0 ? $half : ($half <= abs($adj) ? 0.0 :
                self::f(sqrt(self::f(self::f($half*$half)-self::f($adj*$adj)))));
            $radius = self::f($dist*0.5);
            for($n = 0; $n < $clusters; ++$n){
                $a = $r->unit(); $b = $r->unit();
                $angle = self::f(self::f(self::f($b+$b)*self::f(3.1415927))*self::f(10430.378));
                $reach = self::f(self::f($a+self::f(0.328))*$radius);
                $x = (int) self::f(self::f(self::sine((int) $angle)*$reach)+0.5);
                $y = $layer-1;
                $z = (int) self::f(self::f($reach*self::sine((int) self::f($angle+16384)))+0.5);
                if(!self::line($x,$y,$z,$x,$y+4,$z,$through)){ continue; }
                $distance = (int) sqrt($x*$x+$z*$z);
                $by = self::f($y-self::f($distance*self::f(0.381)));
                $branchY = $by > $trunk ? $trunk : (int) $by;
                if(!self::line(0,$branchY,0,$x,$y,$z,$through)){ continue; }
                $nodes[] = [$x,$y,$z,$branchY];
            }
        }
        $cells = [];
        foreach($nodes as [$x,$y,$z,$_]) for($dy = 0; $dy < 4; ++$dy){
            $rad = $dy === 0 || $dy === 3 ? 2 : 3;
            for($dx = -$rad; $dx <= $rad; ++$dx) for($dz = -$rad; $dz <= $rad; ++$dz){
                if((abs($dx)+0.5)**2 + (abs($dz)+0.5)**2 > $rad*$rad){ continue; }
                $px = $x+$dx; $py = $y+$dy; $pz = $z+$dz;
                if($through($px,$py,$pz)){ $cells["$px:$py:$pz"] = [$px,$py,$pz,'f','_']; }
            }
        }
        for($y = 0; $y <= $trunk; ++$y){ $cells["0:$y:0"] = [0,$y,0,'l','y']; }
        foreach($nodes as [$x,$y,$z,$by]){
            if($by < self::f(self::f(0.2)*$fh)){ continue; }
            $steps = max(abs($x),abs($y-$by),abs($z));
            if($steps === 0){ continue; }
            $dx = self::f($x/$steps); $dy = self::f(($y-$by)/$steps); $dz = self::f($z/$steps);
            for($i = 0; $i <= $steps; ++$i){
                $ox = (int) self::f(self::f($i*$dx)+0.5); $oz = (int) self::f(self::f($i*$dz)+0.5);
                $oy = (int) self::f(self::f($i*$dy)+0.5);
                $axis = $ox === 0 && $oz === 0 ? 'y' : (abs($ox) >= abs($oz) ? 'x' : 'z');
                $py = $by+$oy; $cells["$ox:$py:$oz"] = [$ox,$py,$oz,'l',$axis];
            }
        }
        return array_values($cells);
    }
}
