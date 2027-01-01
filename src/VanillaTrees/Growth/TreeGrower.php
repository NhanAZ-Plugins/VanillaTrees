<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use Throwable;

final class TreeGrower{
    public const SPECIES = [
        'oak', 'spruce', 'birch', 'jungle', 'acacia', 'dark_oak',
        'cherry', 'pale_oak', 'poplar', 'mangrove', 'azalea', 'flowering_azalea'
    ];

    public function __construct(private NativeTreeGenerator $generator, private \Closure $log,
        private GiantFungalGrower $fungi, private ChorusGrower $chorus){}

    public static function nativeSpecies(Block $block) : ?string{
        foreach([
            'oak' => VanillaBlocks::OAK_SAPLING(),
            'spruce' => VanillaBlocks::SPRUCE_SAPLING(),
            'birch' => VanillaBlocks::BIRCH_SAPLING(),
            'jungle' => VanillaBlocks::JUNGLE_SAPLING(),
            'acacia' => VanillaBlocks::ACACIA_SAPLING(),
            'dark_oak' => VanillaBlocks::DARK_OAK_SAPLING(),
            'azalea' => VanillaBlocks::AZALEA(),
            'flowering_azalea' => VanillaBlocks::FLOWERING_AZALEA()
        ] as $species => $native){
            if($block->hasSameTypeId($native)){ return $species; }
        }
        return null;
    }

    private static function matches(World $world, int $x, int $y, int $z, string $species) : bool{
        if(!$world->isInWorld($x, $y, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4)){ return false; }
        $block = $world->getBlockAt($x, $y, $z);
        return $block instanceof TreeSapling ? $block->species() === $species : self::nativeSpecies($block) === $species;
    }

    /** @return ?array{int,int,list<array{int,int,int}>} */
    private static function findGroup(World $world, int $x, int $y, int $z, string $species) : ?array{
        foreach([0,-1] as $dx){
            foreach([0,-1] as $dz){
                $group = [];
                for($gx = $x + $dx; $gx <= $x + $dx + 1; ++$gx){
                    for($gz = $z + $dz; $gz <= $z + $dz + 1; ++$gz){
                        if(!self::matches($world, $gx, $y, $gz, $species)){ continue 3; }
                        $group[] = [$gx, $y, $gz];
                    }
                }
                return [$x + $dx, $z + $dz, $group];
            }
        }
        return null;
    }

    public function canAdvance(TreeSapling $sapling) : bool{
        $species = $sapling->species();
        if(!in_array($species, ['dark_oak','pale_oak'], true)){ return true; }
        $pos = $sapling->getPosition();
        return self::findGroup($pos->getWorld(), $pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ(), $species) !== null;
    }

    public function generate(Block $sapling, string $species, ?int $seed = null) : ?BlockTransaction{
        $pos = $sapling->getPosition();
        $world = $pos->getWorld();
        $x = $pos->getFloorX();
        $y = $pos->getFloorY();
        $z = $pos->getFloorZ();
        $removed = [[$x, $y, $z]];
        $large = false;
        if(in_array($species, ['spruce', 'jungle', 'dark_oak', 'pale_oak'], true)){
            // Prefer the group rooted at the triggering sapling, then test
            // groups extending west or north. Overlapping groups depend on this order.
            $group = self::findGroup($world, $x, $y, $z, $species);
            if($group !== null){
                [$x, $z, $removed] = $group;
                $large = true;
            }
        }
        if(!$large && in_array($species, ['dark_oak', 'pale_oak'], true)){ return null; }
        if(!in_array($species, self::SPECIES, true)){
            throw new \InvalidArgumentException("Unknown tree species $species");
        }
        try{
            return $this->generator->generate($world, $x, $y, $z, $species, $large ? 2 : 1,
                $seed ?? random_int(0, 0xffffffff), $removed);
        }catch(Throwable $e){
            ($this->log)("Cannot grow $species: " . $e->getMessage());
            return null;
        }
    }

    /** Create a placement transaction for a world generator. Chunks must already be loaded. */
    public function generateAt(World $world, int $x, int $y, int $z, string $species, int $width = 1, string $salt = '') : ?BlockTransaction{
        if(!in_array($species, self::SPECIES, true) || $species === 'flowering_azalea' ||
            !in_array($width, in_array($species, ['spruce','jungle'], true) ? [1,2] :
                (in_array($species, ['dark_oak','pale_oak'], true) ? [2] : [1]), true)){
            throw new \InvalidArgumentException('Unsupported world tree variant');
        }
        $seed = TreeShapeGenerator::seedAt($world->getSeed(), $x, $y, $z, "$species:$width:$salt");
        return $this->generator->generate($world, $x, $y, $z, $species, $width, $seed, [], true);
    }

    /** Place a cherry using a caller-supplied feature RNG seed and draw offset. */
    public function generateCherryFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'cherry', 1, $seed, [], true, $offset);
    }

    /** Place a savanna acacia from an explicit feature stream. */
    public function generateAcaciaFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'acacia', 1, $seed, [], true, $offset);
    }

    /** Place a single-trunk taiga pine from an explicit feature stream. */
    public function generatePineFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'spruce', 1, $seed, [], true, $offset, null, false, true);
    }

    public function generateAzaleaFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'azalea', 1, $seed, [], true, $offset);
    }

    /** Color is c, o or y for red, orange or yellow. */
    public function generatePoplarFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, string $color, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'poplar', 1, $seed, [], true, $offset, null, false, false, $color);
    }

    /** Place a pale oak using a caller-supplied feature stream, starting before its height draws. */
    public function generatePaleOakFromFeatureSeed(World $world, int $x, int $y, int $z, int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'pale_oak', 2, $seed, [], true, $offset);
    }

    /** Place a fancy oak from an explicit feature stream. */
    public function generateFancyOakFromFeatureSeed(World $world, int $x, int $y, int $z,
        int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative feature random offset'); }
        return $this->generator->generate($world,$x,$y,$z,'oak',1,$seed,[],true,$offset,fancyOakFeature:true);
    }

    /**
     * Generate a standing legacy tree using the caller's shared feature stream.
     * Apply the returned transaction before planning the next tree. Fallen trees
     * and other special features must be handled by the caller.
     */
    public function generateLegacyForestTree(World $world, int $x, int $y, int $z,
        string $feature, FeatureRandom $random) : ?BlockTransaction{
        return $this->generator->generateLegacyForestTree($world,$x,$y,$z,$feature,$random);
    }

    /** Place a straight, undecorated feature from an explicit stream. */
    public function generateSimpleFromFeatureSeed(World $world, int $x, int $y, int $z, string $species,
        int $seed, int $offset = 0) : ?BlockTransaction{
        if($offset < 0 || !in_array($species, ['oak','birch','jungle','spruce'], true)){
            throw new \InvalidArgumentException('Invalid simple tree feature');
        }
        return $this->generator->generate($world, $x, $y, $z, $species, 1, $seed, [], true, $offset);
    }

    /** Place a 2x2 jungle, spruce or pine feature from an explicit feature stream. */
    public function generateMegaFromFeatureSeed(World $world, int $x, int $y, int $z, string $species,
        int $seed, int $offset = 0, bool $pine = false) : ?BlockTransaction{
        if($offset < 0 || !in_array($species, ['jungle','spruce'], true) || ($pine && $species !== 'spruce')){
            throw new \InvalidArgumentException('Invalid mega tree feature');
        }
        return $this->generator->generate($world, $x, $y, $z, $species, 2, $seed, [], true, $offset, null, $pine);
    }

    /** Place a regular or tall mangrove from its feature stream. Failed roots return null. */
    public function generateMangroveFromFeatureSeed(World $world, int $x, int $y, int $z,
        int $seed, bool $tall, int $offset = 0) : ?BlockTransaction{
        if($offset < 0){ throw new \InvalidArgumentException('Negative random offset'); }
        return $this->generator->generate($world, $x, $y, $z, 'mangrove', 1, $seed, [], true, $offset, $tall);
    }

    /** World-generation placement for fallen trees. Saplings never produce fallen trees. */
    public function generateFallenAt(World $world, int $x, int $y, int $z, string $species, string $salt = '') : ?BlockTransaction{
        if(!in_array($species, ['oak','spruce','birch','super_birch','jungle','poplar'], true)){
            throw new \InvalidArgumentException('Unsupported fallen tree species');
        }
        $seed = TreeShapeGenerator::seedAt($world->getSeed(), $x, $y, $z, "fallen:$species:$salt");
        return $this->generator->generateFallen($world, $x, $y, $z, $species, $seed);
    }

    /** Place a standing world feature that is not an ordinary sapling variant. */
    public function generateWorldFeatureAt(World $world, int $x, int $y, int $z, string $feature, string $salt = '') : ?BlockTransaction{
        $seed = TreeShapeGenerator::seedAt($world->getSeed(), $x, $y, $z, "world-feature:$feature:$salt");
        return $this->generator->generateWorldFeature($world, $x, $y, $z, $feature, $seed);
    }

    public function generateFungalAt(World $world, int $x, int $y, int $z, string $kind, string $salt = '') : ?BlockTransaction{
        $seed = TreeShapeGenerator::seedAt($world->getSeed(), $x, $y, $z, "fungal:$kind:$salt");
        return $this->fungi->generate($world, $x, $y, $z, $kind, $seed);
    }

    public function generateChorusAt(World $world, int $x, int $y, int $z, string $salt = '') : ?BlockTransaction{
        $seed = TreeShapeGenerator::seedAt($world->getSeed(), $x, $y, $z, "chorus:$salt");
        return $this->chorus->generate($world, $x, $y, $z, $seed);
    }

    public function grow(TreeSapling $sapling, ?Player $player) : bool{
        $tree = $this->generate($sapling, $sapling->species());
        if($tree === null){ return false; }
        $event = new StructureGrowEvent($sapling, $tree, $player);
        $event->call();
        return !$event->isCancelled() && $tree->apply();
    }
}
