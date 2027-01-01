<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\VanillaBlocks;
use pocketmine\block\Leaves;
use pocketmine\block\Wood;
use pocketmine\event\world\ChunkLoadEvent;
use pocketmine\event\world\WorldLoadEvent;
use pocketmine\block\BlockToolType;
use pocketmine\block\utils\FortuneDropHelper;
use pocketmine\block\utils\LeavesType;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\LeavesDecayEvent;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\scheduler\ClosureTask;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\tile\TileFactory;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\IntTag;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\event\Listener;
use pocketmine\item\StringToItemParser;
use pocketmine\plugin\PluginBase;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use RuntimeException;

require_once __DIR__ . '/ClassLoader.php';
ClassLoader::register();

final class Main extends PluginBase implements Listener{
    private TreeGrower $grower;
    private TreeLeafStore $leafStore;
    private TreeLeafController $leafController;
    /** @var (\Closure(int):void)|null */
    private ?\Closure $workerStartHook = null;
    private MangroveLeaves $mangroveLeaves;
    /** @var array<string, TreeSapling> */
    private array $saplings = [];
    /** @var array<string, \pocketmine\block\Block> */
    private array $fungalPlants = [];

    public function getTreeGrower() : TreeGrower{ return $this->grower; }

    private function missingLeafSapling(Leaves $leaves) : ?string{
        return match($leaves->getLeavesType()){
            LeavesType::CHERRY => 'cherry_sapling',
            LeavesType::PALE_OAK => 'pale_oak_sapling',
            LeavesType::RED_POPLAR, LeavesType::ORANGE_POPLAR, LeavesType::YELLOW_POPLAR => 'poplar_sapling',
            default => null
        };
    }

    public function onLeafBreak(BlockBreakEvent $event) : void{
        $block = $event->getBlock();
        if($block instanceof Leaves || $block instanceof Wood){ $this->leafController->broken($block); }
        if(!$block instanceof Leaves || ($name = $this->missingLeafSapling($block)) === null){ return; }
        $item = $event->getItem();
        if(($item->getBlockToolType() & BlockToolType::SHEARS) !== 0 ||
            $item->hasEnchantment(VanillaEnchantments::SILK_TOUCH())){ return; }
        if(FortuneDropHelper::bonusChanceDivisor($item, 20, 4)){
            $drops = $event->getDrops();
            $sapling = StringToItemParser::getInstance()->parse($name);
            if($sapling !== null){ $drops[] = $sapling; $event->setDrops($drops); }
        }
    }

    public function onLeafDecay(LeavesDecayEvent $event) : void{
        $this->leafController->onDecay($event);
        $block = $event->getBlock();
        if(!$block instanceof Leaves || ($name = $this->missingLeafSapling($block)) === null){ return; }
        $pos = $block->getPosition();
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($event, $pos, $name) : void{
            if(!$pos->isValid()){ return; }
            $world = $pos->getWorld();
            if(!$event->isCancelled() && $world->getBlock($pos)->getTypeId() === \pocketmine\block\BlockTypeIds::AIR &&
                mt_rand(1, 20) === 1){
                $item = StringToItemParser::getInstance()->parse($name);
                if($item !== null){ $world->dropItem($pos->add(0.5, 0.5, 0.5), $item); }
            }
        }), 1);
    }

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $this->registerBeeNest();
        $this->registerMossBlocks();
        $this->registerShelfMushroom();
        $this->registerPaleDecorations();
        $this->registerMangroveLeaves();
        $resource = $this->getResource('models/native-tree-model.json.gz');
        if($resource === null){
            throw new RuntimeException('Missing native tree model');
        }
        try{
            $model = stream_get_contents($resource);
        }finally{
            fclose($resource);
        }
        if($model === false){
            throw new RuntimeException('Cannot read native tree model');
        }
        $log = fn(string $message) => $this->getLogger()->warning($message);
        $features = $this->getResource('models/native-feature-model.json.gz');
        if($features === null){ throw new RuntimeException('Missing native feature model'); }
        try{ $featureModel = stream_get_contents($features); }finally{ fclose($features); }
        if($featureModel === false){ throw new RuntimeException('Cannot read native feature model'); }
        $worldFeatures = $this->getResource('models/native-world-feature-model.json.gz');
        if($worldFeatures === null){ throw new RuntimeException('Missing world feature model'); }
        try{ $worldModel = stream_get_contents($worldFeatures); }finally{ fclose($worldFeatures); }
        if($worldModel === false){ throw new RuntimeException('Cannot read world feature model'); }
        $joint = $this->getResource('models/native-coherent-model.json.gz');
        if($joint === null){ throw new RuntimeException('Missing coherent tree model'); }
        try{ $jointModel = stream_get_contents($joint); }finally{ fclose($joint); }
        if($jointModel === false){ throw new RuntimeException('Cannot read coherent tree model'); }
        $this->leafStore = new TreeLeafStore($this->getDataFolder() . 'tree-leaves.sqlite3');
        $this->leafController = new TreeLeafController($this, $this->leafStore);
        $generator = new NativeTreeGenerator(new TreeShapeGenerator($model, $jointModel), new FeatureShapeGenerator($featureModel, $worldModel), $log,
            (bool) $this->getConfig()->getNested('tree-decorations.bee-nests',true), $this->leafController);
        $fungalResource = $this->getResource('models/native-fungal-model.json.gz');
        if($fungalResource === null){ throw new RuntimeException('Missing fungal model'); }
        try{ $fungalModel = stream_get_contents($fungalResource); }finally{ fclose($fungalResource); }
        if($fungalModel === false){ throw new RuntimeException('Cannot read fungal model'); }
        $fungi = new GiantFungalGrower($fungalModel);
        $this->grower = new TreeGrower($generator, $log, $fungi, new ChorusGrower());
        $this->registerFungalPlants($fungi);
        $this->registerSaplings();
        $payload = NetworkBlockMappingTask::capture();
        $pool = $this->getServer()->getAsyncPool();
        $this->workerStartHook = static function(int $workerId) use ($pool, $payload) : void{
            $pool->submitTaskToWorker(new NetworkBlockMappingTask($payload), $workerId);
        };
        $pool->addWorkerStartHook($this->workerStartHook);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
    }

    protected function onDisable() : void{
        if($this->workerStartHook !== null){
            $this->getServer()->getAsyncPool()->removeWorkerStartHook($this->workerStartHook);
            $this->workerStartHook = null;
        }
        if(isset($this->leafStore)){ $this->leafStore->close(); }
    }

    public function onChunkLoad(ChunkLoadEvent $event) : void{
        $this->leafController->chunkLoaded($event->getWorld(),$event->getChunkX(),$event->getChunkZ());
    }

    public function onWorldLoad(WorldLoadEvent $event) : void{
        $this->leafController->resume($event->getWorld());
    }

    private function registerBeeNest() : void{
        $deserializer = GlobalBlockStateHandlers::getDeserializer();
        try{
            // Another plugin may already provide this block.
            $deserializer->deserialize(BlockStateData::current('minecraft:bee_nest',[
                'direction' => new IntTag(0), 'honey_level' => new IntTag(0)
            ]));
            return;
        }catch(\Throwable){}
        $tiles = TileFactory::getInstance();
        if(!$tiles->isRegistered(BeeNestTile::class)){ $tiles->register(BeeNestTile::class,['Beehive','minecraft:beehive']); }
        $block = new BeeNest(new BlockIdentifier(BlockTypeIds::newId(),BeeNestTile::class), 'Bee Nest',
            new BlockTypeInfo(BlockBreakInfo::axe(0.3)));
        RuntimeBlockStateRegistry::getInstance()->register($block);
        GlobalBlockStateHandlers::getSerializer()->map($block,fn(BeeNest $b) =>
            BlockStateWriter::create('minecraft:bee_nest')->writeLegacyHorizontalFacing($b->getFacing())
                ->writeInt('honey_level',$b->getHoneyLevel()));
        $deserializer->map('minecraft:bee_nest',fn(BlockStateReader $r) =>
            (clone $block)->setFacing($r->readLegacyHorizontalFacing())->setHoneyLevel($r->readBoundedInt('honey_level',0,5)));
        $parser = StringToItemParser::getInstance();
        if($parser->parse('bee_nest') === null){ $parser->registerBlock('bee_nest',fn() => clone $block); }
        else{ $parser->override('bee_nest',fn() => (clone $block)->asItem()); }
    }

    private function registerFungalPlants(GiantFungalGrower $grower) : void{
        $registry = RuntimeBlockStateRegistry::getInstance();
        $serializer = GlobalBlockStateHandlers::getSerializer();
        $deserializer = GlobalBlockStateHandlers::getDeserializer();
        $parser = StringToItemParser::getInstance();
        $native = [
            'crimson_fungus' => VanillaBlocks::CRIMSON_FUNGUS(), 'warped_fungus' => VanillaBlocks::WARPED_FUNGUS(),
            'red_mushroom' => VanillaBlocks::RED_MUSHROOM(), 'brown_mushroom' => VanillaBlocks::BROWN_MUSHROOM()
        ];
        foreach($native as $name => $original){
            $info = new BlockTypeInfo($original->getBreakInfo());
            if($name === 'crimson_fungus' || $name === 'warped_fungus'){
                $crimson = $name === 'crimson_fungus';
                $block = new GiantFungus(new BlockIdentifier(BlockTypeIds::newId()), $original->getName(), $info,
                    $crimson ? BlockTypeIds::CRIMSON_NYLIUM : BlockTypeIds::WARPED_NYLIUM,
                    $crimson ? \pocketmine\world\generator\object\TreeType::CRIMSON : \pocketmine\world\generator\object\TreeType::WARPED,
                    $name, $grower);
            }else{
                $block = new GiantMushroom(new BlockIdentifier(BlockTypeIds::newId()), $original->getName(), $info, $name, $grower);
            }
            $registry->register($block);
            $serializer->map($block, fn() => BlockStateWriter::create("minecraft:$name"));
            $deserializer->map("minecraft:$name", fn() => clone $block);
            $parser->override($name, fn() => (clone $block)->asItem());
            $this->fungalPlants[$name] = $block;
        }
    }

    private function registerMangroveLeaves() : void{
        $native = VanillaBlocks::MANGROVE_LEAVES();
        $block = new MangroveLeaves(new BlockIdentifier(BlockTypeIds::newId()), 'Mangrove Leaves',
            new BlockTypeInfo($native->getBreakInfo()), LeavesType::MANGROVE);
        RuntimeBlockStateRegistry::getInstance()->register($block);
        GlobalBlockStateHandlers::getSerializer()->map($block, fn(MangroveLeaves $b) =>
            BlockStateWriter::create('minecraft:mangrove_leaves')->writeBool('persistent_bit', $b->isNoDecay())
                ->writeBool('update_bit', $b->isCheckDecay()));
        GlobalBlockStateHandlers::getDeserializer()->map('minecraft:mangrove_leaves', fn(BlockStateReader $r) =>
            (clone $block)->setNoDecay($r->readBool('persistent_bit'))->setCheckDecay($r->readBool('update_bit')));
        StringToItemParser::getInstance()->override('mangrove_leaves', fn() => (clone $block)->asItem());
        $this->mangroveLeaves = $block;
    }

    private function registerPaleDecorations() : void{
        $registry = RuntimeBlockStateRegistry::getInstance();
        $serializer = GlobalBlockStateHandlers::getSerializer();
        $deserializer = GlobalBlockStateHandlers::getDeserializer();
        $parser = StringToItemParser::getInstance();
        $moss = new PaleHangingMoss(new BlockIdentifier(BlockTypeIds::newId()), 'Pale Hanging Moss',
            new BlockTypeInfo(BlockBreakInfo::instant()));
        $heart = new CreakingHeart(new BlockIdentifier(BlockTypeIds::newId()), 'Creaking Heart',
            new BlockTypeInfo(BlockBreakInfo::axe(10.0)));
        $registry->register($moss);
        $registry->register($heart);
        $serializer->map($moss, fn(PaleHangingMoss $b) => BlockStateWriter::create('minecraft:pale_hanging_moss')->writeBool('tip', $b->isTip()));
        $deserializer->map('minecraft:pale_hanging_moss', fn(BlockStateReader $r) => (clone $moss)->withTip($r->readBool('tip')));
        $serializer->map($heart, function(CreakingHeart $b) : BlockStateWriter{
            $axis = match($b->getAxis()){ \pocketmine\math\Axis::X => 'x', \pocketmine\math\Axis::Z => 'z', default => 'y' };
            return BlockStateWriter::create('minecraft:creaking_heart')->writeString('pillar_axis', $axis)
                ->writeBool('natural', $b->isNatural())
                ->writeString('creaking_heart_state', $b->stateName());
        });
        $deserializer->map('minecraft:creaking_heart', function(BlockStateReader $r) use ($heart) : CreakingHeart{
            try{ $r->ignored('active'); }catch(\pocketmine\data\bedrock\block\BlockStateDeserializeException){ }
            return (clone $heart)->withState($r->readString('pillar_axis'), $r->readBool('natural'), $r->readString('creaking_heart_state'));
        });
        foreach(['pale_hanging_moss' => $moss, 'creaking_heart' => $heart] as $name => $block){
            $factory = fn() => clone $block;
            if($parser->parse($name) === null){ $parser->registerBlock($name, $factory); }
            else{ $parser->override($name, fn() => $factory()->asItem()); }
        }
    }

    private function registerShelfMushroom() : void{
        $block = new ShelfMushroom(new BlockIdentifier(BlockTypeIds::newId()), 'Shelf Mushroom',
            new BlockTypeInfo(\pocketmine\block\BlockBreakInfo::instant()));
        RuntimeBlockStateRegistry::getInstance()->register($block);
        GlobalBlockStateHandlers::getSerializer()->map($block, fn(ShelfMushroom $b) =>
            BlockStateWriter::create('minecraft:shelf_mushroom')->writeInt('growth', $b->growth())
                ->writeString('minecraft:cardinal_direction', $b->faceName()));
        GlobalBlockStateHandlers::getDeserializer()->map('minecraft:shelf_mushroom', fn(BlockStateReader $r) =>
            (clone $block)->withState($r->readString('minecraft:cardinal_direction'), $r->readBoundedInt('growth', 0, 1)));
        $parser = StringToItemParser::getInstance();
        $factory = fn() => clone $block;
        if($parser->parse('shelf_mushroom') === null){ $parser->registerBlock('shelf_mushroom', $factory); }
        else{ $parser->override('shelf_mushroom', fn() => $factory()->asItem()); }
    }

    private function registerMossBlocks() : void{
        $registry = RuntimeBlockStateRegistry::getInstance();
        $serializer = GlobalBlockStateHandlers::getSerializer();
        $deserializer = GlobalBlockStateHandlers::getDeserializer();
        $parser = StringToItemParser::getInstance();
        foreach(['moss_block' => false, 'pale_moss_block' => true] as $name => $pale){
            $block = new MossBlock(new BlockIdentifier(BlockTypeIds::newId()),
                $pale ? 'Pale Moss Block' : 'Moss Block',
                new BlockTypeInfo(\pocketmine\block\BlockBreakInfo::shovel(0.1), [\pocketmine\block\BlockTypeTags::DIRT]), $pale);
            $registry->register($block);
            $serializer->map($block, fn(MossBlock $b) => BlockStateWriter::create("minecraft:$name"));
            $deserializer->map("minecraft:$name", fn(BlockStateReader $r) => clone $block);
            $factory = fn() => clone $block;
            if($parser->parse($name) === null){ $parser->registerBlock($name, $factory); }
            else{ $parser->override($name, fn() => $factory()->asItem()); }
        }
        foreach(['moss_carpet'] as $name){
            $block = new MossCarpet(new BlockIdentifier(BlockTypeIds::newId()), ucwords(str_replace('_', ' ', $name)),
                new BlockTypeInfo(\pocketmine\block\BlockBreakInfo::instant()));
            $registry->register($block);
            $serializer->map($block, fn(MossCarpet $b) => BlockStateWriter::create("minecraft:$name"));
            $deserializer->map("minecraft:$name", fn(BlockStateReader $r) => clone $block);
            $factory = fn() => clone $block;
            if($parser->parse($name) === null){ $parser->registerBlock($name, $factory); }
            else{ $parser->override($name, fn() => $factory()->asItem()); }
        }
        $pale = new PaleMossCarpet(new BlockIdentifier(BlockTypeIds::newId()), 'Pale Moss Carpet',
            new BlockTypeInfo(BlockBreakInfo::instant()));
        $registry->register($pale);
        $serializer->map($pale, function(PaleMossCarpet $b) : BlockStateWriter{
            $writer = BlockStateWriter::create('minecraft:pale_moss_carpet')->writeBool('upper_block_bit', $b->isUpper());
            foreach($b->sideStates() as $side => $value){ $writer->writeString("pale_moss_carpet_side_$side", $value); }
            return $writer;
        });
        $deserializer->map('minecraft:pale_moss_carpet', function(BlockStateReader $r) use ($pale) : PaleMossCarpet{
            $sides = [];
            foreach(['east','north','south','west'] as $side){ $sides[$side] = $r->readString("pale_moss_carpet_side_$side"); }
            return (clone $pale)->withState($sides, $r->readBool('upper_block_bit'));
        });
        $factory = fn() => clone $pale;
        if($parser->parse('pale_moss_carpet') === null){ $parser->registerBlock('pale_moss_carpet', $factory); }
        else{ $parser->override('pale_moss_carpet', fn() => $factory()->asItem()); }
    }

    private function registerSaplings() : void{
        $registry = RuntimeBlockStateRegistry::getInstance();
        $serializer = GlobalBlockStateHandlers::getSerializer();
        $deserializer = GlobalBlockStateHandlers::getDeserializer();
        $parser = StringToItemParser::getInstance();
        $boneMealParticles = (bool) $this->getConfig()->getNested('effects.bone-meal-particles', true);
        foreach(TreeGrower::SPECIES as $species){
            $azalea = in_array($species, ['azalea', 'flowering_azalea'], true);
            $name = $azalea ? $species : ($species === 'mangrove' ? 'mangrove_propagule' : $species . '_sapling');
            $display = ucwords(str_replace('_', ' ', $species)) . ($azalea ? '' : ($species === 'mangrove' ? ' Propagule' : ' Sapling'));
            $block = new TreeSapling(
                new BlockIdentifier(BlockTypeIds::newId()), $display,
                new BlockTypeInfo(BlockBreakInfo::instant()), $species, $this->grower, $boneMealParticles
            );
            $registry->register($block);
            $this->saplings[$species] = $block;
            if($species === 'mangrove'){
                $serializer->map($block, fn(TreeSapling $b) => BlockStateWriter::create("minecraft:$name")
                    ->writeBool('hanging', $b->isHanging())->writeInt('propagule_stage', $b->getStage()));
                $deserializer->map("minecraft:$name", fn(BlockStateReader $r) => (clone $block)
                    ->setHanging($r->readBool('hanging'))->setStage($r->readBoundedInt('propagule_stage', 0, 4)));
            }elseif($azalea){
                $serializer->map($block, fn(TreeSapling $b) => BlockStateWriter::create("minecraft:$name"));
                $deserializer->map("minecraft:$name", fn(BlockStateReader $r) => clone $block);
            }else{
                $serializer->map($block, fn(TreeSapling $b) => BlockStateWriter::create("minecraft:$name")
                    ->writeBool('age_bit', $b->isReady()));
                $deserializer->map("minecraft:$name", fn(BlockStateReader $r) => (clone $block)->setReady($r->readBool('age_bit')));
            }
            $factory = fn() => clone $block;
            if($parser->parse($name) === null){
                $parser->registerBlock($name, $factory);
            }else{
                $parser->override($name, fn() => $factory()->asItem());
            }
        }
    }

    /** @priority HIGHEST */
    public function onPlace(BlockPlaceEvent $event) : void{
        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            if($block instanceof Leaves || $block instanceof Wood){
                $this->leafController->changed($event->getPlayer()->getWorld(),$x,$y,$z,false);
            }
            if($block instanceof GiantFungus || $block instanceof GiantMushroom){ continue; }
            foreach(['crimson_fungus' => VanillaBlocks::CRIMSON_FUNGUS(), 'warped_fungus' => VanillaBlocks::WARPED_FUNGUS(),
                'red_mushroom' => VanillaBlocks::RED_MUSHROOM(), 'brown_mushroom' => VanillaBlocks::BROWN_MUSHROOM()] as $name => $native){
                if($block->hasSameTypeId($native)){
                    $event->getTransaction()->addBlockAt($x, $y, $z, clone $this->fungalPlants[$name]);
                    continue 2;
                }
            }
            if($block instanceof TreeSapling){ continue; }
            if($block instanceof Leaves && !$block instanceof MangroveLeaves && $block->getLeavesType() === LeavesType::MANGROVE){
                $event->getTransaction()->addBlockAt($x, $y, $z, (clone $this->mangroveLeaves)
                    ->setNoDecay(true)->setCheckDecay(false));
                continue;
            }
            $species = TreeGrower::nativeSpecies($block);
            if($species !== null){
                $event->getTransaction()->addBlockAt($x, $y, $z, clone $this->saplings[$species]);
            }
        }
    }

    /** @priority HIGHEST */
    public function onStructureGrow(StructureGrowEvent $event) : void{
        $sapling = $event->getBlock();
        if($sapling instanceof TreeSapling){ return; }
        if(!$sapling->hasSameTypeId(VanillaBlocks::OAK_SAPLING())){
            $species = TreeGrower::nativeSpecies($sapling);
            if($species !== null){
                $tree = $this->grower->generate($sapling, $species);
                if($tree === null){ $event->cancel(); return; }
                $this->replaceTransaction($event, $tree);
            }
            return;
        }

        $tree = $this->grower->generate($sapling, 'oak');
        if($tree === null){
            $event->cancel();
            return;
        }

        $this->replaceTransaction($event, $tree);
    }

    private function replaceTransaction(StructureGrowEvent $event, \pocketmine\world\BlockTransaction $tree) : void{
        $world = $event->getBlock()->getPosition()->getWorld();
        $transaction = $event->getTransaction();
        // Remove the server's proposed tree while retaining its growth event and item handling.
        foreach($transaction->getBlocks() as [$x, $y, $z, $_]){
            $transaction->addBlockAt($x, $y, $z, $world->getBlockAt($x, $y, $z));
        }
        foreach($tree->getBlocks() as [$x, $y, $z, $block]){
            $transaction->addBlockAt($x, $y, $z, $block);
        }
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($event,$world,$tree) : void{
            if(!$event->isCancelled() && $world->isLoaded()){ $this->leafController->record($world,$tree); }
        }), 1);
    }
}
