<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/** Places BDS-derived giant fungus and mushroom shapes. */
final class GiantFungalGrower{
    private array $templates;
    private array $blocks = [];

    public function __construct(string $compressed){
        $data = gzdecode($compressed);
        if($data === false){ throw new RuntimeException('Invalid fungal model'); }
        $model = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        if(($model['schema'] ?? null) !== 1){ throw new RuntimeException('Unsupported fungal model'); }
        $this->templates = $model['templates'];
    }

    private function block(string $name, array $states) : Block{
        $key = $name . json_encode($states, JSON_THROW_ON_ERROR);
        if(isset($this->blocks[$key])){ return clone $this->blocks[$key]; }
        $tags = [];
        foreach($states as $state => $value){
            $tags[$state] = match(true){
                is_bool($value) => new ByteTag((int) $value),
                is_int($value) => new IntTag($value),
                is_string($value) => new StringTag($value),
                default => throw new RuntimeException("Invalid state $state")
            };
        }
        $id = GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current("minecraft:$name", $tags));
        $this->blocks[$key] = RuntimeBlockStateRegistry::getInstance()->fromStateId($id);
        return clone $this->blocks[$key];
    }

    public static function supports(Block $soil, string $kind) : bool{
        return match($kind){
            'crimson_fungus' => $soil->getTypeId() === BlockTypeIds::CRIMSON_NYLIUM,
            'warped_fungus' => $soil->getTypeId() === BlockTypeIds::WARPED_NYLIUM,
            'red_mushroom', 'brown_mushroom' => $soil instanceof \pocketmine\block\Dirt ||
                in_array($soil->getTypeId(), [BlockTypeIds::GRASS, BlockTypeIds::MYCELIUM, BlockTypeIds::PODZOL,
                    BlockTypeIds::CRIMSON_NYLIUM, BlockTypeIds::WARPED_NYLIUM], true),
            default => false
        };
    }

    public static function supportsFungusPlant(Block $soil) : bool{
        return $soil instanceof \pocketmine\block\Dirt || $soil instanceof MossBlock ||
            $soil->hasTypeTag(\pocketmine\block\BlockTypeTags::MUD) ||
            $soil->hasTypeTag(\pocketmine\block\BlockTypeTags::NYLIUM) ||
            in_array($soil->getTypeId(), [BlockTypeIds::GRASS, BlockTypeIds::MYCELIUM, BlockTypeIds::PODZOL,
                BlockTypeIds::FARMLAND, BlockTypeIds::CRIMSON_NYLIUM, BlockTypeIds::WARPED_NYLIUM, BlockTypeIds::SOUL_SOIL], true);
    }

    /** Construct the six BDS-observed forms from their height and cap geometry. */
    public static function mushroomShape(string $kind, int $height) : array{
        if(!in_array($kind, ['red_mushroom', 'brown_mushroom'], true) || !in_array($height, [5,6,7,9,11,13], true)){
            throw new \InvalidArgumentException('Invalid huge mushroom');
        }
        $shape = [];
        for($y=0; $y<$height-1; ++$y){ $shape[] = [0,$y,0,'mushroom_stem',['huge_mushroom_bits'=>10]]; }
        $cap = $kind . '_block';
        $layers = $kind === 'red_mushroom' ? range($height-4, $height-1) : [$height-1];
        foreach($layers as $y){
            $r = $kind === 'brown_mushroom' ? 3 : ($y === $height-1 ? 1 : 2);
            for($x=-$r; $x<=$r; ++$x) for($z=-$r; $z<=$r; ++$z){
                if($r > 1 && abs($x) === $r && abs($z) === $r){ continue; }
                if($kind === 'red_mushroom' && $y !== $height-1 && max(abs($x),abs($z)) !== $r){ continue; }
                $bits = 5;
                if($r === 1){ $bits = ($z+1)*3 + $x+2; }
                elseif($z === -$r){ $bits = $x === 1-$r ? 1 : ($x === $r-1 ? 3 : 2); }
                elseif($z === $r){ $bits = $x === 1-$r ? 7 : ($x === $r-1 ? 9 : 8); }
                elseif($x === -$r){ $bits = $z === 1-$r ? 1 : ($z === $r-1 ? 7 : 4); }
                elseif($x === $r){ $bits = $z === 1-$r ? 3 : ($z === $r-1 ? 9 : 6); }
                $shape[] = [$x,$y,$z,$cap,['huge_mushroom_bits'=>$bits]];
            }
        }
        return $shape;
    }

    /** The caller supplies a loaded world and a deterministic seed for world placement. */
    public function generate(World $world, int $x, int $y, int $z, string $kind, int $seed, bool $plant = false) : ?BlockTransaction{
        $pool = $this->templates[$kind] ?? throw new \InvalidArgumentException("Unknown fungal feature $kind");
        if(!$world->isInWorld($x, $y - 1, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4) ||
            !self::supports($world->getBlockAt($x, $y - 1, $z), $kind)){ return null; }
        if(!$plant && !$world->getBlockAt($x, $y, $z)->canBeReplaced()){ return null; }
        $random = new Randomizer(new Mt19937($seed));
        if(str_ends_with($kind, '_mushroom')){
            $height = $random->getInt(5,7);
            if($random->getInt(1,12) === 1){ $height = 2*$height-1; }
            // BDS checks the crown volume, including empty corners and the space above it.
            $clearance = $height + ($kind === 'brown_mushroom' ? 1 : 0);
            for($dy=1; $dy<=$clearance; ++$dy){
                $radius = $dy <= 3 ? 0 : 3;
                for($dx=-$radius; $dx<=$radius; ++$dx) for($dz=-$radius; $dz<=$radius; ++$dz){
                    $bx=$x+$dx; $by=$y+$dy; $bz=$z+$dz;
                    if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return null; }
                    $block = $world->getBlockAt($bx,$by,$bz);
                    if(!$block->canBeReplaced() && !$block instanceof \pocketmine\block\Leaves){ return null; }
                }
            }
            $shape = self::mushroomShape($kind, $height);
        }else{
            $shape = $pool[$random->getInt(0, count($pool) - 1)];
        }
        $tx = new BlockTransaction($world);
        foreach($shape as [$dx,$dy,$dz,$name,$states]){
            $bx = $x + $dx; $by = $y + $dy; $bz = $z + $dz;
            if(!$world->isInWorld($bx, $by, $bz) || !$world->isChunkLoaded($bx >> 4, $bz >> 4)){ return null; }
            $current = $world->getBlockAt($bx, $by, $bz);
            if(!($plant && $dx === 0 && $dy === 0 && $dz === 0) && !$current->canBeReplaced() &&
                !$current instanceof \pocketmine\block\Leaves){
                // Huge fungi leave solid obstacles intact.
                if(str_ends_with($kind, '_fungus')){ continue; }
                return null;
            }
            $tx->addBlockAt($bx, $by, $bz, $this->block($name, $states));
        }
        return $tx;
    }
}
