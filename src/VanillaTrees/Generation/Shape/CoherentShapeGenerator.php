<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Randomizer;
use RuntimeException;

require_once dirname(__DIR__) . '/Support/AcaciaBranchWeights.php';
require_once dirname(__DIR__) . '/Support/SpruceCrownProfiles.php';
require_once dirname(__DIR__) . '/Support/MangroveRootGenerator.php';

/** Samples a joint wood/crown distribution and recombines local foliage patches. */
final class CoherentShapeGenerator{
    private array $variants;
    private array $poplarLayers;
    private ?array $poplarSections = null;

    public function __construct(string $compressedModel){
        $json = gzdecode($compressedModel);
        if($json === false){ throw new RuntimeException('Invalid coherent tree model compression'); }
        $model = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if(($model['schema'] ?? null) !== 1){ throw new RuntimeException('Unsupported coherent tree model'); }
        $this->variants = $model['variants'];
        $this->poplarLayers = $model['poplarLayers'] ?? [];
    }

    /** @return array<string, array{int,int,int,string,string}> */
    private static function decode(string $shape) : array{
        $cells = [];
        foreach(explode('.', $shape) as $token){
            $multiFace = strlen($token) >= 3 && $token[-3] === 'v' &&
                in_array(substr($token, -2), ['10', '11', '12', '13', '14', '15'], true);
            $suffix = $multiFace ? 3 : 2;
            $kind = $multiFace ? 'v' : $token[-2];
            $axis = substr($token, -($suffix - 1));
            $n = intval(substr($token, 0, -$suffix), 36);
            $x = $n % 43 - 21;
            $z = intdiv($n, 43) % 43 - 21;
            $y = intdiv($n, 1849) - 8;
            $cells["$x:$y:$z"] = [$x, $y, $z, $kind, $axis];
        }
        return $cells;
    }

    /** Regrow the four crown layers of a straight, single-width tree. */
    private static function growRoundCrown(array &$cells, Randomizer $random) : bool{
        $wood = [];
        foreach($cells as [$x, $y, $z, $kind, $axis]){
            if($kind !== 'l'){ continue; }
            if($x !== 0 || $z !== 0 || $axis !== 'y'){ return false; }
            $wood[$y] = true;
        }
        if(!$wood){ return false; }
        $height = max(array_keys($wood)) + 1;
        for($y = 0; $y < $height; ++$y){ if(!isset($wood[$y])){ return false; } }
        foreach($cells as $key => $cell){ if(str_contains('fabcoy', $cell[3])){ unset($cells[$key]); } }
        for($dy = -3; $dy <= 0; ++$dy){
            $y = $height + $dy;
            $radius = $dy <= -2 ? 2 : 1;
            for($x = -$radius; $x <= $radius; ++$x){
                for($z = -$radius; $z <= $radius; ++$z){
                    $key = "$x:$y:$z";
                    if(isset($cells[$key])){ continue; }
                    if(abs($x) === $radius && abs($z) === $radius &&
                        ($dy === 0 || $random->getInt(0, 1) === 0)){ continue; }
                    $cells[$key] = [$x, $y, $z, 'f', '_'];
                }
            }
        }
        return true;
    }

    /** Some oak trunks are straight while their foliage extends beyond the round crown. */
    private static function hasExtendedStraightOakCrown(array $cells) : bool{
        $wood = [];
        foreach($cells as [$x, $y, $z, $kind, $axis]){
            if($kind !== 'l'){ continue; }
            if($x !== 0 || $z !== 0 || $axis !== 'y' || $y < 0){ return false; }
            $wood[$y] = true;
        }
        if(!$wood){ return false; }
        $height = max(array_keys($wood)) + 1;
        for($y = 0; $y < $height; ++$y){ if(!isset($wood[$y])){ return false; } }
        foreach($cells as [$x, $y, $z, $kind]){
            if(!str_contains('fabcoy', $kind)){ continue; }
            $dy = $y - $height;
            $radius = $dy <= -2 ? 2 : 1;
            if($dy < -3 || $dy > 0 || abs($x) > $radius || abs($z) > $radius){ return true; }
        }
        return false;
    }

    /** Build spruce layers from a radius profile measured for the same trunk. */
    private static function growSpruceCrown(array &$cells, array $profileSource, int $width) : void{
        $radii = [];
        foreach($profileSource as [$x, $y, $z, $kind]){
            if($kind !== 'f'){ continue; }
            $radius = max(0, -$x, -$z, $x - $width + 1, $z - $width + 1);
            $radii[$y] = max($radii[$y] ?? 0, $radius);
        }
        foreach($cells as $key => $cell){ if($cell[3] === 'f'){ unset($cells[$key]); } }
        foreach($radii as $y => $radius){
            for($x = -$radius; $x < $width + $radius; ++$x){
                for($z = -$radius; $z < $width + $radius; ++$z){
                    $dx = max(0, -$x, $x - $width + 1);
                    $dz = max(0, -$z, $z - $width + 1);
                    if($width === 1 ? ($radius > 0 && $dx === $radius && $dz === $radius) :
                        ($dx * $dx + $dz * $dz > $radius * $radius)){ continue; }
                    $key = "$x:$y:$z";
                    if(!isset($cells[$key])){ $cells[$key] = [$x, $y, $z, 'f', '_']; }
                }
            }
        }
    }

    /** Build the 2x2 spruce trunk and its layered crown. */
    private static function megaSpruceTree(Randomizer $random, int $baseY) : array{
        $height = 13 + $random->getInt(0, 2) + $random->getInt(0, 14);
        $cells = [];
        for($y = 0; $y < $height - 1; ++$y){
            for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
            }
        }
        $cells['0:' . ($height - 1) . ':0'] = [0, $height - 1, 0, 'l', 'y'];
        $profiles = SpruceCrownProfiles::MEGA[$random->getInt(13, 17)];
        // The alternating crown phase follows the absolute vertical coordinate.
        $profile = $profiles[($height + $baseY) & 1];
        self::growMegaSpruceCrown($cells, $height, $profile);
        return $cells;
    }

    private static function growMegaSpruceCrown(array &$cells, int $height, string $profile) : void{
        for($depth = 0; $depth < strlen($profile); ++$depth){
            $y = $height - $depth;
            if($y < 0){ break; }
            $radius = (int) $profile[$depth];
            for($x = -$radius; $x < 2 + $radius; ++$x){
                for($z = -$radius; $z < 2 + $radius; ++$z){
                    $dx = max(0, -$x, $x - 1); $dz = max(0, -$z, $z - 1);
                    $key = "$x:$y:$z";
                    if($dx * $dx + $dz * $dz <= $radius * $radius && !isset($cells[$key])){
                        $cells[$key] = [$x, $y, $z, 'f', '_'];
                    }
                }
            }
        }
    }

    /** Grow a 2x2 jungle trunk and its ascending radial branches. */
    private static function megaJungleTrunk(Randomizer $random) : array{
        $height = 10 + $random->getInt(0, 2) + $random->getInt(0, 19);
        $cells = [];
        $tips = [];
        for($y = 0; $y < $height - 1; ++$y){
            for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
            }
        }
        $top = $height - 1;
        $cells["0:$top:0"] = [0, $top, 0, 'l', 'y'];
        $level = $height - $random->getInt(2, 5);
        while($level > intdiv($height, 2)){
            $angle = $random->getInt(0, 16777215) * (2 * M_PI / 16777216);
            $dx = cos($angle); $dz = sin($angle);
            for($step = 0; $step < 5; ++$step){
                $x = (int) ($dx * $step + 1.5);
                $z = (int) ($dz * $step + 1.5);
                $y = $level - 3 + intdiv($step, 2);
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
            }
            $tips[] = [$x, $level, $z];
            $level -= $random->getInt(2, 5);
        }
        return [$cells, $tips];
    }

    /** Build the large jungle crown from the 2x2 trunk and its outward branches. */
    private static function growMegaJungleCrown(array &$cells, Randomizer $random, array $tips) : void{
        $wood = [];
        foreach($cells as [$x, $y, $z, $kind]){
            if($kind === 'l'){ $wood["$x:$y:$z"] = [$x, $y, $z]; }
        }
        $height = 0;
        while(isset($wood["0:$height:0"], $wood["0:$height:1"],
            $wood["1:$height:0"], $wood["1:$height:1"])){ ++$height; }
        foreach($cells as $key => $cell){ if($cell[3] === 'f' || $cell[3] === 'v'){ unset($cells[$key]); } }
        // The main crown uses circular layers measured from the 2x2 footprint.
        foreach([-1 => 5, 0 => 4, 1 => 3] as $dy => $radius){
            $y = $height + $dy;
            for($x = -$radius; $x <= $radius + 1; ++$x){
                for($z = -$radius; $z <= $radius + 1; ++$z){
                    $dx = max(0, -$x, $x - 1); $dz = max(0, -$z, $z - 1);
                    $key = "$x:$y:$z";
                    if($dx * $dx + $dz * $dz <= $radius * $radius && !isset($cells[$key])){
                        $cells[$key] = [$x, $y, $z, 'f', '_'];
                    }
                }
            }
        }
        foreach($tips as [$cx, $crownY, $cz]){
            // Branch crowns have two or three circular layers in the observed samples.
            $depth = $random->getInt(2, 3);
            for($layer = 0; $layer < $depth; ++$layer){
                $radius = $layer + 1; $y = $crownY - $layer;
                for($dx = -$radius; $dx <= $radius; ++$dx){
                    for($dz = -$radius; $dz <= $radius; ++$dz){
                        $x = $cx + $dx; $z = $cz + $dz; $key = "$x:$y:$z";
                        if($dx * $dx + $dz * $dz <= $radius * $radius && !isset($cells[$key])){
                            $cells[$key] = [$x, $y, $z, 'f', '_'];
                        }
                    }
                }
            }
        }
        // Trunk vines attach to exposed sides above the base of the 2x2 trunk.
        $directions = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
        foreach($wood as [$x, $y, $z]){
            if($x < 0 || $x > 1 || $z < 0 || $z > 1 || $y < 1 || $y >= $height){ continue; }
            foreach($directions as $bit => [$dx, $dz]){
                $vx = $x - $dx; $vz = $z - $dz; $key = "$vx:$y:$vz";
                if(!isset($cells[$key]) && $random->getInt(0, 2) === 0){
                    $cells[$key] = [$vx, $y, $vz, 'v', (string) $bit];
                }
            }
        }
    }

    /** Return the main or branch acacia canopy around a terminal log. */
    private static function acaciaCrown(int $cx, int $cy, int $cz, bool $main) : array{
        $crown = [];
        foreach([0, 1] as $layer){
            $radius = $layer === 0 ? 4 : ($main ? 2 : 1);
            for($dx = -$radius; $dx <= $radius; ++$dx){
                for($dz = -$radius; $dz <= $radius; ++$dz){
                    $inside = $layer === 0 ? $dx*$dx + $dz*$dz <= ($main ? 13 : 5) :
                        ($main ? $dx*$dx + $dz*$dz <= 4 : true);
                    if(!$inside){ continue; }
                    $x = $cx + $dx; $y = $cy + $layer; $z = $cz + $dz;
                    $crown["$x:$y:$z"] = [$x, $y, $z, 'f', '_'];
                }
            }
        }
        return $crown;
    }

    /** Generate the trunk and one possible branch from measured path parameters. */
    private static function acaciaTree(Randomizer $random) : array{
        $height = 5 + $random->getInt(0, 2) + $random->getInt(0, 2);
        $lean = $random->getInt(1, 4);
        $steps = min($random->getInt(1, 3), $lean);
        $start = $height - $lean;
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            $x = min($steps, max(0, $y - $start + 1));
            $cells["$x:$y:0"] = [$x, $y, 0, 'l', 'y'];
        }
        $profiles = AcaciaBranchWeights::PROFILES["$lean:$steps:" . min($start, 3)];
        $roll = $random->getInt(1, array_sum(array_column($profiles, 2)));
        foreach($profiles as [$offset, $length, $weight]){
            $roll -= $weight;
            if($roll <= 0){ break; }
        }
        $branchTip = null;
        if($length > 0){
            // A branch points away from the trunk's lean direction.
            [$dx, $dz] = [[-1, 0], [0, -1], [0, 1]][$random->getInt(0, 2)];
            $originY = $start - $offset;
            $originX = min($steps, max(0, $originY - $start + 1));
            for($i = 1; $i <= $length; ++$i){
                $x = $originX + $dx * $i; $y = $originY + $i; $z = $dz * $i;
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
                $branchTip = [$x, $y, $z];
            }
        }
        $cells += self::acaciaCrown($steps, $height - 1, 0, true);
        if($branchTip !== null){ $cells += self::acaciaCrown($branchTip[0], $branchTip[1], $branchTip[2], false); }
        return $cells;
    }

    /** Shortest paths through adjacent logs, with Manhattan costs for diagonals. */
    private static function woodDistances(array $wood, string $start) : array{
        if(!isset($wood[$start])){ return []; }
        $distance = [$start => 0];
        $queue = new \SplPriorityQueue();
        $queue->insert([$start, 0], 0);
        while(!$queue->isEmpty()){
            [$key, $cost] = $queue->extract();
            if($distance[$key] !== $cost){ continue; }
            [$x, $y, $z] = $wood[$key];
            for($dx = -1; $dx <= 1; ++$dx) for($dy = -1; $dy <= 1; ++$dy) for($dz = -1; $dz <= 1; ++$dz){
                if($dx === 0 && $dy === 0 && $dz === 0){ continue; }
                $next = ($x+$dx) . ':' . ($y+$dy) . ':' . ($z+$dz);
                $nextCost = $cost + abs($dx) + abs($dy) + abs($dz);
                if(isset($wood[$next]) && $nextCost < ($distance[$next] ?? PHP_INT_MAX)){
                    $distance[$next] = $nextCost;
                    $queue->insert([$next, $nextCost], -$nextCost);
                }
            }
        }
        return $distance;
    }

    /** Infer the acacia fork from the wood paths and build both canopy layers. */
    private static function growAcaciaCrown(array &$cells) : bool{
        $wood = [];
        foreach($cells as [$x, $y, $z, $kind]){
            if($kind === 'l'){ $wood["$x:$y:$z"] = [$x, $y, $z]; }
        }
        if(!isset($wood['0:0:0'])){ return false; }
        $main = null; $mainKey = ''; $bestRadius = PHP_INT_MAX;
        foreach($wood as $key => [$x, $y, $z]){
            $radius = $x*$x + $z*$z;
            if($main === null || $y > $main[1] || ($y === $main[1] && $radius < $bestRadius)){
                $main = [$x, $y, $z]; $mainKey = $key; $bestRadius = $radius;
            }
        }
        [$mx, $my, $mz] = $main;
        $mainCrown = self::acaciaCrown($mx, $my, $mz, true);
        $branch = null; $branchKey = ''; $farthest = -1;
        foreach($wood as $key => [$x, $y, $z]){
            if($key === $mainKey || $y > $my || $my - $y > 5 || isset($wood["$x:" . ($y+1) . ":$z"])){ continue; }
            $extra = array_diff_key(self::acaciaCrown($x, $y, $z, false), $wood, $mainCrown);
            if(!$extra){ continue; }
            $distance = ($x-$mx)**2 + ($z-$mz)**2;
            if($distance > $farthest){ $branch = [$x, $y, $z]; $branchKey = $key; $farthest = $distance; }
        }
        $fromRoot = self::woodDistances($wood, '0:0:0');
        if(!isset($fromRoot[$mainKey])){ return false; }
        $branchCrown = [];
        if($branch !== null){
            $fromMain = self::woodDistances($wood, $mainKey);
            if(!isset($fromRoot[$branchKey], $fromMain[$branchKey])){ return false; }
            if($fromRoot[$branchKey] + $fromMain[$branchKey] > $fromRoot[$mainKey]){
                $branchCrown = self::acaciaCrown($branch[0], $branch[1], $branch[2], false);
            }
        }
        foreach($cells as $key => $cell){ if($cell[3] === 'f'){ unset($cells[$key]); } }
        $cells += $mainCrown + $branchCrown;
        return true;
    }

    /** Build the 2x2 trunk, surrounding branch columns and roofed crown. */
    private static function roofedOakTree(Randomizer $random, bool $dark) : array{
        $height = 6 + $random->getInt(0, 2) + $random->getInt(0, 1);
        $cells = [];
        for($y = 0; $y < $height; ++$y){
            for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
            }
        }
        $branches = [];
        for($x = -1; $x <= 2; ++$x) for($z = -1; $z <= 2; ++$z){
            if($x >= 0 && $x <= 1 && $z >= 0 && $z <= 1 || $random->getInt(0, 2) !== 0){ continue; }
            $length = $random->getInt(2, 4);
            $tip = $height - 2;
            for($d = 0; $d < $length; ++$d){
                $y = $tip - $d;
                $cells["$x:$y:$z"] = [$x, $y, $z, 'l', 'y'];
            }
            $branches[] = [$x + 1, $tip, $z + 1];
        }
        if($dark && $random->getInt(1, 6) === 1){
            // The vine-bearing feature is selected for the whole tree. Its
            // exposed trunk faces are decorated before the leaves are placed.
            $faces = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
            for($y = 0; $y < $height; ++$y){
                for($x = 0; $x < 2; ++$x) for($z = 0; $z < 2; ++$z){
                    foreach($faces as $bit => [$dx, $dz]){
                        $vx = $x - $dx; $vz = $z - $dz;
                        if($vx >= 0 && $vx < 2 && $vz >= 0 && $vz < 2){ continue; }
                        $key = "$vx:$y:$vz";
                        if(!isset($cells[$key]) && $random->getInt(1, 8) !== 1){
                            $cells[$key] = [$vx, $y, $vz, 'v', (string) $bit];
                        }
                    }
                }
            }
        }
        $cap = $random->getInt(0, 1) === 1;
        for($x = -2; $x <= 5; ++$x) for($z = -2; $z <= 5; ++$z){
            $dx = max(0, 1 - $x, $x - 2); $dz = max(0, 1 - $z, $z - 2);
            $layers = [];
            if($dx <= 2 && $dz <= 2){ $layers[] = $height - 2; }
            if(!(abs($x - 1) >= 3 && abs($z - 1) >= 3)){ $layers[] = $height - 1; }
            if($dx + $dz <= 2){ $layers[] = $height; }
            if($cap && $dx + $dz === 0){ $layers[] = $height + 1; }
            foreach($layers as $y){
                $key = "$x:$y:$z";
                if(!isset($cells[$key])){ $cells[$key] = [$x, $y, $z, 'f', '_']; }
            }
        }
        foreach($branches as [$cx, $cy, $cz]){
            for($dx = -2; $dx <= 2; ++$dx) for($dz = -2; $dz <= 2; ++$dz){
                for($dy = 0; $dy <= 1; ++$dy){
                    if($dy === 0 ? abs($dx) === 2 && abs($dz) === 2 : max(abs($dx), abs($dz)) > 1){ continue; }
                    $x = $cx + $dx; $y = $cy + $dy; $z = $cz + $dz; $key = "$x:$y:$z";
                    if(!isset($cells[$key])){ $cells[$key] = [$x, $y, $z, 'f', '_']; }
                }
            }
        }
        return $cells;
    }

    /** Build the bent azalea trunk and rooted dirt beneath it. */
    private static function azaleaTree(Randomizer $random) : array{
        $height = $random->getInt(4, 5);
        $cells = ['0:-1:0' => [0, -1, 0, 'd', '_']];
        for($y = 0; $y < $height - 2; ++$y){ $cells["0:$y:0"] = [0, $y, 0, 'l', 'y']; }
        $y = $height - 2;
        $cells["1:$y:0"] = [1, $y, 0, 'l', 'y'];
        ++$y;
        $cells["2:$y:0"] = [2, $y, 0, 'l', 'y'];
        $cells["3:$y:0"] = [3, $y, 0, 'l', 'y'];
        self::growAzaleaCrown($cells, $random);
        return $cells;
    }

    /** Scatter leaves around the upper trunk blocks using the observed spread. */
    private static function growAzaleaCrown(array &$cells, Randomizer $random) : void{
        $anchors = [];
        foreach($cells as $key => $cell){
            if(str_contains('fabcoy', $cell[3])){ unset($cells[$key]); }
            elseif($cell[3] === 'l' && $cell[1] >= 3){ $anchors[] = $cell; }
        }
        foreach($anchors as [$ax, $ay, $az]){
            for($attempt = 0; $attempt < 50; ++$attempt){
                $x = $ax + $random->getInt(0, 2) - $random->getInt(0, 2);
                $y = $ay + $random->getInt(0, 1) - $random->getInt(0, 1);
                $z = $az + $random->getInt(0, 2) - $random->getInt(0, 2);
                $key = "$x:$y:$z";
                if(!isset($cells[$key])){
                    $cells[$key] = [$x, $y, $z, $random->getInt(0, 3) === 0 ? 'b' : 'a', '_'];
                }
            }
        }
    }

    /** Grow a cherry trunk with one or two rising branches in a vertical plane. */
    private static function cherryTrunk(Randomizer $random) : array{
        $form = $random->getInt(0, 2);
        $height = $random->getInt(7, 8);
        $first = $height - 1 + $random->getInt(-4, -3);
        $second = $height - 5;
        if($second >= $first){ ++$second; }
        $length = match($form){
            0 => $first + 1,
            1 => max($first, $second) + 1,
            default => $height
        };
        $cells = [];
        for($y = 0; $y < $length; ++$y){ $cells["0:$y:0"] = [0, $y, 0, 'l', 'y']; }
        $branches = $form === 0 ? [[1, $first]] : [[1, $first], [-1, $second]];
        foreach($branches as [$direction, $start]){
            $end = $height - 1 + $random->getInt(-1, 0);
            $reach = $random->getInt(2, 4);
            $extra = $start < $length - 1 || $end < $start;
            if($extra){ ++$reach; }
            $x = $direction;
            $y = $start;
            $cells["$x:$y:0"] = [$x, $y, 0, 'l', 'x'];
            if($extra){
                $x += $direction;
                $cells["$x:$y:0"] = [$x, $y, 0, 'l', 'x'];
            }
            $target = $direction * $reach;
            while($x !== $target || $y !== $end){
                $horizontal = abs($target - $x);
                $vertical = abs($end - $y);
                if($random->getInt(1, $horizontal + $vertical) <= $horizontal){
                    $x += $direction;
                    $axis = 'x';
                }else{
                    $y += $end > $y ? 1 : -1;
                    $axis = 'y';
                }
                $cells["$x:$y:0"] = [$x, $y, 0, 'l', $axis];
            }
        }
        return $cells;
    }

    /** Regrow cherry crowns at the terminal points of the trunk and branches. */
    private static function growCherryCrowns(array &$cells, Randomizer $random) : void{
        $wood = [];
        foreach($cells as $key => [$x, $y, $z, $kind]){
            if($kind === 'l'){ $wood["$x:$y:$z"] = true; }
            elseif(str_contains('fabcoy', $kind)){ unset($cells[$key]); }
        }
        $tips = [];
        foreach($wood as $key => $_){
            [$x, $y, $z] = array_map('intval', explode(':', $key));
            if($y < 2){ continue; }
            $terminal = true;
            for($dx = -1; $dx <= 1; ++$dx){
                for($dz = -1; $dz <= 1; ++$dz){
                    $nx = $x + $dx; $nz = $z + $dz;
                    if(isset($wood["$nx:" . ($y + 1) . ":$nz"]) ||
                        (isset($wood["$nx:$y:$nz"]) && $nx * $nx + $nz * $nz > $x * $x + $z * $z)){
                        $terminal = false;
                    }
                }
            }
            if($terminal){ $tips[] = [$x, $y, $z]; }
        }
        $core = [];
        foreach($tips as [$cx, $cy, $cz]){
            foreach([-1 => 2, 0 => 3, 1 => 3, 2 => 2, 3 => 1] as $dy => $radius){
                for($dx = -$radius; $dx <= $radius; ++$dx){
                    for($dz = -$radius; $dz <= $radius; ++$dz){
                        $ax = abs($dx); $az = abs($dz);
                        $corner = $ax === $radius && $az === $radius;
                        if($radius === 3 && $corner){ continue; }
                        if((($radius < 3 && $corner) || ($radius === 3 && $ax + $az === 5)) &&
                            $random->getInt(0, 1) === 0){ continue; }
                        if($dy === 0 && max($ax, $az) === 3 && $random->getInt(0, 3) === 0){ continue; }
                        $x = $cx + $dx; $y = $cy + $dy; $z = $cz + $dz; $key = "$x:$y:$z";
                        if(!isset($cells[$key])){
                            $cells[$key] = [$x, $y, $z, 'f', '_'];
                            if(($dy === -1 && max($ax, $az) === 2) ||
                                ($dy === 0 && max($ax, $az) === 3)){
                                $core[] = [$x, $y, $z];
                            }
                        }
                    }
                }
            }
        }
        // Only exposed lower edges grow hanging leaves, which may extend by one block.
        foreach($core as [$x, $y, $z]){
            $by = $y - 1;
            if(isset($cells["$x:$by:$z"]) || $random->getInt(0, 5) !== 0){ continue; }
            $cells["$x:$by:$z"] = [$x, $by, $z, 'f', '_'];
            --$by;
            if(!isset($cells["$x:$by:$z"]) && $random->getInt(0, 2) === 0){
                $cells["$x:$by:$z"] = [$x, $by, $z, 'f', '_'];
            }
        }
    }

    /** Grow the trunk and record the positions used by the mangrove canopy. */
    private static function mangroveTrunk(Randomizer $random, int $lift) : array{
        $tall = $lift >= 5;
        $height = ($tall ? 4 : 2) + $random->getInt(0, 1) + $random->getInt(0, $tall ? 9 : 4);
        $cells = [];
        $crowns = [[0, $lift + $height, 0]];
        $directions = [[1, 0], [-1, 0], [0, 1], [0, -1]];
        for($level = 0; $level < $height; ++$level){
            $y = $lift + $level;
            $cells["0:$y:0"] = [0, $y, 0, 'l', 'y'];
            if($level === $height - 1 || $random->getInt(0, 1) === 0){ continue; }
            [$dx, $dz] = $directions[$random->getInt(0, 3)];
            $steps = $random->getInt(1, $tall ? 6 : 4);
            $last = 0;
            for($step = 1; $step < min($steps, $height); ++$step){
                $x = $dx * $step; $z = $dz * $step; $by = $y + $step;
                $cells["$x:$by:$z"] = [$x, $by, $z, 'l', 'y'];
                $crowns[] = [$x, $by, $z];
                $last = $step;
            }
            if($last > 0){
                $x = $dx * $last; $z = $dz * $last; $top = $y + $last + 1;
                $crowns[] = [$x, $top, $z];
                $crowns[] = [$x, $top - 2, $z];
            }
        }
        return [$cells, $crowns];
    }

    /** Scatter leaves around the trunk and branch crown positions. */
    private static function growMangroveCanopy(array &$cells, array $crowns, Randomizer $random) : void{
        foreach($crowns as [$cx, $cy, $cz]){
            for($attempt = 0; $attempt < 70; ++$attempt){
                $x = $cx + $random->getInt(0, 2) - $random->getInt(0, 2);
                $y = $cy + $random->getInt(0, 1) - $random->getInt(0, 1);
                $z = $cz + $random->getInt(0, 2) - $random->getInt(0, 2);
                $key = "$x:$y:$z";
                if(!isset($cells[$key])){ $cells[$key] = [$x, $y, $z, 'f', '_']; }
            }
        }
    }

    /** Hang propagules below leaves with two clear blocks and space from other propagules. */
    private static function growMangrovePropagules(array &$cells, int $lift, Randomizer $random) : void{
        $leaves = array_values(array_filter($cells, static fn(array $cell) => $cell[3] === 'f'));
        $occupied = [];
        foreach($random->shuffleArray($leaves) as [$x, $y, $z]){
            $below = $y - 1;
            $key = "$x:$below:$z";
            if($below < 0 || isset($occupied[$key]) || isset($cells[$key]) ||
                isset($cells["$x:" . ($below - 1) . ":$z"]) ||
                $random->getInt(1, $lift >= 5 ? 7 : 4) !== 1){ continue; }
            $cells[$key] = [$x, $below, $z, 's', '_'];
            for($dx = -1; $dx <= 1; ++$dx) for($dy = -1; $dy <= 1; ++$dy)
                for($dz = -1; $dz <= 1; ++$dz){
                    $occupied[($x + $dx) . ':' . ($below + $dy) . ':' . ($z + $dz)] = true;
                }
        }
    }

    /** Place a vine on each eligible leaf face with a one-in-four chance. */
    private static function growMangroveVines(array &$cells, Randomizer $random) : void{
        foreach($cells as $key => $cell){ if($cell[3] === 'v'){ unset($cells[$key]); } }
        $leaves = array_values(array_filter($cells, static fn(array $cell) => $cell[3] === 'f'));
        $directions = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
        $faces = [];
        foreach($leaves as [$x, $y, $z]){
            foreach($directions as $bit => [$dx, $dz]){
                $vx = $x - $dx; $vz = $z - $dz;
                if($y >= 0 && !isset($cells["$vx:$y:$vz"])){ $faces[] = [$vx, $y, $vz, $bit]; }
            }
        }
        foreach($random->shuffleArray($faces) as [$vx, $y, $vz, $bit]){
            if($random->getInt(0, 3) !== 0){ continue; }
            for($vy = $y; $vy > $y - 5 && $vy >= 0; --$vy){
                $key = "$vx:$vy:$vz";
                if(isset($cells[$key])){ break; }
                $cells[$key] = [$vx, $vy, $vz, 'v', (string) $bit];
            }
        }
    }

    private static function turnVine(int $bits, int $turn) : int{
        $directions = [1 => [0, 1], 2 => [-1, 0], 4 => [0, -1], 8 => [1, 0]];
        $result = 0;
        foreach($directions as $bit => [$x, $z]){
            if(($bits & $bit) === 0){ continue; }
            if(($turn & 4) !== 0){ $x = -$x; }
            for($i = 0; $i < ($turn & 3); ++$i){ [$x, $z] = [-$z, $x]; }
            foreach($directions as $next => [$dx, $dz]){
                if($x === $dx && $z === $dz){ $result |= $next; }
            }
        }
        return $result;
    }

    /** Maximum leaf radius at each height, used to keep poplar crown patches compatible. */
    private static function leafEnvelope(array $cells) : array{
        $radii = [];
        foreach($cells as [$x, $y, $z, $kind]){
            if(!str_contains('fabcoy', $kind)){ continue; }
            $radii[$y] = max($radii[$y] ?? 0, abs($x), abs($z));
        }
        ksort($radii);
        return $radii;
    }

    /** Resample consecutive foliage layers with the same radii as the selected crown. */
    private function growPoplarLayers(array &$cells, Randomizer $random) : void{
        if(!$this->poplarLayers){ return; }
        if($this->poplarSections === null){
            $this->poplarSections = [];
            foreach($this->poplarLayers as $sample => $layers){
                for($start = 0; $start < count($layers); ++$start){
                    $profile = [];
                    for($n = 1; $n <= 7 && $start + $n <= count($layers); ++$n){
                        $profile[] = $layers[$start + $n - 1][0];
                        $this->poplarSections[implode(',', $profile)][] = [$sample, $start];
                    }
                }
            }
        }
        $envelope = self::leafEnvelope($cells);
        if(!$envelope){ return; }
        $original = $cells;
        $color = 'c';
        foreach($cells as $key => $cell){
            if(str_contains('fabcoy', $cell[3])){
                $color = $cell[3];
                unset($cells[$key]);
            }
        }
        $ys = array_keys($envelope);
        for($i = 0; $i < count($ys);){
            $n = min(7, count($ys) - $i);
            for(; $n > 0; --$n){
                $profile = [];
                for($j = 0; $j < $n; ++$j){
                    if($ys[$i + $j] !== $ys[$i] + $j){ break; }
                    $profile[] = $envelope[$ys[$i + $j]];
                }
                if(count($profile) !== $n){ continue; }
                $matches = $this->poplarSections[implode(',', $profile)] ?? [];
                if($matches){ break; }
            }
            if($n === 0){ $cells = $original; return; }
            [$sample, $start] = $matches[$random->getInt(0, count($matches) - 1)];
            $turn = $random->getInt(0, 7);
            for($j = 0; $j < $n; ++$j){
                $y = $ys[$i + $j];
                $bytes = base64_decode($this->poplarLayers[$sample][$start + $j][1], true);
                if($bytes === false){ $cells = $original; return; }
                for($k = 0, $length = strlen($bytes); $k < $length; ++$k){
                    $value = ord($bytes[$k]);
                    $x = intdiv($value, 16) - 8; $z = ($value % 16) - 8;
                    if(($turn & 4) !== 0){ $x = -$x; }
                    for($t = 0; $t < ($turn & 3); ++$t){ [$x, $z] = [-$z, $x]; }
                    $key = "$x:$y:$z";
                    if(!isset($cells[$key])){ $cells[$key] = [$x, $y, $z, $color, '_']; }
                }
            }
            $i += $n;
        }
        // Wood can occlude the outermost leaves of a sampled section.
        if(self::leafEnvelope($cells) !== $envelope){ $cells = $original; }
    }

    /** @return list<array{int,int,int,string,string}>|null */
    public function generate(string $species, int $width, Randomizer $random, int $baseY = 0) : ?array{
        $model = $this->variants["$species:$width"] ?? null;
        if($model === null){ return null; }
        $index = $random->getInt(0, count($model['samples']) - 1);
        $cells = self::decode($model['samples'][$index]);
        $mangroveCrowns = [];
        $mangroveLift = 0;
        $mangroveRoots = [];
        $group = $model['groupOf'][$index];
        $siblings = $model['groups'][$group];
        // Donors share the complete wood and root geometry in the canonical frame.
        // Exchange only a small connected region of foliage to retain crown placement.
        if($width === 2 && in_array($species, ['dark_oak', 'pale_oak'], true)){
            $cells = self::roofedOakTree($random, $species === 'dark_oak');
        }elseif(in_array($species, ['azalea', 'flowering_azalea'], true)){
            $cells = self::azaleaTree($random);
        }elseif($species === 'cherry'){
            $cells = self::cherryTrunk($random);
            self::growCherryCrowns($cells, $random);
        }elseif($species === 'mangrove'){
            [$mangroveLift, $mangroveRoots] = MangroveRootGenerator::sample($random);
            [$cells, $mangroveCrowns] = self::mangroveTrunk($random, $mangroveLift);
        }elseif($species === 'spruce' && $width === 2){
            $cells = self::megaSpruceTree($random, $baseY);
        }elseif($species === 'spruce'){
            $donorIndex = $siblings[$random->getInt(0, count($siblings) - 1)];
            $profile = $donorIndex === $index ? $cells : self::decode($model['samples'][$donorIndex]);
            self::growSpruceCrown($cells, $profile, $width);
        }elseif($species === 'jungle' && $width === 2){
            [$cells, $tips] = self::megaJungleTrunk($random);
            self::growMegaJungleCrown($cells, $random, $tips);
        }elseif($species === 'acacia'){
            $cells = self::acaciaTree($random);
        }elseif($species === 'oak' && $width === 1 && self::hasExtendedStraightOakCrown($cells)){
            // Retain the extended crown. A straight trunk alone does not identify
            // the small round oak feature.
        }elseif($width === 1 && in_array($species, ['oak', 'birch', 'jungle'], true) &&
            self::growRoundCrown($cells, $random)){
            // The crown was generated from the straight trunk.
        }elseif(count($siblings) > 1 && $random->getInt(0, 1) === 1){
            $donorIndex = $siblings[$random->getInt(0, count($siblings) - 1)];
            if($donorIndex !== $index){
                $donor = self::decode($model['samples'][$donorIndex]);
                $original = $species === 'poplar' ? $cells : null;
                $leaves = [];
                foreach($cells as $cell){
                    if(str_contains('fabcoy', $cell[3])){ $leaves[] = $cell; }
                }
                if($leaves){
                    [$cx, $cy, $cz] = $leaves[$random->getInt(0, count($leaves) - 1)];
                    $radius = $random->getInt(1, 2);
                    $inside = static fn(array $cell) : bool => abs($cell[0] - $cx) <= $radius &&
                        abs($cell[1] - $cy) <= $radius && abs($cell[2] - $cz) <= $radius;
                    foreach($cells as $key => $cell){
                        if(str_contains('fabcoy', $cell[3]) && $inside($cell)){ unset($cells[$key]); }
                    }
                    foreach($donor as $key => $cell){
                        if(str_contains('fabcoy', $cell[3]) && $inside($cell) && !isset($cells[$key])){
                            $cells[$key] = $cell;
                        }
                    }
                    // A local patch must not change the chosen crown's outer
                    // profile. Short and long crowns can share the same wood.
                    if($original !== null && self::leafEnvelope($cells) !== self::leafEnvelope($original)){
                        $cells = $original;
                    }
                }
            }
        }
        if($species === 'poplar' && $width === 1){ $this->growPoplarLayers($cells, $random); }
        if($species === 'jungle' && $width === 1){
            // The separate jungle_vines feature is selected by NativeTreeGenerator.
            // Ordinary templates can contain historical vines with no face
            // state, including vines left behind by crown regeneration.
            foreach($cells as $key => $cell){
                if($cell[3] === 'v'){ unset($cells[$key]); }
            }
        }
        if($species === 'mangrove'){
            MangroveRootGenerator::grow($cells, $mangroveRoots, $random);
            self::growMangroveCanopy($cells, $mangroveCrowns, $random);
            self::growMangroveVines($cells, $random);
            self::growMangrovePropagules($cells, $mangroveLift, $random);
        }
        // BDS roofed crowns have a fixed offset from the sapling footprint.
        $turn = in_array($species, ['dark_oak', 'pale_oak'], true) && $width === 2
            ? 0 : $random->getInt(0, 7);
        $wood = $other = [];
        foreach($cells as [$x, $y, $z, $kind, $axis]){
            if(($turn & 4) !== 0){ $x = $width - 1 - $x; }
            for($i = 0; $i < ($turn & 3); ++$i){ [$x, $z] = [$width - 1 - $z, $x]; }
            if(($turn & 1) !== 0 && ($axis === 'x' || $axis === 'z')){ $axis = $axis === 'x' ? 'z' : 'x'; }
            if($kind === 'v' && ctype_digit($axis)){ $axis = (string) self::turnVine((int) $axis, $turn); }
            $cell = [$x, $y, $z, $kind, $axis];
            if($kind === 'l'){ $wood[] = $cell; }else{ $other[] = $cell; }
        }
        return array_merge($wood, $other);
    }
}
