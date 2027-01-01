<?php
declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Flower;
use pocketmine\block\Leaves;
use pocketmine\block\Wood;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\BiomeIds;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;

/** Optional bee nest decoration for trees grown from saplings and propagules. */
final class BeeNestDecoration{
    private const FACES = [Facing::NORTH,Facing::SOUTH,Facing::WEST,Facing::EAST];
    private const FLOWERS = ['minecraft:cherry_leaves',
        'minecraft:spore_blossom','minecraft:pink_petals','minecraft:chorus_flower'];

    private static function flowerNearby(World $world, int $x, int $y, int $z) : bool{
        for($dx=-2;$dx<=2;++$dx) for($dz=-2;$dz<=2;++$dz){
            $bx=$x+$dx; $by=$y; $bz=$z+$dz;
            if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx>>4,$bz>>4)){ continue; }
            $block=$world->getBlockAt($bx,$by,$bz);
            if($block instanceof Flower){ return true; }
            if($block->getTypeId() === BlockTypeIds::AIR){ continue; }
            try{
                $name=GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName();
                if(in_array($name,self::FLOWERS,true)){ return true; }
            }catch(\Throwable){}
        }
        return false;
    }

    public static function apply(World $world, BlockTransaction $tx, int $x, int $y, int $z, string $species, int $seed) : void{
        if(!in_array($species,['oak','birch','cherry','mangrove'],true)){ return; }
        $random=new FeatureRandom($seed ^ 0x6b4e291d);
        if($random->between(0,99) >= ($species === 'mangrove' ? 1 : 5)){ return; }
        // Bedrock oak in plains can have a nest without a nearby flower.
        $plainsOak=$species === 'oak' && $world->getBiomeId($x,$y,$z) === BiomeIds::PLAINS;
        if($species !== 'mangrove' && !$plainsOak && !self::flowerNearby($world,$x,$y,$z)){ return; }
        $placed=[]; $logs=[];
        $top=$y;
        foreach($tx->getBlocks() as [$bx,$by,$bz,$block]){
            $placed["$bx:$by:$bz"]=$block;
            if($block instanceof Wood && $block->getAxis() === Axis::Y){
                $logs[]=[$bx,$by,$bz]; $top=max($top,$by);
            }
        }
        $candidates=[];
        foreach($logs as [$bx,$by,$bz]){
            if($by < $y || $by > $top-($species === 'cherry' ? 2 : 3)){ continue; }
            foreach(self::FACES as $face){
                [$dx,$dy,$dz]=Facing::OFFSET[$face];
                $nx=$bx+$dx; $ny=$by+$dy; $nz=$bz+$dz;
                if(isset($placed["$nx:$ny:$nz"]) || !$world->isInWorld($nx,$ny,$nz) ||
                    !$world->isChunkLoaded($nx>>4,$nz>>4) ||
                    $world->getBlockAt($nx,$ny,$nz)->getTypeId() !== BlockTypeIds::AIR){ continue; }
                $candidates[]=[$nx,$ny,$nz,$face];
            }
        }
        if(!$candidates){ return; }
        [$nx,$ny,$nz,$face]=$candidates[$random->between(0,count($candidates)-1)];
        $name=match($face){Facing::NORTH=>'north',Facing::SOUTH=>'south',Facing::WEST=>'west',default=>'east'};
        $legacy=match($name){'south'=>0,'west'=>1,'north'=>2,default=>3};
        $state=GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current('minecraft:bee_nest',[
            'direction'=>new \pocketmine\nbt\tag\IntTag($legacy),'honey_level'=>new \pocketmine\nbt\tag\IntTag(0)
        ]));
        $tx->addBlockAt($nx,$ny,$nz,\pocketmine\block\RuntimeBlockStateRegistry::getInstance()->fromStateId($state));
    }
}
