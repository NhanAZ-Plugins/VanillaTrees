<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockTypeIds;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\IntTag;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;

/** Candidate cocoa scatter around the top of a jungle trunk. */
final class LegacyCocoaFeature{
    /**
     * $place(dx, dy, dz, age) receives offsets from the trunk top plus one.
     * The caller checks the destination and attachment and sets the direction.
     */
    public static function scatter(FeatureRandom $random, callable $place) : void{
        foreach([[-5,4],[-4,3]] as [$y,$denominator]){
            foreach([[0,1],[1,0],[2,0],[0,-1]] as [$x,$z]){
                if($random->between(0,$denominator-1)!==0){ continue; }
                $age=$random->between(0,2);
                $random->next(); // The single-block feature selects its only block.
                $place($x,$y,$z,$age);
            }
        }
    }

    /** Build a decoration transaction after the jungle tree has been applied. */
    public static function transaction(World $world, int $x, int $topY, int $z, FeatureRandom $random) : BlockTransaction{
        $tx=new BlockTransaction($world);
        $serializer=GlobalBlockStateHandlers::getSerializer();
        $deserializer=GlobalBlockStateHandlers::getDeserializer();
        self::scatter($random,static function(int $dx,int $dy,int $dz,int $age) use($world,$x,$topY,$z,$tx,$serializer,$deserializer) : void{
            $bx=$x+$dx; $by=$topY+$dy; $bz=$z+$dz;
            if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx>>4,$bz>>4)){ return; }
            $current=$world->getBlockAt($bx,$by,$bz);
            if($current->getTypeId()!==BlockTypeIds::AIR && !$current->canBeReplaced()){ return; }
            $direction=null;
            // Check the four sides in order. The last supporting log sets the facing.
            foreach([[0,-1,2],[1,0,3],[0,1,0],[-1,0,1]] as [$sx,$sz,$face]){
                $lx=$bx+$sx; $lz=$bz+$sz;
                if(!$world->isChunkLoaded($lx>>4,$lz>>4)){ continue; }
                $block=$world->getBlockAt($lx,$by,$lz);
                try{ $name=$serializer->serialize($block->getStateId())->getName(); }
                catch(\Throwable){ continue; }
                if($name==='minecraft:jungle_log'){ $direction=$face; }
            }
            if($direction===null){ return; }
            $state=$deserializer->deserialize(BlockStateData::current('minecraft:cocoa',[
                'age'=>new IntTag($age),'direction'=>new IntTag($direction)
            ]));
            $tx->addBlockAt($bx,$by,$bz,RuntimeBlockStateRegistry::getInstance()->fromStateId($state));
        });
        return $tx;
    }
}
