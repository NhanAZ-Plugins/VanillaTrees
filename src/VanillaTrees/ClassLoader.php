<?php

declare(strict_types=1);

namespace VanillaTrees;

/** Loads the plugin's public classes from their source directories. */
final class ClassLoader{
    private const FILES = [
        'AcaciaBranchWeights' => 'Generation/Support/AcaciaBranchWeights.php',
        'AcaciaFeatureGenerator' => 'Generation/Feature/AcaciaFeatureGenerator.php',
        'AzaleaFeatureGenerator' => 'Generation/Feature/AzaleaFeatureGenerator.php',
        'BeeNest' => 'Block/BeeNest.php',
        'BeeNestDecoration' => 'Decoration/BeeNestDecoration.php',
        'BeeNestTile' => 'Block/BeeNestTile.php',
        'BoneMealParticle' => 'Effect/BoneMealParticle.php',
        'CherryFeatureGenerator' => 'Generation/Feature/CherryFeatureGenerator.php',
        'CherryGroveRule' => 'Worldgen/CherryGroveRule.php',
        'ChorusGrower' => 'Growth/ChorusGrower.php',
        'CoherentShapeGenerator' => 'Generation/Shape/CoherentShapeGenerator.php',
        'CreakingHeart' => 'Block/CreakingHeart.php',
        'FancyOakFeatureGenerator' => 'Generation/Feature/FancyOakFeatureGenerator.php',
        'FancyOakTreeGenerator' => 'Generation/Shape/FancyOakTreeGenerator.php',
        'FeatureRandom' => 'Generation/Support/FeatureRandom.php',
        'FeatureSeeds' => 'Generation/Support/FeatureSeeds.php',
        'FeatureShapeGenerator' => 'Generation/Shape/FeatureShapeGenerator.php',
        'GiantFungalGrower' => 'Growth/GiantFungalGrower.php',
        'GiantFungus' => 'Growth/GiantFungus.php',
        'GiantMushroom' => 'Growth/GiantMushroom.php',
        'HelixEngine' => 'Integration/HelixEngine.php',
        'LeafSupportSearch' => 'Growth/LeafSupportSearch.php',
        'LegacyCocoaFeature' => 'Worldgen/LegacyCocoaFeature.php',
        'LegacyForestFeatures' => 'Worldgen/LegacyForestFeatures.php',
        'LegacyForestRule' => 'Worldgen/LegacyForestRule.php',
        'LegacySavannaRule' => 'Worldgen/LegacySavannaRule.php',
        'Main' => 'Main.php',
        'MangroveFeatureGenerator' => 'Generation/Feature/MangroveFeatureGenerator.php',
        'MangroveLeaves' => 'Block/MangroveLeaves.php',
        'MangroveRootGenerator' => 'Generation/Support/MangroveRootGenerator.php',
        'MegaTreeFeatureGenerator' => 'Generation/Feature/MegaTreeFeatureGenerator.php',
        'MossBlock' => 'Block/MossBlock.php',
        'MossCarpet' => 'Block/MossCarpet.php',
        'ModelData' => 'Generation/Shape/ModelData.php',
        'NativeTreeGenerator' => 'Growth/NativeTreeGenerator.php',
        'NetworkBlockMappingTask' => 'NetworkBlockMappingTask.php',
        'OakTreeGenerator' => 'Generation/Shape/OakTreeGenerator.php',
        'PaleHangingMoss' => 'Block/PaleHangingMoss.php',
        'PaleMossCarpet' => 'Block/PaleMossCarpet.php',
        'PaleOakDecorations' => 'Decoration/PaleOakDecorations.php',
        'PaleOakGroveRule' => 'Worldgen/PaleOakGroveRule.php',
        'PineTreeFeatureGenerator' => 'Generation/Feature/PineTreeFeatureGenerator.php',
        'PoplarFeatureGenerator' => 'Generation/Feature/PoplarFeatureGenerator.php',
        'RoofedFeatureGenerator' => 'Generation/Feature/RoofedFeatureGenerator.php',
        'SaplingFeatureSelector' => 'Growth/SaplingFeatureSelector.php',
        'ShelfMushroom' => 'Block/ShelfMushroom.php',
        'SimpleTreeFeatureGenerator' => 'Generation/Feature/SimpleTreeFeatureGenerator.php',
        'SpruceCrownProfiles' => 'Generation/Support/SpruceCrownProfiles.php',
        'TreeFeatureClearance' => 'Generation/Support/TreeFeatureClearance.php',
        'TreeLeafController' => 'Growth/TreeLeafController.php',
        'TreeLeafStore' => 'Growth/TreeLeafStore.php',
        'TreePlacementTransaction' => 'Growth/TreePlacementTransaction.php',
        'TreeGrower' => 'Growth/TreeGrower.php',
        'TreeGrowthRules' => 'Growth/TreeGrowthRules.php',
        'TreeSapling' => 'Block/TreeSapling.php',
        'TreeScatterRules' => 'Worldgen/TreeScatterRules.php',
        'TreeShapeGenerator' => 'Generation/Shape/TreeShapeGenerator.php',
    ];

    private static bool $registered = false;

    public static function register() : void{
        if(self::$registered){ return; }
        spl_autoload_register(static function(string $class) : void{
            $prefix = __NAMESPACE__ . '\\';
            if(!str_starts_with($class, $prefix)){ return; }
            $name = substr($class, strlen($prefix));
            if(isset(self::FILES[$name])){ require_once __DIR__ . '/' . self::FILES[$name]; }
        }, true, true);
        self::$registered = true;
    }

    public static function file(string $class) : string{
        $prefix = __NAMESPACE__ . '\\';
        $name = str_starts_with($class, $prefix) ? substr($class, strlen($prefix)) : $class;
        return __DIR__ . '/' . (self::FILES[$name] ?? throw new \InvalidArgumentException("Unknown class $class"));
    }

    /** @return array<string, string> */
    public static function files() : array{ return self::FILES; }
}
