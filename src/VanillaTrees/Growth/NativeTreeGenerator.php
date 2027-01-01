<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Dirt;
use pocketmine\block\Leaves;
use pocketmine\block\Liquid;
use pocketmine\block\SnowLayer;
use pocketmine\block\Water;
use pocketmine\block\utils\DirtType;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/** Places a generated shape without changing the world until the transaction succeeds. */
final class NativeTreeGenerator{
    /** @var array<string,Block|null> */
    private array $blocks = [];

    public function __construct(private TreeShapeGenerator $shapes, private FeatureShapeGenerator $features,
        private \Closure $log, private bool $beeNests = true, private ?TreeLeafController $leafController = null){}

    private function block(string $species, string $kind, string $axis) : ?Block{
        $name = match($kind){
            'l' => (in_array($species, ['azalea', 'flowering_azalea'], true) ? 'oak' : $species) . '_log',
            'f' => $species . '_leaves', 'O' => 'oak_leaves',
            'a' => 'azalea_leaves', 'b' => 'azalea_leaves_flowered',
            'c' => 'red_poplar_leaves', 'o' => 'orange_poplar_leaves', 'y' => 'yellow_poplar_leaves',
            'r' => 'mangrove_roots', 'm' => 'muddy_mangrove_roots',
            'd' => 'dirt_with_roots', 'h' => 'hanging_roots', 'v' => 'vine',
            'p' => 'pink_petals', 'g' => 'moss_carpet', 's' => 'mangrove_propagule',
            'R' => 'red_mushroom', 'B' => 'brown_mushroom', 'S' => 'shelf_mushroom',
            'P' => 'pale_hanging_moss', 'H' => 'creaking_heart',
            default => null
        };
        if($name === null){ return null; }
        $key = "$name:$axis";
        if(array_key_exists($key, $this->blocks)){ return $this->blocks[$key] === null ? null : clone $this->blocks[$key]; }
        $tags = [];
        if($kind === 'l'){ $tags['pillar_axis'] = new StringTag($axis); }
        if($kind === 'm'){ $tags['pillar_axis'] = new StringTag('y'); }
        if(in_array($kind, ['f','O','a','b','c','o','y'], true)){
            $tags['persistent_bit'] = new ByteTag(0);
            $tags['update_bit'] = new ByteTag(0);
        }
        if($kind === 'v'){ $tags['vine_direction_bits'] = new IntTag(is_numeric($axis) ? (int) $axis : 1); }
        if($kind === 'S'){
            [$face,$growth] = array_pad(explode(':', $axis, 2), 2, '0');
            $tags['growth'] = new IntTag((int) $growth);
            $tags['minecraft:cardinal_direction'] = new StringTag($face);
        }
        if($kind === 'p'){
            $tags['growth'] = new IntTag(0);
            $tags['minecraft:cardinal_direction'] = new StringTag('south');
        }
        if($kind === 'P'){ $tags['tip'] = new ByteTag($axis === '1' ? 1 : 0); }
        if($kind === 'H'){
            $tags['pillar_axis'] = new StringTag($axis);
            $tags['natural'] = new ByteTag(1);
            $tags['creaking_heart_state'] = new StringTag('dormant');
        }
        if($kind === 's'){
            $tags['hanging'] = new ByteTag(1);
            $tags['propagule_stage'] = new IntTag(0);
        }
        try{
            $id = GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current("minecraft:$name", $tags));
            $this->blocks[$key] = RuntimeBlockStateRegistry::getInstance()->fromStateId($id);
            return clone $this->blocks[$key];
        }catch(Throwable $e){
            $this->blocks[$key] = null;
            ($this->log)("Unsupported tree block minecraft:$name: " . $e->getMessage());
            return null;
        }
    }

    /** Place a standing legacy feature while advancing the caller's random stream. */
    public function generateLegacyForestTree(World $world, int $x, int $y, int $z, string $feature,
        FeatureRandom $random) : ?BlockTransaction{
        [$species,$width]=match($feature){
            'oak','oak_vines','fancy_oak' => ['oak',1],
            'birch','super_birch' => ['birch',1],
            'spruce','spruce_vines','pine' => ['spruce',1],
            'jungle','jungle_bush' => ['jungle',1],
            'mega_jungle' => ['jungle',2],
            default => [null,0]
        };
        if($species===null){ return null; }
        $groundOk=$world->isInWorld($x,$y-1,$z) && $world->isChunkLoaded($x >> 4,$z >> 4);
        if($groundOk){
            $ground=$world->getBlockAt($x,$y-1,$z);
            $groundOk=TreeGrowthRules::supports($ground,$species) ||
                ($species==='jungle' && $ground->getTypeId()===BlockTypeIds::CLAY);
        }
        $through=static function(int $dx,int $dy,int $dz) use($world,$x,$y,$z,$groundOk) : bool{
            $bx=$x+$dx; $by=$y+$dy; $bz=$z+$dz;
            if(!$groundOk || $dy<0 || !$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return false; }
            $b=$world->getBlockAt($bx,$by,$bz);
            return $b->getTypeId()===BlockTypeIds::AIR || $b instanceof Leaves || $b instanceof SnowLayer ||
                $b->hasTypeTag(BlockTypeTags::DIRT);
        };
        $clearance=static function(int $height) use($world,$x,$y,$z,$groundOk,$width) : bool{
            if(!$groundOk){ return false; }
            return TreeFeatureClearance::allows($height,$width===2,
                static function(int $dx,int $dy,int $dz) use($world,$x,$y,$z) : bool{
                    $bx=$x+$dx; $by=$y+$dy; $bz=$z+$dz;
                    if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return false; }
                    $b=$world->getBlockAt($bx,$by,$bz);
                    return $b->getTypeId()===BlockTypeIds::AIR || $b instanceof Leaves || $b instanceof SnowLayer ||
                        $b->hasTypeTag(BlockTypeTags::DIRT) || $b->hasTypeTag(BlockTypeTags::MUD);
                });
        };
        $shape=LegacyForestFeatures::shape($feature,$random,$y,$clearance,$through);
        if(!$shape){ return null; }
        $tx=$this->placeShape($world,$x,$y,$z,$species,$shape,[],$feature==='fancy_oak');
        if($tx!==null){ $this->applyBase($world,$tx,$x,$y,$z,$width); }
        return $tx;
    }

    private function applyBase(World $world, BlockTransaction $tx, int $x, int $y, int $z, int $width) : void{
        for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
            $bx=$x+$dx; $bz=$z+$dz;
            if(!$world->isInWorld($bx,$y-1,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ continue; }
            $soil=$world->getBlockAt($bx,$y-1,$bz);
            if(!($soil instanceof Dirt && in_array($soil->getDirtType(),[DirtType::NORMAL,DirtType::COARSE],true))){
                $tx->addBlockAt($bx,$y-1,$bz,VanillaBlocks::DIRT());
            }
        }
    }

    /** @param list<array{int,int,int}> $saplings */
    public function generate(World $world, int $x, int $y, int $z, string $species, int $width, int $seed, array $saplings, bool $worldgen = false, ?int $featureOffset = null, ?bool $mangroveTall = null, bool $megaPine = false, bool $singlePine = false, ?string $poplarColor = null, bool $fancyOakFeature = false) : ?BlockTransaction{
        // The feature checks the soil at its origin. Each planted sapling
        // separately checks its own support when it receives a block update.
        if(!$world->isInWorld($x, $y - 1, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4)){ return null; }
        $ground = $world->getBlockAt($x, $y - 1, $z);
        if(!TreeGrowthRules::supports($ground, $species) && !($worldgen && $species === 'jungle' &&
            $ground->getTypeId() === BlockTypeIds::CLAY)){ return null; }
        if($mangroveTall !== null && ($species !== 'mangrove' || $width !== 1 || $featureOffset === null)){
            throw new \InvalidArgumentException('Invalid mangrove feature stream');
        }
        if($megaPine && ($species !== 'spruce' || $width !== 2 || $featureOffset === null)){
            throw new \InvalidArgumentException('Invalid mega pine feature stream');
        }
        if($singlePine && ($species !== 'spruce' || $width !== 1 || $featureOffset === null)){
            throw new \InvalidArgumentException('Invalid pine feature stream');
        }
        if($poplarColor !== null && ($species !== 'poplar' || $width !== 1 || $featureOffset === null || !in_array($poplarColor, ['c','o','y'], true))){
            throw new \InvalidArgumentException('Invalid poplar feature stream');
        }
        if($fancyOakFeature && (!$worldgen || $species !== 'oak' || $width !== 1 || $featureOffset === null)){
            throw new \InvalidArgumentException('Invalid fancy oak feature stream');
        }
        if($featureOffset !== null && !(($width === 1 && in_array($species, ['cherry','oak','birch','jungle','spruce','acacia','azalea','poplar'], true)) ||
            ($width === 2 && in_array($species, ['jungle','spruce'], true)) ||
            ($species === 'mangrove' && $width === 1 && $mangroveTall !== null) ||
            ($species === 'pale_oak' && $width === 2))){
            throw new \InvalidArgumentException('Unsupported feature stream variant');
        }
        if($worldgen && $featureOffset !== null && $species !== 'mangrove' && !$fancyOakFeature){
            $height = TreeFeatureClearance::height($singlePine ? 'pine' : $species, $width, $seed, $featureOffset);
            $mega = $width === 2 && in_array($species, ['jungle','spruce'], true);
            $allowed = static function(int $dx, int $dy, int $dz) use ($world, $x, $y, $z, $species) : bool{
                $bx = $x+$dx; $by = $y+$dy; $bz = $z+$dz;
                if(!$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return false; }
                $block = $world->getBlockAt($bx,$by,$bz);
                if(in_array($species, ['azalea','flowering_azalea'], true) &&
                    ($block->getTypeId() === BlockTypeIds::CLAY || $block instanceof Water)){ return true; }
                return $block->getTypeId() === BlockTypeIds::AIR || $block instanceof Leaves || $block instanceof SnowLayer || $block instanceof MossBlock ||
                    $block->hasTypeTag(BlockTypeTags::DIRT) || $block->hasTypeTag(BlockTypeTags::MUD);
            };
            if(!TreeFeatureClearance::allows($height, $mega, $allowed)){ return null; }
        }
        if($fancyOakFeature){
            $through = static function(int $dx, int $dy, int $dz) use ($world,$x,$y,$z) : bool{
                $bx=$x+$dx; $by=$y+$dy; $bz=$z+$dz;
                if($dy < 0 || !$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return false; }
                $block=$world->getBlockAt($bx,$by,$bz);
                return $block->getTypeId() === BlockTypeIds::AIR || $block instanceof Leaves ||
                    $block instanceof SnowLayer || $block->hasTypeTag(BlockTypeTags::DIRT);
            };
            $shape=FancyOakFeatureGenerator::generateWithRandom(new FeatureRandom($seed,$featureOffset),$through);
        }elseif($species === 'mangrove' && $width === 1){
            $random = new FeatureRandom($seed, $featureOffset ?? 0);
            $tall = $mangroveTall ?? ($random->between(0, 99) < 85);
            $shape = MangroveFeatureGenerator::generateWithRandom($random, $tall,
                $this->mangroveTerrain($world, $x, $y, $z)) ?? [];
        }elseif(!$worldgen && $featureOffset === null){
            $through = static function(int $dx, int $dy, int $dz) use ($world,$x,$y,$z,$saplings,$species) : bool{
                $bx = $x+$dx; $by = $y+$dy; $bz = $z+$dz;
                if($dy < 0 || !$world->isInWorld($bx,$by,$bz) || !$world->isChunkLoaded($bx >> 4,$bz >> 4)){ return false; }
                foreach($saplings as [$sx,$sy,$sz]){ if($bx === $sx && $by === $sy && $bz === $sz){ return true; } }
                $block = $world->getBlockAt($bx,$by,$bz);
                if(in_array($species, ['azalea','flowering_azalea'], true) &&
                    ($block->getTypeId() === BlockTypeIds::CLAY || $block instanceof Water)){ return true; }
                return $block->getTypeId() === BlockTypeIds::AIR || $block instanceof Leaves || $block instanceof SnowLayer ||
                    $block->hasTypeTag(BlockTypeTags::DIRT);
            };
            $shape = SaplingFeatureSelector::generate($species,$width,$seed,$y,$through);
            if($width === 2 && in_array($species, ['dark_oak','pale_oak'], true)){
                // A blocked side branch is skipped by the roofed trunk feature.
                $shape = array_values(array_filter($shape, static function(array $cell) use ($through) : bool{
                    [$dx,$dy,$dz,$kind] = $cell;
                    return $kind !== 'l' || ($dx >= 0 && $dx < 2 && $dz >= 0 && $dz < 2) ||
                        $through($dx,$dy,$dz);
                }));
            }
        }elseif($featureOffset === null){
            $shape = $this->generateShape($species, $width, $seed, $y);
        }elseif($singlePine){
            $shape = PineTreeFeatureGenerator::generate($seed, $featureOffset);
        }elseif($species === 'poplar' && $poplarColor !== null){
            $shape = PoplarFeatureGenerator::generate($seed, $featureOffset, $poplarColor);
        }elseif($width === 2 && in_array($species, ['jungle','spruce'], true)){
            $shape = MegaTreeFeatureGenerator::generate($species, $seed, $featureOffset, $y, $megaPine);
        }else{
            $shape = match($species){
                'acacia' => AcaciaFeatureGenerator::generate($seed, $featureOffset),
                'azalea' => AzaleaFeatureGenerator::generate($seed, $featureOffset),
                'cherry' => CherryFeatureGenerator::generate($seed, $featureOffset),
                'pale_oak' => RoofedFeatureGenerator::generate($seed, $featureOffset),
                default => SimpleTreeFeatureGenerator::generate($species, $seed, $featureOffset)
            };
        }
        if(!$shape){ return null; }
        if($worldgen && $species === 'pale_oak'){ $shape = PaleOakDecorations::apply($shape, $seed); }
        $fancyOak = $fancyOakFeature || ((!$worldgen || $featureOffset === null) && $species === 'oak' && $width === 1 &&
            (new FeatureRandom($seed))->between(0,9) === 9);
        $transaction = $this->placeShape($world, $x, $y, $z, $species, $shape, $saplings, $fancyOak);
        if($transaction !== null && !in_array($species, ['azalea','flowering_azalea','mangrove'], true) &&
            !($species === 'spruce' && $width === 2)){
            // Trunk features replace the surface under each trunk column with dirt,
            // retaining existing normal or coarse dirt.
            $this->applyBase($world,$transaction,$x,$y,$z,$width);
        }
        if($transaction !== null && !$worldgen && $this->beeNests){
            BeeNestDecoration::apply($world,$transaction,$x,$y,$z,$species,$seed);
        }
        if($transaction !== null && $worldgen && $species === 'pale_oak'){
            $this->addPaleMossPatch($world, $transaction, $x, $y, $z, $seed);
        }
        if($transaction !== null && $species === 'spruce' && $width === 2){
            $this->addMegaPodzolPatch($world, $transaction, $x, $y, $z, $seed, $featureOffset ?? 0, $shape);
        }
        return $transaction;
    }

    /** Read the original terrain without loading neighboring chunks synchronously. */
    private function mangroveTerrain(World $world, int $x, int $y, int $z) : \Closure{
        $cache = [];
        return static function(int $dx, int $dy, int $dz) use ($world, $x, $y, $z, &$cache) : string{
            $key = "$dx:$dy:$dz";
            if(isset($cache[$key])){ return $cache[$key]; }
            $bx = $x + $dx; $by = $y + $dy; $bz = $z + $dz;
            if(!$world->isInWorld($bx, $by, $bz) || !$world->isChunkLoaded($bx >> 4, $bz >> 4)){
                return $cache[$key] = 'blocked';
            }
            $block = $world->getBlockAt($bx, $by, $bz);
            $id = $block->getTypeId();
            return $cache[$key] = match(true){
                $id === BlockTypeIds::AIR => 'air',
                $id === BlockTypeIds::MUD => 'mud',
                in_array($id, [BlockTypeIds::MANGROVE_ROOTS, BlockTypeIds::MUDDY_MANGROVE_ROOTS], true) => 'root',
                $block->hasTypeTag(BlockTypeTags::DIRT), $id === BlockTypeIds::CLAY, $block instanceof MossBlock => 'soil',
                $block instanceof Water, $block instanceof Leaves, $block instanceof SnowLayer,
                $block instanceof MossCarpet, $block instanceof TreeSapling,
                $block->canBeReplaced() && !$block instanceof Liquid => 'free',
                default => 'blocked'
            };
        };
    }

    /**
     * Convert eligible ground around a giant spruce without overwriting its placed blocks.
     * @param list<array{int,int,int,string,string}> $shape
     */
    private function addMegaPodzolPatch(World $world, BlockTransaction $tx, int $x, int $y, int $z,
        int $seed, int $offset, array $shape) : void{
        $occupied = [];
        foreach($shape as [$dx,$dy,$dz]){ $occupied["$dx:$dy:$dz"] = true; }
        $changed = [];
        foreach(MegaTreeFeatureGenerator::podzolColumns($seed, $offset) as $i => [$dx,$dz]){
            $bx = $x + $dx; $bz = $z + $dz;
            if(!$world->isChunkLoaded($bx >> 4, $bz >> 4)){ continue; }
            $top = $i < 4 ? $y - 1 : $y + 1;
            $bottom = $i < 4 ? $y - 1 : $y - 4;
            for($by = $top; $by >= $bottom; --$by){
                if(!$world->isInWorld($bx, $by, $bz)){ continue; }
                $key = "$dx:" . ($by - $y) . ":$dz";
                if(isset($changed[$key])){ break; }
                if(isset($occupied[$key])){ continue; }
                $soil = $world->getBlockAt($bx, $by, $bz);
                if($i < 4){
                    $tx->addBlockAt($bx, $by, $bz, VanillaBlocks::PODZOL());
                    $changed[$key] = true;
                    break;
                }
                if($soil->getTypeId() === BlockTypeIds::PODZOL){ break; }
                if($soil->getTypeId() !== BlockTypeIds::GRASS && !($soil instanceof Dirt &&
                    in_array($soil->getDirtType(), [DirtType::NORMAL, DirtType::COARSE], true))){ continue; }
                $tx->addBlockAt($bx, $by, $bz, VanillaBlocks::PODZOL());
                $changed[$key] = true;
                break;
            }
        }
    }

    /**
     * Generate relative blocks before checking the surrounding world.
     * @return list<array{int,int,int,string,string}>
     */
    public function generateShape(string $species, int $width, int $seed, int $baseY = 0) : array{
        // Standing jungle features always have vines. Saplings use a separate
        // undecorated selector, so the world feature must enter the vine stream directly.
        if($species === 'jungle' && $width === 1){
            return SimpleTreeFeatureGenerator::generate('jungle',$seed,0,true);
        }
        // These standing selectors share the same choices as their sapling features.
        // Fallen trees and biome decorations are handled by the caller's feature pass.
        if(($width === 1 && in_array($species,['oak','spruce'],true)) ||
            ($width === 2 && $species === 'dark_oak')){
            return SaplingFeatureSelector::generate($species,$width,$seed,$baseY);
        }
        return $this->shapes->generate($species,$width,$seed,$baseY);
    }

    private function addPaleMossPatch(World $world, BlockTransaction $tx, int $x, int $y, int $z, int $seed) : void{
        $random = new Randomizer(new Mt19937(TreeShapeGenerator::seedAt($seed, 0, 0, 0, 'pale-patch')));
        $radius = $random->getInt(2, 4);
        $ground = GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current('minecraft:pale_moss_block', []));
        $block = RuntimeBlockStateRegistry::getInstance()->fromStateId($ground);
        for($dx = -$radius; $dx <= $radius; ++$dx){
            for($dz = -$radius; $dz <= $radius; ++$dz){
                if(abs($dx) === $radius && abs($dz) === $radius && $random->getInt(1, 4) === 1){ continue; }
                $bx = $x + $dx; $bz = $z + $dz;
                if(!$world->isChunkLoaded($bx >> 4, $bz >> 4)){ continue; }
                for($by = $y - 1; $by >= $y - 5; --$by){
                    if(!$world->isInWorld($bx, $by, $bz)){ continue; }
                    $soil = $world->getBlockAt($bx, $by, $bz);
                    if(!$soil->isSolid()){ continue; }
                    if($soil->hasTypeTag(BlockTypeTags::DIRT) || $soil instanceof MossBlock ||
                        $soil->getTypeId() === \pocketmine\block\BlockTypeIds::STONE){
                        $depth = $random->getInt(1, 2);
                        for($d = 0; $d < $depth; ++$d){
                            $under = $world->getBlockAt($bx, $by - $d, $bz);
                            if(!$under->hasTypeTag(BlockTypeTags::DIRT) && !$under instanceof MossBlock &&
                                $under->getTypeId() !== \pocketmine\block\BlockTypeIds::STONE){ break; }
                            $tx->addBlockAt($bx, $by - $d, $bz, clone $block);
                        }
                    }
                    break;
                }
            }
        }
    }

    public function generateFallen(World $world, int $x, int $y, int $z, string $species, int $seed) : ?BlockTransaction{
        $key = "fallen_$species";
        $logSpecies = $species === 'super_birch' ? 'birch' : $species;
        if(!$world->isInWorld($x, $y - 1, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4) ||
            !$world->getBlockAt($x, $y - 1, $z)->isSolid()){ return null; }
        return $this->placeShape($world, $x, $y, $z, $logSpecies, $this->features->generate($key, $seed), []);
    }

    public function generateWorldFeature(World $world, int $x, int $y, int $z, string $key, int $seed) : ?BlockTransaction{
        $species = match($key){
            'super_birch' => 'birch', 'swamp_oak' => 'oak', 'jungle_bush' => 'jungle', 'tall_mangrove' => 'mangrove',
            default => throw new \InvalidArgumentException("Unknown standing feature $key")
        };
        if(!$world->isInWorld($x, $y - 1, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4)){ return null; }
        $soil = $world->getBlockAt($x, $y - 1, $z);
        if(!TreeGrowthRules::supports($soil, $species) &&
            !($key === 'jungle_bush' && $soil->getTypeId() === \pocketmine\block\BlockTypeIds::CLAY)){ return null; }
        if($key === 'super_birch'){
            return $this->generateLegacyForestTree($world,$x,$y,$z,$key,new FeatureRandom($seed));
        }
        $shape = match($key){
            'jungle_bush' => LegacyForestFeatures::shape($key,new FeatureRandom($seed),$y),
            'tall_mangrove' => MangroveFeatureGenerator::generateWithRandom(new FeatureRandom($seed),true,
                $this->mangroveTerrain($world,$x,$y,$z)),
            default => $this->features->generate($key,$seed)
        };
        return $shape ? $this->placeShape($world,$x,$y,$z,$species,$shape,[]) : null;
    }

    /**
     * @param list<array{int,int,int,string,string}> $shape
     * @param list<array{int,int,int}> $saplings
     */
    private function placeShape(World $world, int $x, int $y, int $z, string $species, array $shape, array $saplings,
        bool $fancyOak = false) : ?BlockTransaction{
        $skip = [];
        foreach($saplings as [$sx, $sy, $sz]){ $skip["$sx:$sy:$sz"] = true; }
        $transaction = $this->leafController === null ? new BlockTransaction($world) : new TreePlacementTransaction($world, $this->leafController);
        foreach($saplings as [$sx, $sy, $sz]){ $transaction->addBlockAt($sx, $sy, $sz, VanillaBlocks::AIR()); }
        if(in_array($species, ['azalea', 'flowering_azalea'], true)){
            $transaction->addBlockAt($x, $y - 1, $z, VanillaBlocks::DIRT()->setDirtType(DirtType::ROOTED));
        }
        foreach($shape as [$dx, $dy, $dz, $kind, $axis]){
            $bx = $x + $dx; $by = $y + $dy; $bz = $z + $dz;
            $wood = $kind === 'l';
            $baseWood = $wood && $dy === 0 && $dx === 0 && $dz === 0;
            if(!$world->isInWorld($bx, $by, $bz) || !$world->isChunkLoaded($bx >> 4, $bz >> 4)){
                if($baseWood){ return null; }
                continue;
            }
            $key = "$bx:$by:$bz";
            $current = $world->getBlockAt($bx, $by, $bz);
            $water = in_array($species, ['mangrove','azalea','flowering_azalea'], true) && $current instanceof Water &&
                in_array($kind, ['l','r','m','f','a','b'], true);
            if($current instanceof Liquid && !$water){
                if($baseWood){ return null; }
                continue;
            }
            $soil = in_array($kind, ['r','m','d'], true) &&
                ($current->hasTypeTag(BlockTypeTags::DIRT) || $current->hasTypeTag(BlockTypeTags::MUD));
            $fancySoil = $fancyOak && $wood && $current->hasTypeTag(BlockTypeTags::DIRT);
            $replaceable = $water || isset($skip[$key]) || $current->canBeReplaced() || $current instanceof Leaves ||
                $current instanceof SnowLayer || $soil || $fancySoil;
            if(!$replaceable){
                // Branches outside the checked trunk volume stop at obstacles.
                if($baseWood){ return null; }
                continue;
            }
            $block = $this->block($species, $kind, $axis);
            if($block === null){
                if($wood || in_array($kind, ['f','O','a','b','c','o','y'], true)){ return null; }
                continue;
            }
            $transaction->addBlockAt($bx, $by, $bz, $block);
        }
        return $transaction;
    }
}
