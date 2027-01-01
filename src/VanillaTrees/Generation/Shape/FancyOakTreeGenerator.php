<?php

declare(strict_types=1);

namespace VanillaTrees;

use LogicException;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\Leaves;
use pocketmine\block\SnowLayer;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Axis;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use Random\Engine\Mt19937;

/** Port of Helix worldgen's fancy oak trunk and canopy. */
final class FancyOakTreeGenerator{
    public function __construct(private readonly string $sineTable){
        if(strlen($sineTable) !== 65536 * 4){
            throw new LogicException('Invalid Helix sine table');
        }
    }

    public function generate(Block $sapling, int $seed) : ?BlockTransaction{
        $pos = $sapling->getPosition();
        $world = $pos->getWorld();
        $x = $pos->getFloorX();
        $y = $pos->getFloorY();
        $z = $pos->getFloorZ();
        $random = new Mt19937($seed);
        $height = 5 + self::word($random) % 12;
        $ground = self::block($world, $x, $y - 1, $z);
        if($ground === null || !$ground->hasTypeTag(BlockTypeTags::DIRT)){
            return null;
        }
        for($i = 0; $i < $height; ++$i){
            if(!self::through(self::block($world, $x, $y + $i, $z), $x, $y + $i, $z, $x, $y, $z)){
                if($i <= 5){
                    return null;
                }
                $height = $i;
                break;
            }
        }

        $fh = (float) $height;
        $trunk = min($height - 1, (int) self::f(self::f(0.618) * $fh));
        $d = self::f($fh / 13.0);
        $clusters = max(1, (int) self::f(self::f($d * $d) + self::f(1.382)));
        $top = $y + $trunk;
        $start = $height - 4;
        $nodes = [[$x, $y + $start, $z, $top]];
        $half = self::f(0.5 * $fh);
        for($layer = $start; $layer >= 0; --$layer){
            if(self::f(self::f(0.3) * $fh) > $layer){
                continue;
            }
            $adj = self::f($half - $layer);
            if($adj == 0.0){
                $dist = $half;
            }elseif($half <= abs($adj)){
                $dist = 0.0;
            }else{
                $dist = self::f(sqrt(self::f(self::f($half * $half) - self::f($adj * $adj))));
            }
            $radius = self::f($dist * 0.5);
            for($cluster = 0; $cluster < $clusters; ++$cluster){
                $a = self::f(self::word($random) / 4294967296.0);
                $b = self::f(self::word($random) / 4294967296.0);
                $angle = self::f(self::f(self::f($b + $b) * self::f(3.1415927)) * self::f(10430.378));
                $reach = self::f(self::f($a + self::f(0.328)) * $radius);
                $fx = $x + (int) self::f(self::f($this->sinAt((int) $angle) * $reach) + 0.5);
                $fy = $y + $layer - 1;
                $fz = $z + (int) self::f(self::f($reach * $this->sinAt((int) self::f($angle + 16384.0))) + 0.5);
                if(!self::line($world, $fx, $fy, $fz, $fx, $fy + 4, $fz, $x, $y, $z)){
                    continue;
                }
                $distance = (int) sqrt(($x - $fx) ** 2 + ($z - $fz) ** 2);
                $by = self::f($fy - self::f($distance * self::f(0.381)));
                $branchY = $by > $top ? $top : (int) $by;
                if(!self::line($world, $x, $branchY, $z, $fx, $fy, $fz, $x, $y, $z)){
                    continue;
                }
                $nodes[] = [$fx, $fy, $fz, $branchY];
            }
        }

        $tree = new BlockTransaction($world);
        foreach($nodes as [$nx, $ny, $nz, $_]){
            for($dy = 0; $dy < 4; ++$dy){
                $radius = $dy === 0 || $dy === 3 ? 2 : 3;
                for($dx = -$radius; $dx <= $radius; ++$dx){
                    for($dz = -$radius; $dz <= $radius; ++$dz){
                        if((abs($dx) + 0.5) ** 2 + (abs($dz) + 0.5) ** 2 > $radius ** 2){
                            continue;
                        }
                        $block = self::block($world, $nx + $dx, $ny + $dy, $nz + $dz);
                        if(self::replace($block) || ($nx + $dx === $x && $ny + $dy === $y && $nz + $dz === $z)){
                            if($block !== null){
                                $tree->addBlockAt($nx + $dx, $ny + $dy, $nz + $dz, VanillaBlocks::OAK_LEAVES());
                            }
                        }
                    }
                }
            }
        }
        for($ly = $y; $ly <= $top; ++$ly){
            $tree->addBlockAt($x, $ly, $z, VanillaBlocks::OAK_LOG());
        }
        $logX = VanillaBlocks::OAK_LOG()->setAxis(Axis::X);
        $logZ = VanillaBlocks::OAK_LOG()->setAxis(Axis::Z);
        foreach($nodes as [$nx, $ny, $nz, $branchY]){
            if($branchY - $y < self::f(self::f(0.2) * $fh)){
                continue;
            }
            $dx = $nx - $x;
            $dy = $ny - $branchY;
            $dz = $nz - $z;
            $steps = max(abs($dx), abs($dy), abs($dz));
            if($steps === 0){
                continue;
            }
            $rx = self::f($dx / $steps);
            $ry = self::f($dy / $steps);
            $rz = self::f($dz / $steps);
            for($i = 0; $i <= $steps; ++$i){
                $ox = (int) self::f(self::f($i * $rx) + 0.5);
                $oz = (int) self::f(self::f($i * $rz) + 0.5);
                $oy = (int) self::f(self::f($i * $ry) + 0.5);
                $log = abs($ox) === 0 && abs($oz) === 0 ? VanillaBlocks::OAK_LOG() :
                    (abs($ox) >= abs($oz) ? $logX : $logZ);
                $tree->addBlockAt($x + $ox, $branchY + $oy, $z + $oz, $log);
            }
        }
        return $tree;
    }

    private static function block(World $world, int $x, int $y, int $z) : ?Block{
        if(!$world->isInWorld($x, $y, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }
        return $world->getBlockAt($x, $y, $z);
    }

    private static function replace(?Block $block) : bool{
        return $block !== null && ($block->getTypeId() === BlockTypeIds::AIR ||
            $block instanceof Leaves || $block instanceof SnowLayer);
    }

    private static function through(?Block $block, int $bx, int $by, int $bz, int $x, int $y, int $z) : bool{
        return self::replace($block) || ($block !== null && ($block->hasTypeTag(BlockTypeTags::DIRT) ||
            ($bx === $x && $by === $y && $bz === $z && $block->hasSameTypeId(VanillaBlocks::OAK_SAPLING()))));
    }

    private static function line(World $world, int $x0, int $y0, int $z0, int $x1, int $y1, int $z1, int $x, int $y, int $z) : bool{
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        $dz = $z1 - $z0;
        $steps = max(abs($dx), abs($dy), abs($dz));
        if($steps === 0){
            return true;
        }
        $rx = self::f($dx / $steps);
        $ry = self::f($dy / $steps);
        $rz = self::f($dz / $steps);
        for($i = 0; $i <= $steps; ++$i){
            $bx = $x0 + (int) self::f(self::f($i * $rx) + 0.5);
            $by = $y0 + (int) self::f(self::f($i * $ry) + 0.5);
            $bz = $z0 + (int) self::f(self::f($i * $rz) + 0.5);
            if(!self::through(self::block($world, $bx, $by, $bz), $bx, $by, $bz, $x, $y, $z)){
                return false;
            }
        }
        return true;
    }

    private function sinAt(int $index) : float{
        return self::readFloat($this->sineTable, ($index & 65535) * 4);
    }

    private static function f(float $value) : float{
        return self::readFloat(pack('g', $value));
    }

    private static function readFloat(string $bytes, int $offset = 0) : float{
        $result = unpack('gvalue', $bytes, $offset);
        $value = $result['value'] ?? null;
        if(!is_float($value)){
            throw new LogicException('Invalid float');
        }
        return $value;
    }

    private static function word(Mt19937 $random) : int{
        $word = $random->generate();
        return ord($word[0]) | (ord($word[1]) << 8) | (ord($word[2]) << 16) | (ord($word[3]) << 24);
    }
}
