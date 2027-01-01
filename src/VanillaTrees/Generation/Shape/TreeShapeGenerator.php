<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

require_once __DIR__ . '/ModelData.php';

require_once dirname(__DIR__) . '/Support/FeatureRandom.php';
require_once dirname(__DIR__) . '/Feature/CherryFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/RoofedFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/SimpleTreeFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/AcaciaFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/MegaTreeFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/MangroveFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/AzaleaFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/PoplarFeatureGenerator.php';
require_once dirname(__DIR__) . '/Feature/FancyOakFeatureGenerator.php';

/** Generates trees from BDS-derived joint and procedural component models. */
/**
 * @phpstan-import-type TreeVariant from ModelData
 * @phpstan-import-type Cell from ModelData
 * @phpstan-import-type Point from ModelData
 */
final class TreeShapeGenerator{
    /** @var array<string,TreeVariant> */
    private array $variants;
    private ?CoherentShapeGenerator $coherent;

    public function __construct(string $compressedModel, ?string $coherentModel = null){
        $model = ModelData::tree($compressedModel);
        $this->variants = $model['variants'];
        $this->coherent = $coherentModel === null ? null : new CoherentShapeGenerator($coherentModel);
    }

    /** Stable per-position seed for world generation. The version is part of the format. */
    public static function seedAt(int|string $worldSeed, int $x, int $y, int $z, string $salt = '') : int{
        $data = json_encode(['VanillaTrees:1', (string) $worldSeed, $x, $y, $z, $salt], JSON_THROW_ON_ERROR);
        return FeatureRandom::readUnsignedInt(substr(hash('sha256', $data, true), 0, 4), true);
    }

    /** @return list<array{int,int,int,string,string}> */
    public function generateAt(string $species, int $width, int|string $worldSeed, int $x, int $y, int $z, string $salt = '') : array{
        $seed = self::seedAt($worldSeed, $x, $y, $z, "$species:$width:$salt");
        return $this->generate($species, $width, $seed, $y);
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    private static function pick(array $items, Randomizer $random) : mixed{
        return $items[$random->getInt(0, count($items) - 1)];
    }

    /**
     * Rotate or reflect a vector. Axis follows the horizontal rotation.
     * @return array{int,int,string}
     */
    private static function transform(int $x, int $z, string $axis, int $turn) : array{
        if(($turn & 4) !== 0){ $x = -$x; }
        for($i = 0; $i < ($turn & 3); ++$i){ [$x, $z] = [-$z, $x]; }
        if(($turn & 1) !== 0 && $axis !== 'y' && $axis !== '_'){
            $axis = $axis === 'x' ? 'z' : 'x';
        }
        return [$x, $z, $axis];
    }

    private static function band(int $y, int $height) : int{
        return min(4, max(0, intdiv(5 * max(0, $y), max(1, $height - 1))));
    }

    /**
     * Return relative blocks as [x, y, z, kind, axis]. Wood is emitted first.
     * @return list<array{int,int,int,string,string}>
     */
    public function generate(string $species, int $width, int $seed, int $baseY = 0) : array{
        if(in_array($species, ['azalea','flowering_azalea'], true) && $width === 1){
            return AzaleaFeatureGenerator::generate($seed);
        }
        if($species === 'poplar' && $width === 1){
            $stream = new FeatureRandom($seed);
            $color = ['o','c','y'][$stream->between(0,2)];
            return PoplarFeatureGenerator::generateWithRandom($stream,$color);
        }
        if(in_array($species, ['jungle','spruce'], true) && $width === 2){
            return MegaTreeFeatureGenerator::generate($species, $seed, 0, $baseY);
        }
        if($species === 'acacia' && $width === 1){ return AcaciaFeatureGenerator::generate($seed); }
        if($species === 'cherry' && $width === 1){ return CherryFeatureGenerator::generate($seed); }
        if($species === 'pale_oak' && $width === 2){ return RoofedFeatureGenerator::generate($seed); }
        if($species === 'mangrove' && $width === 1){
            $stream = new FeatureRandom($seed);
            $tall = $stream->between(0, 99) < 85;
            return MangroveFeatureGenerator::generateWithRandom($stream, $tall) ?? [];
        }
        if(in_array($species, ['oak','birch','jungle','spruce'], true) && $width === 1){
            return SimpleTreeFeatureGenerator::generate($species, $seed);
        }
        if($species === 'dark_oak' && $width === 2){ return RoofedFeatureGenerator::generate($seed); }
        $random = new Randomizer(new Mt19937($seed));
        $joint = $this->coherent?->generate($species, $width, $random, $baseY);
        if($joint !== null){ return $joint; }
        if($species === 'flowering_azalea'){ $species = 'azalea'; }
        $model = $this->variants["$species:$width"] ?? throw new RuntimeException("Missing model $species:$width");
        $sample = $random->getInt(0, count($model['stems']) - 1);
        $stem = $model['stems'][$sample];
        $turn = $random->getInt(0, 7);
        $wood = $trunk = [];
        $height = 1;
        foreach($stem as [$x, $y, $z, $axis]){
            // Rotate around the centre of the sapling footprint.
            if(($turn & 4) !== 0){ $x = $width - 1 - $x; }
            for($i = 0; $i < ($turn & 3); ++$i){ [$x, $z] = [$width - 1 - $z, $x]; }
            if(($turn & 1) !== 0 && $axis !== 'y'){ $axis = $axis === 'x' ? 'z' : 'x'; }
            $cell = [$x, $y, $z, 'l', $axis];
            $wood["$x:$y:$z"] = $cell;
            $trunk[] = $cell;
            $height = max($height, $y + 1);
        }
        $anchors = array_fill(0, 5, []);
        foreach($trunk as $cell){ $anchors[self::band($cell[1], $height)][] = $cell; }
        $counts = $model['counts'][$sample];
        foreach($counts as $band => $count){
            if(!$model['branches'][$band] || !$anchors[$band]){ continue; }
            for($n = 0; $n < $count; ++$n){
                $path = self::pick($model['branches'][$band], $random);
                $best = [];
                for($attempt = 0; $attempt < ($width === 2 ? 8 : 1); ++$attempt){
                    [$ax, $ay, $az] = self::pick($anchors[$band], $random);
                    $rotation = $random->getInt(0, 7);
                    $branch = [];
                    foreach($path as [$dx, $dy, $dz, $axis]){
                        [$dx, $dz, $axis] = self::transform($dx, $dz, $axis, $rotation);
                        $x = $ax + $dx; $y = $ay + $dy; $z = $az + $dz;
                        if(abs($x) >= 18 || abs($z) >= 18 || $y < -8 || $y > 50){ break; }
                        $key = "$x:$y:$z";
                        if(!isset($wood[$key])){ $branch[$key] = [$x, $y, $z, 'l', $axis]; }
                    }
                    if(count($branch) > count($best)){ $best = $branch; }
                    if(count($best) === count($path)){ break; }
                }
                $wood += $best;
            }
        }
        $result = $wood;
        foreach($model['roots'][$sample] as [$x, $y, $z, $kind]){
            [$x, $z] = self::transform($x, $z, '_', $turn);
            $key = "$x:$y:$z";
            if(!isset($result[$key])){ $result[$key] = [$x,$y,$z,$kind,'_']; }
        }
        $color = $species === 'poplar' && $model['colors'] ? self::pick($model['colors'], $random) : null;
        // Sample coherent horizontal crown layers in short runs. Their origins
        // follow the generated wood, so bent trunks retain a centered crown.
        $levels = $model['canopies'][$sample]['levels'];
        $donors = $nearby = [];
        foreach($model['canopies'] as $index => $canopy){
            $difference = abs($canopy['height'] - $height);
            if($difference === 0){ $donors[] = $index; }
            if($difference <= 2){ $nearby[] = $index; }
        }
        if(count($donors) < 3){ $donors = $nearby; }
        $segments = [];
        foreach($levels as $offset => $cells){
            $offset = (int) $offset;
            $segment = (int) floor(($offset + 64) / 3);
            $donor = $segments[$segment] ??= self::pick($donors, $random);
            $cells = $model['canopies'][$donor]['levels'][$offset] ?? $cells;
            $y = $height + $offset;
            $nearest = PHP_INT_MAX; $sumX = $sumZ = $count = 0;
            foreach($wood as [$wx, $wy, $wz]){
                $distance = abs($wy - $y);
                if($distance < $nearest){ $nearest = $distance; $sumX = $sumZ = $count = 0; }
                if($distance === $nearest){ $sumX += $wx; $sumZ += $wz; ++$count; }
            }
            $cx = (int) floor($sumX / $count + 0.5);
            $cz = (int) floor($sumZ / $count + 0.5);
            foreach($cells as [$dx, $dz, $kind]){
                [$dx, $dz] = self::transform($dx, $dz, '_', $turn);
                $x = $cx + $dx; $z = $cz + $dz;
                $key = "$x:$y:$z";
                if($color !== null){ $kind = $color; }
                if(abs($x) < 18 && abs($z) < 18 && $y >= -8 && $y <= 50 && !isset($result[$key])){
                    $result[$key] = [$x,$y,$z,$kind,'_'];
                }
            }
        }
        $trunkKeys = [];
        foreach($trunk as [$x, $y, $z]){ $trunkKeys["$x:$y:$z"] = true; }
        foreach($wood as $key => [$x, $y, $z, , $axis]){
            $bucket = self::band($y, $height) . ":$axis:" . (int) isset($trunkKeys[$key]);
            $pool = $model['masks'][$bucket] ?? [];
            if(!$pool){ continue; }
            $mask = self::pick($pool, $random);
            // Half turns preserve the orientation of horizontal logs.
            $rotation = $axis === 'y' ? $random->getInt(0, 7) : ($random->getInt(0, 1) * 2);
            foreach($mask as [$dx, $dy, $dz, $kind]){
                [$dx, $dz] = self::transform($dx, $dz, '_', $rotation);
                $bx = $x + $dx; $by = $y + $dy; $bz = $z + $dz;
                if(abs($bx) >= 18 || abs($bz) >= 18 || $by < -8 || $by > 50){ continue; }
                $target = "$bx:$by:$bz";
                if(!isset($result[$target])){ $result[$target] = [$bx, $by, $bz, $kind, '_']; }
            }
        }
        return array_values($result);
    }
}
