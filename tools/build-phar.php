<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $argv[1] ?? "$root/build/VanillaTrees.phar";
if(ini_get('phar.readonly')){ throw new RuntimeException('Run with -d phar.readonly=0'); }
if(!is_dir(dirname($target))){ mkdir(dirname($target), 0755, true); }
$temp = dirname($target) . '/VanillaTrees-' . bin2hex(random_bytes(8)) . '.phar';
try{
    $phar = new Phar($temp);
    $phar->startBuffering();
    $phar->addFile("$root/plugin.yml", 'plugin.yml');
    foreach(['Main', 'TreeGrower', 'TreeSapling', 'TreeShapeGenerator', 'CoherentShapeGenerator', 'AcaciaBranchWeights', 'SpruceCrownProfiles', 'MangroveRootGenerator', 'NativeTreeGenerator', 'FeatureRandom', 'FeatureSeeds', 'TreeScatterRules', 'CherryFeatureGenerator', 'RoofedFeatureGenerator', 'SimpleTreeFeatureGenerator', 'AcaciaFeatureGenerator', 'MegaTreeFeatureGenerator', 'MangroveFeatureGenerator', 'CherryGroveRule', 'PaleOakGroveRule', 'TreeGrowthRules', 'MossBlock', 'MossCarpet', 'PaleMossCarpet', 'FeatureShapeGenerator', 'ShelfMushroom', 'PaleHangingMoss', 'CreakingHeart', 'PaleOakDecorations', 'MangroveLeaves', 'GiantFungalGrower', 'GiantFungus', 'GiantMushroom', 'ChorusGrower'] as $class){
        $path = "src/VanillaTrees/$class.php";
        $phar->addFile("$root/$path", $path);
    }
    $phar->addFile("$root/src/VanillaTrees/TreeFeatureClearance.php", 'src/VanillaTrees/TreeFeatureClearance.php');
    $phar->addFile("$root/src/VanillaTrees/LegacySavannaRule.php", 'src/VanillaTrees/LegacySavannaRule.php');
    $phar->addFile("$root/src/VanillaTrees/LegacyForestRule.php", 'src/VanillaTrees/LegacyForestRule.php');
    $phar->addFile("$root/src/VanillaTrees/LegacyForestFeatures.php", 'src/VanillaTrees/LegacyForestFeatures.php');
    $phar->addFile("$root/src/VanillaTrees/LegacyCocoaFeature.php", 'src/VanillaTrees/LegacyCocoaFeature.php');
    $phar->addFile("$root/src/VanillaTrees/PineTreeFeatureGenerator.php", 'src/VanillaTrees/PineTreeFeatureGenerator.php');
    $phar->addFile("$root/src/VanillaTrees/AzaleaFeatureGenerator.php", 'src/VanillaTrees/AzaleaFeatureGenerator.php');
    $phar->addFile("$root/src/VanillaTrees/PoplarFeatureGenerator.php", 'src/VanillaTrees/PoplarFeatureGenerator.php');
    foreach(['FancyOakFeatureGenerator','SaplingFeatureSelector','BeeNest','BeeNestTile','BeeNestDecoration'] as $class){
        $phar->addFile("$root/src/VanillaTrees/$class.php","src/VanillaTrees/$class.php");
    }
    $phar->addFile("$root/resources/helix-sine-table.bin", 'resources/helix-sine-table.bin');
    $phar->addFile("$root/resources/config.yml", 'resources/config.yml');
    $phar->addFile("$root/resources/native-tree-model.json.gz", 'resources/native-tree-model.json.gz');
    $phar->addFile("$root/resources/native-coherent-model.json.gz", 'resources/native-coherent-model.json.gz');
    $phar->addFile("$root/resources/native-feature-model.json.gz", 'resources/native-feature-model.json.gz');
    $phar->addFile("$root/resources/native-world-feature-model.json.gz", 'resources/native-world-feature-model.json.gz');
    $phar->addFile("$root/resources/native-fungal-model.json.gz", 'resources/native-fungal-model.json.gz');
    foreach(['LICENSE', 'ADDITIONAL-PERMISSIONS.md', 'NOTICE.md'] as $notice){
        $phar->addFile("$root/licenses/helix/$notice", "licenses/helix/$notice");
    }
    $phar->setStub('<?php __HALT_COMPILER();');
    $phar->stopBuffering();
    unset($phar);
    if(!copy($temp, $target)){ throw new RuntimeException("Cannot write $target"); }
}finally{
    if(is_file($temp)){ unlink($temp); }
}
echo "$target\n";
