<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\DeadBush;
use pocketmine\block\Dirt;
use pocketmine\block\DoubleTallGrass;
use pocketmine\block\Leaves;
use pocketmine\block\SnowLayer;
use pocketmine\block\TallGrass;
use pocketmine\block\Vine;
use pocketmine\block\utils\DirtType;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\BlockTransaction;
use Random\Engine\Mt19937;

/** Implements the simple oak tree feature from Helix worldgen. */
final class OakTreeGenerator{
    private function __construct(){}

    public static function generate(Block $sapling, int $seed) : ?BlockTransaction{
        $position = $sapling->getPosition();
        $world = $position->getWorld();
        $x = $position->getFloorX();
        $y = $position->getFloorY();
        $z = $position->getFloorZ();
        $random = new Mt19937($seed);
        $height = 4 + self::draw($random, 3);

        if(!$world->isInWorld($x - 2, $y - 1, $z - 2) || !$world->isInWorld($x + 2, $y + $height + 1, $z + 2)){
            return null;
        }
        for($chunkX = ($x - 2) >> 4; $chunkX <= (($x + 2) >> 4); ++$chunkX){
            for($chunkZ = ($z - 2) >> 4; $chunkZ <= (($z + 2) >> 4); ++$chunkZ){
                if(!$world->isChunkLoaded($chunkX, $chunkZ)){
                    return null;
                }
            }
        }
        $ground = $world->getBlockAt($x, $y - 1, $z);
        if(!$ground->hasTypeTag(BlockTypeTags::DIRT)){
            return null;
        }

        // Check the trunk volume before preparing any changes.
        for($level = 0; $level <= $height + 1; ++$level){
            $radius = $level === 0 ? 0 : ($level >= $height - 1 ? 2 : 1);
            for($bx = $x - $radius; $bx <= $x + $radius; ++$bx){
                for($bz = $z - $radius; $bz <= $z + $radius; ++$bz){
                    if($level === 0 && $bx === $x && $bz === $z){
                        continue;
                    }
                    $block = $world->getBlockAt($bx, $y + $level, $bz);
                    if(!self::canReplace($block) && !$block->hasTypeTag(BlockTypeTags::DIRT)){
                        return null;
                    }
                }
            }
        }

        $tree = new BlockTransaction($world);
        for($level = 0; $level < $height; ++$level){
            if($level === 0 || self::canReplace($world->getBlockAt($x, $y + $level, $z))){
                $tree->addBlockAt($x, $y + $level, $z, VanillaBlocks::OAK_LOG());
            }
        }

        // Helix's simple canopy is centered one block above the trunk's top.
        for($offset = -3; $offset <= 0; ++$offset){
            $radius = 1 - intdiv($offset, 2);
            $leafY = $y + $height + $offset;
            for($bx = $x - $radius; $bx <= $x + $radius; ++$bx){
                for($bz = $z - $radius; $bz <= $z + $radius; ++$bz){
                    if(abs($bx - $x) === $radius && abs($bz - $z) === $radius){
                        if($offset === 0 || self::draw($random, 2) === 0){
                            continue;
                        }
                    }
                    if(($bx !== $x || $bz !== $z || $leafY < $y || $leafY >= $y + $height) &&
                        self::canPlaceLeaf($world->getBlockAt($bx, $leafY, $bz))){
                        $tree->addBlockAt($bx, $leafY, $bz, VanillaBlocks::OAK_LEAVES());
                    }
                }
            }
        }

        if(!$ground instanceof Dirt || !in_array($ground->getDirtType(), [DirtType::NORMAL, DirtType::COARSE], true)){
            $tree->addBlockAt($x, $y - 1, $z, VanillaBlocks::DIRT());
        }
        return $tree;
    }

    private static function canReplace(Block $block) : bool{
        return $block->getTypeId() === BlockTypeIds::AIR || $block instanceof Leaves || $block instanceof SnowLayer;
    }

    private static function canPlaceLeaf(Block $block) : bool{
        return $block->getTypeId() === BlockTypeIds::AIR || $block instanceof Leaves ||
            $block instanceof TallGrass || $block instanceof DoubleTallGrass || $block instanceof DeadBush || $block instanceof Vine;
    }

    private static function draw(Mt19937 $random, int $bound) : int{
        $word = $random->generate();
        $value = ord($word[0]) | (ord($word[1]) << 8) | (ord($word[2]) << 16) | (ord($word[3]) << 24);
        return $value % $bound;
    }
}
